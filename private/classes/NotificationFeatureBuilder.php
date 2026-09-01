<?php

class NotificationFeatureBuilder
{
    private PDO $database;
    private array $featureCatalog;
    private array $featureIndex;
    private array $countByNotificationCache = [];
    private array $dqfFeatureCache = [];
    private array $importerCountCache = [];
    private array $preliminaryWeightCache = [];
    private array $historicalFeatureCache = [];
    private array $complianceFeatureCache = [];
    private array $derivedHistoricalFeatureCache = [];

    public function __construct(PDO $database)
    {
        $this->database = $database;
        $this->featureCatalog = require CONFIG_PATH . '/ml_feature_groups.php';
        $this->featureIndex = $this->buildFeatureIndex($this->featureCatalog);
    }

    public function supportedFeatureCodes(): array
    {
        return array_keys($this->featureIndex);
    }

    public function supportedFeatureCount(): int
    {
        return count($this->featureIndex);
    }

    public function labelLeakageFeatureCodes(): array
    {
        return [
            'excess_percent',
            'excess_weight_kg',
            'weight_excess_over_5_flag',
            'weight_excess_over_10_flag',
        ];
    }

    public function expandFeatureGroups(array $selectedGroups): array
    {
        $selectedGroups = array_values(array_unique(array_filter(array_map('strval', $selectedGroups))));
        $codes = [];

        foreach ($selectedGroups as $groupKey) {
            if (!isset($this->featureCatalog[$groupKey])) {
                continue;
            }

            foreach (($this->featureCatalog[$groupKey]['features'] ?? []) as $feature) {
                $code = (string)($feature['code'] ?? '');
                if ($code !== '') {
                    $codes[] = $code;
                }
            }
        }

        return array_values(array_unique($codes));
    }

    public function describeFeatures(array $selectedFeatureCodes): array
    {
        $descriptions = [];

        foreach ($selectedFeatureCodes as $code) {
            if (!isset($this->featureIndex[$code])) {
                continue;
            }

            $descriptions[] = [
                'code' => $code,
                'label_key' => $this->featureIndex[$code]['label_key'],
                'type' => $this->featureIndex[$code]['type'],
                'group' => $this->featureIndex[$code]['group'],
                'is_active' => $this->featureIndex[$code]['is_active'],
                'unavailable_reason' => $this->featureIndex[$code]['unavailable_reason'],
                'participates_in_completeness' => $this->featureIndex[$code]['participates_in_completeness'],
                'required_for_training' => $this->featureIndex[$code]['required_for_training'],
                'nullable' => $this->featureIndex[$code]['nullable'],
            ];
        }

        return $descriptions;
    }

    public function build(int $notificationId, array $selectedFeatures): array
    {
        $notification = $this->fetchNotification($notificationId);

        if ($notification === null) {
            return [
                'notification_id' => $notificationId,
                'vessel_master_id' => null,
                'assessment_datetime' => '',
                'features' => [],
                'metadata' => [
                    'selected_feature_count' => 0,
                    'available_feature_count' => 0,
                    'missing_feature_count' => 0,
                    'completeness_percent' => 0.0,
                    'missing_features' => [],
                    'warnings' => ['NOTIFICATION_NOT_FOUND'],
                ],
            ];
        }

        $assessmentDatetime = (string)($notification['assessment_datetime'] ?? '');
        $vesselMasterId = isset($notification['vessel_master_id']) ? (int)$notification['vessel_master_id'] : null;
        $selectedFeatureCodes = $this->normalizeSelectedFeatures($selectedFeatures);
        $featureValues = [];
        $warnings = [];

        foreach ($selectedFeatureCodes as $featureCode) {
            $featureValues[$featureCode] = $this->evaluateFeature($featureCode, $notification, $assessmentDatetime, $warnings);
        }

        $availableCount = 0;
        $missingFeatures = [];

        foreach ($selectedFeatureCodes as $featureCode) {
            $value = $featureValues[$featureCode] ?? null;
            if ($value === null) {
                $missingFeatures[] = $featureCode;
                continue;
            }

            $availableCount++;
        }

        $selectedCount = count($selectedFeatureCodes);
        $missingCount = max(0, $selectedCount - $availableCount);
        $completeness = $selectedCount > 0 ? round(($availableCount / $selectedCount) * 100, 2) : 0.0;

        return [
            'notification_id' => $notificationId,
            'vessel_master_id' => $vesselMasterId,
            'assessment_datetime' => $assessmentDatetime,
            'features' => $featureValues,
            'metadata' => [
                'selected_feature_count' => $selectedCount,
                'available_feature_count' => $availableCount,
                'missing_feature_count' => $missingCount,
                'completeness_percent' => $completeness,
                'missing_features' => $missingFeatures,
                'warnings' => array_values(array_unique($warnings)),
            ],
        ];
    }

    private function buildFeatureIndex(array $catalog): array
    {
        $index = [];

        foreach ($catalog as $groupKey => $groupDefinition) {
            foreach (($groupDefinition['features'] ?? []) as $feature) {
                $code = (string)($feature['code'] ?? '');
                if ($code === '') {
                    continue;
                }

                $index[$code] = [
                    'group' => (string)$groupKey,
                    'label_key' => (string)($feature['label_key'] ?? $code),
                    'type' => (string)($feature['type'] ?? 'count'),
                    'is_active' => ((int)($feature['is_active'] ?? 1) === 1),
                    'unavailable_reason' => trim((string)($feature['unavailable_reason'] ?? '')),
                    'participates_in_completeness' => ((int)($feature['participates_in_completeness'] ?? 0) === 1),
                    'required_for_training' => ((int)($feature['required_for_training'] ?? 0) === 1),
                    'nullable' => isset($feature['nullable']) ? ((int)$feature['nullable'] === 1) : ((int)($feature['required_for_training'] ?? 0) !== 1),
                ];
            }
        }

        return $index;
    }

    private function normalizeSelectedFeatures(array $selectedFeatures): array
    {
        $normalized = [];

        foreach ($selectedFeatures as $featureCode) {
            $code = trim((string)$featureCode);
            if ($code === '' || !isset($this->featureIndex[$code])) {
                continue;
            }

            $normalized[] = $code;
        }

        return array_values(array_unique($normalized));
    }

    private function fetchNotification(int $notificationId): ?array
    {
        $sql = '
            SELECT
                n.id,
                n.vessel_master_id,
                n.activity_type,
                n.notification_date,
                n.notification_time,
                TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time, ""), "00:00:00")) AS assessment_datetime,
                vm.flag_state_id,
                vm.flag_country,
                vm.gross_tonnage_gt,
                vm.length_m,
                vm.width_m,
                vm.data_status,
                vm.license_no
            FROM notifications n
            LEFT JOIN vessel_master vm
                ON vm.id = n.vessel_master_id
            WHERE n.id = :id
            LIMIT 1
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private function evaluateFeature(string $featureCode, array $notification, string $assessmentDatetime, array &$warnings)
    {
        switch ($featureCode) {
            case 'activity_type':
                return $this->stringValue($notification['activity_type'] ?? null);

            case 'notification_month':
                return $this->dateComponentValue($notification['notification_date'] ?? null, 'n');

            case 'day_of_year':
                return $this->dayOfYearValue($notification['notification_date'] ?? null);

            case 'day_of_month':
                return $this->dateComponentValue($notification['notification_date'] ?? null, 'j');

            case 'notification_day_of_week':
                return $this->dateComponentValue($notification['notification_date'] ?? null, 'N');

            case 'notification_hour':
                return $this->timeComponentValue($notification['notification_time'] ?? null, 'H');

            case 'has_vessel_master':
                return !empty($notification['vessel_master_id']) ? 1 : 0;

            case 'dqf_high_count':
            case 'dqf_warn_count':
            case 'dqf_total_count':
            case 'dqf_high_flag':
            case 'dqf_warn_flag':
                return $this->evaluateDqfFeature($featureCode, (int)($notification['vessel_master_id'] ?? 0), $warnings);

            case 'cc_count':
                return $this->countByNotification('notification_cc', (int)$notification['id']);

            case 'cc_multiple_flag':
                return $this->countByNotification('notification_cc', (int)$notification['id']) >= 2 ? 1 : 0;

            case 'species_count':
                return $this->countByNotification('notification_species', (int)$notification['id']);

            case 'species_multiple_flag':
                return $this->countByNotification('notification_species', (int)$notification['id']) >= 3 ? 1 : 0;

            case 'species_missing_flag':
                return $this->countByNotification('notification_species', (int)$notification['id']) === 0 ? 1 : 0;

            case 'has_preliminary_weight':
            case 'estimated_weight_kg':
            case 'excess_weight_kg':
            case 'excess_percent':
            case 'weight_excess_over_5_flag':
            case 'weight_excess_over_10_flag':
                return $this->evaluatePreliminaryWeightFeature($featureCode, (int)$notification['id'], $assessmentDatetime);

            case 'declared_port_count':
                return $this->countByNotification('notification_port', (int)$notification['id']);

            case 'multiple_port_flag':
                return $this->countByNotification('notification_port', (int)$notification['id']) >= 2 ? 1 : 0;

            case 'importer_count':
                return $this->countImporters((int)$notification['id']);

            case 'multiple_importer_flag':
                return $this->countImporters((int)$notification['id']) >= 2 ? 1 : 0;

            case 'previous_entry_count':
            case 'is_first_entry':
            case 'entry_count_7d':
            case 'entry_count_30d':
            case 'entry_count_90d':
            case 'days_since_previous_entry':
            case 'last_port_of_entry':
            case 'annual_species_diversity':
            case 'historical_port_mismatch_count':
            case 'historical_port_mismatch_rate':
            case 'historical_weight_mismatch_rate':
            case 'historical_importer_count':
            case 'historical_port_count':
            case 'historical_importer_port_pair_count':
            case 'primary_importer_share':
            case 'primary_port_share':
                return $this->evaluateHistoricalFeature($featureCode, (int)$notification['id'], $warnings);

            case 'compliance_total_before_notification':
            case 'legal_violation_count_12m':
            case 'legal_violation_count_24m':
            case 'administrative_action_count_12m':
            case 'abnormal_event_count_6m':
            case 'abnormal_event_count_12m':
            case 'rejected_count_12m':
            case 'port_entry_denied_count_24m':
            case 'inspection_refused_count_12m':
            case 'license_revoked_count_24m':
            case 'vessel_detained_count_24m':
            case 'days_since_last_compliance':
                return $this->evaluateComplianceFeature($featureCode, (int)($notification['vessel_master_id'] ?? 0), $assessmentDatetime);
        }

        $warnings[] = 'UNSUPPORTED_FEATURE_' . strtoupper($featureCode);
        return null;
    }

    private function evaluateDqfFeature(string $featureCode, int $vesselId, array &$warnings)
    {
        if ($vesselId <= 0) {
            $warnings[] = 'DQF_NO_VESSEL_MASTER';
            return null;
        }

        if (array_key_exists($vesselId, $this->dqfFeatureCache)) {
            return $this->dqfFeatureCache[$vesselId][$featureCode] ?? null;
        }

        $sql = '
            SELECT severity, COUNT(*) AS total
            FROM vessel_dqf_flag
            WHERE vessel_id = :vessel_id
              AND is_active = 1
            GROUP BY severity
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':vessel_id', $vesselId, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $high = 0;
        $warn = 0;

        foreach ($rows as $row) {
            if (($row['severity'] ?? '') === 'HIGH') {
                $high = (int)($row['total'] ?? 0);
            }

            if (($row['severity'] ?? '') === 'WARN') {
                $warn = (int)($row['total'] ?? 0);
            }
        }

        $features = [
            'dqf_high_count' => $high,
            'dqf_warn_count' => $warn,
            'dqf_total_count' => $high + $warn,
            'dqf_high_flag' => $high > 0 ? 1 : 0,
            'dqf_warn_flag' => $warn > 0 ? 1 : 0,
        ];

        $this->dqfFeatureCache[$vesselId] = $features;

        return $features[$featureCode] ?? null;
    }

    private function evaluatePreliminaryWeightFeature(string $featureCode, int $notificationId, string $assessmentDatetime)
    {
        $row = $this->fetchPreliminaryWeightRow($notificationId, $assessmentDatetime);

        if ($featureCode === 'has_preliminary_weight') {
            return $row !== null ? 1 : 0;
        }

        if ($row === null) {
            return null;
        }

        $estimated = isset($row['estimated_weight_kg']) ? (float)$row['estimated_weight_kg'] : null;
        $excessWeight = isset($row['excess_weight_kg']) ? (float)$row['excess_weight_kg'] : null;
        $excessPercent = isset($row['excess_percent']) ? (float)$row['excess_percent'] : null;

        if ($featureCode === 'estimated_weight_kg') {
            return $estimated;
        }

        if ($featureCode === 'excess_weight_kg') {
            return $excessWeight;
        }

        if ($featureCode === 'excess_percent') {
            return $excessPercent;
        }

        if ($featureCode === 'weight_excess_over_5_flag') {
            return $excessPercent !== null && $excessPercent > 5 ? 1 : 0;
        }

        if ($featureCode === 'weight_excess_over_10_flag') {
            return $excessPercent !== null && $excessPercent > 10 ? 1 : 0;
        }

        return null;
    }

    private function evaluateHistoricalFeature(string $featureCode, int $notificationId, array &$warnings)
    {
        if (in_array($featureCode, ['last_port_of_entry', 'annual_species_diversity'], true)) {
            return $this->evaluateDerivedHistoricalFeature($featureCode, $notificationId);
        }

        if (!class_exists('HistoricalVesselFeatureService')) {
            $warnings[] = 'HISTORICAL_SERVICE_MISSING';
            return null;
        }

        if (!array_key_exists($notificationId, $this->historicalFeatureCache)) {
            $this->historicalFeatureCache[$notificationId] = HistoricalVesselFeatureService::resolveForNotification($notificationId);
        }

        $historicalResult = $this->historicalFeatureCache[$notificationId];
        if (!is_array($historicalResult)) {
            $warnings[] = 'HISTORICAL_SERVICE_INVALID_RESULT';
            return null;
        }

        if (!empty($historicalResult['warnings']) && is_array($historicalResult['warnings'])) {
            foreach ($historicalResult['warnings'] as $warning) {
                $warnings[] = 'HISTORICAL_' . strtoupper((string)$warning);
            }
        }

        $features = $historicalResult['features'] ?? [];

        return $features[$featureCode] ?? null;
    }

    private function evaluateDerivedHistoricalFeature(string $featureCode, int $notificationId)
    {
        if (!array_key_exists($notificationId, $this->derivedHistoricalFeatureCache)) {
            $this->derivedHistoricalFeatureCache[$notificationId] = $this->fetchDerivedHistoricalFeatures($notificationId);
        }

        return $this->derivedHistoricalFeatureCache[$notificationId][$featureCode] ?? null;
    }

    private function fetchDerivedHistoricalFeatures(int $notificationId): array
    {
        $sql = '
            SELECT
                id,
                vessel_master_id,
                notification_date,
                TIMESTAMP(notification_date, COALESCE(NULLIF(notification_time, ""), "00:00:00")) AS notification_datetime
            FROM notifications
            WHERE id = :notification_id
            LIMIT 1
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();

        $current = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($current === null) {
            return [
                'last_port_of_entry' => null,
                'annual_species_diversity' => null,
            ];
        }

        $vesselMasterId = (int)($current['vessel_master_id'] ?? 0);
        $cutoffDatetime = (string)($current['notification_datetime'] ?? '');
        $cutoffDate = substr($cutoffDatetime, 0, 10);

        if ($vesselMasterId <= 0 || $cutoffDatetime === '' || $cutoffDate === '') {
            return [
                'last_port_of_entry' => null,
                'annual_species_diversity' => null,
            ];
        }

        $latestHistoricalSql = '
            SELECT hn.id
            FROM notifications hn
            WHERE hn.vessel_master_id = :vessel_master_id
              AND hn.id <> :notification_id
              AND TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ""), "00:00:00")) < :cutoff_datetime
            ORDER BY TIMESTAMP(hn.notification_date, COALESCE(NULLIF(hn.notification_time, ""), "00:00:00")) DESC,
                     hn.id DESC
            LIMIT 1
        ';

        $stmtLatestHistorical = $this->database->prepare($latestHistoricalSql);
        $stmtLatestHistorical->bindValue(':vessel_master_id', $vesselMasterId, PDO::PARAM_INT);
        $stmtLatestHistorical->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmtLatestHistorical->bindValue(':cutoff_datetime', $cutoffDatetime, PDO::PARAM_STR);
        $stmtLatestHistorical->execute();
        $latestHistoricalId = $stmtLatestHistorical->fetchColumn();

        $lastPortId = null;
        if ($latestHistoricalId !== false && $latestHistoricalId !== null) {
            $lastPortSql = '
                SELECT p.port_id
                FROM (
                    SELECT tc.port_id, 1 AS source_priority, tc.id AS source_id
                    FROM transhipment_controls tc
                    WHERE tc.notification_id = :notification_id_tc
                      AND tc.port_id IS NOT NULL
                    UNION ALL
                    SELECT np.port_id, 2 AS source_priority, np.id AS source_id
                    FROM notification_port np
                    WHERE np.notification_id = :notification_id_np
                      AND np.port_id IS NOT NULL
                ) p
                ORDER BY p.source_priority ASC, p.source_id DESC
                LIMIT 1
            ';

            $stmtLastPort = $this->database->prepare($lastPortSql);
            $stmtLastPort->bindValue(':notification_id_tc', (int)$latestHistoricalId, PDO::PARAM_INT);
            $stmtLastPort->bindValue(':notification_id_np', (int)$latestHistoricalId, PDO::PARAM_INT);
            $stmtLastPort->execute();
            $lastPortId = $stmtLastPort->fetchColumn();
        }

        $annualSpeciesSql = '
            SELECT COUNT(DISTINCT ns.species_id) AS diversity_count
            FROM notifications hn
            INNER JOIN notification_species ns
                ON ns.notification_id = hn.id
            WHERE hn.vessel_master_id = :vessel_master_id
              AND hn.id <> :notification_id
              AND hn.notification_date < :cutoff_date
              AND hn.notification_date >= DATE_SUB(:cutoff_date_12m, INTERVAL 12 MONTH)
              AND ns.species_id IS NOT NULL
        ';

        $stmtAnnualSpecies = $this->database->prepare($annualSpeciesSql);
        $stmtAnnualSpecies->bindValue(':vessel_master_id', $vesselMasterId, PDO::PARAM_INT);
        $stmtAnnualSpecies->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmtAnnualSpecies->bindValue(':cutoff_date', $cutoffDate, PDO::PARAM_STR);
        $stmtAnnualSpecies->bindValue(':cutoff_date_12m', $cutoffDate, PDO::PARAM_STR);
        $stmtAnnualSpecies->execute();
        $annualSpeciesDiversity = (int)$stmtAnnualSpecies->fetchColumn();

        return [
            'last_port_of_entry' => $lastPortId !== false && $lastPortId !== null ? (int)$lastPortId : null,
            'annual_species_diversity' => $annualSpeciesDiversity,
        ];
    }

    private function evaluateComplianceFeature(string $featureCode, int $vesselMasterId, string $assessmentDatetime)
    {
        if ($vesselMasterId <= 0) {
            return null;
        }

        $cutoffDate = substr($assessmentDatetime, 0, 10);
        if ($cutoffDate === '') {
            return null;
        }

        $cacheKey = $vesselMasterId . '|' . $cutoffDate;
        if (array_key_exists($cacheKey, $this->complianceFeatureCache)) {
            return $this->complianceFeatureCache[$cacheKey][$featureCode] ?? null;
        }

        $sql = '
            SELECT
                COUNT(*) AS total_before,
                                SUM(record_group = "LEGAL_VIOLATION" AND record_date >= DATE_SUB(:cutoff_legal_12m, INTERVAL 12 MONTH)) AS legal_12m,
                                SUM(record_group = "LEGAL_VIOLATION" AND record_date >= DATE_SUB(:cutoff_legal_24m, INTERVAL 24 MONTH)) AS legal_24m,
                                SUM(record_group = "ADMINISTRATIVE_ACTION" AND record_date >= DATE_SUB(:cutoff_admin_12m, INTERVAL 12 MONTH)) AS admin_12m,
                                SUM(record_group = "ABNORMAL_EVENT" AND record_date >= DATE_SUB(:cutoff_abnormal_6m, INTERVAL 6 MONTH)) AS abnormal_6m,
                                SUM(record_group = "ABNORMAL_EVENT" AND record_date >= DATE_SUB(:cutoff_abnormal_12m, INTERVAL 12 MONTH)) AS abnormal_12m,
                                SUM(verification_status = "REJECTED" AND record_date >= DATE_SUB(:cutoff_rejected_12m, INTERVAL 12 MONTH)) AS rejected_12m,
                                SUM(port_entry_denied_flag = 1 AND record_date >= DATE_SUB(:cutoff_port_entry_denied_24m, INTERVAL 24 MONTH)) AS port_entry_denied_24m,
                                SUM(inspection_refused_flag = 1 AND record_date >= DATE_SUB(:cutoff_inspection_refused_12m, INTERVAL 12 MONTH)) AS inspection_refused_12m,
                                SUM(license_revoked_flag = 1 AND record_date >= DATE_SUB(:cutoff_license_revoked_24m, INTERVAL 24 MONTH)) AS license_revoked_24m,
                                SUM(vessel_detained_flag = 1 AND record_date >= DATE_SUB(:cutoff_vessel_detained_24m, INTERVAL 24 MONTH)) AS vessel_detained_24m,
                                DATEDIFF(:cutoff_days_since_last, MAX(record_date)) AS days_since_last
            FROM vessel_compliance_records
            WHERE vessel_master_id = :vessel_master_id
              AND record_status = "ACTIVE"
                            AND record_date < :cutoff_before_notification
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':vessel_master_id', $vesselMasterId, PDO::PARAM_INT);
                $stmt->bindValue(':cutoff_legal_12m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_legal_24m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_admin_12m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_abnormal_6m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_abnormal_12m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_rejected_12m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_port_entry_denied_24m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_inspection_refused_12m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_license_revoked_24m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_vessel_detained_24m', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_days_since_last', $cutoffDate, PDO::PARAM_STR);
                $stmt->bindValue(':cutoff_before_notification', $cutoffDate, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $features = [
            'compliance_total_before_notification' => (int)($row['total_before'] ?? 0),
            'legal_violation_count_12m' => (int)($row['legal_12m'] ?? 0),
            'legal_violation_count_24m' => (int)($row['legal_24m'] ?? 0),
            'administrative_action_count_12m' => (int)($row['admin_12m'] ?? 0),
            'abnormal_event_count_6m' => (int)($row['abnormal_6m'] ?? 0),
            'abnormal_event_count_12m' => (int)($row['abnormal_12m'] ?? 0),
            'rejected_count_12m' => (int)($row['rejected_12m'] ?? 0),
            'port_entry_denied_count_24m' => (int)($row['port_entry_denied_24m'] ?? 0),
            'inspection_refused_count_12m' => (int)($row['inspection_refused_12m'] ?? 0),
            'license_revoked_count_24m' => (int)($row['license_revoked_24m'] ?? 0),
            'vessel_detained_count_24m' => (int)($row['vessel_detained_24m'] ?? 0),
            'days_since_last_compliance' => isset($row['days_since_last']) ? (int)$row['days_since_last'] : null,
        ];

        $this->complianceFeatureCache[$cacheKey] = $features;

        return $features[$featureCode] ?? null;
    }

    private function fetchPreliminaryWeightRow(int $notificationId, string $assessmentDatetime): ?array
    {
        $cacheKey = $notificationId . '|' . $assessmentDatetime;
        if (array_key_exists($cacheKey, $this->preliminaryWeightCache)) {
            return $this->preliminaryWeightCache[$cacheKey];
        }

        $sql = '
            SELECT
                assessment_date,
                cc_weight_kg,
                estimated_weight_kg,
                excess_weight_kg,
                excess_percent
            FROM notification_preliminary_weight
            WHERE notification_id = :notification_id
              AND TIMESTAMP(assessment_date, "23:59:59") <= :assessment_datetime
            ORDER BY assessment_date DESC, id DESC
            LIMIT 1
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->bindValue(':assessment_datetime', $assessmentDatetime, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->preliminaryWeightCache[$cacheKey] = $row ?: null;

        return $this->preliminaryWeightCache[$cacheKey];
    }

    private function countByNotification(string $table, int $notificationId): int
    {
        $cacheKey = $table . '|' . $notificationId;
        if (array_key_exists($cacheKey, $this->countByNotificationCache)) {
            return $this->countByNotificationCache[$cacheKey];
        }

        $sql = sprintf('SELECT COUNT(*) FROM %s WHERE notification_id = :notification_id', $table);
        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();

        $this->countByNotificationCache[$cacheKey] = (int)$stmt->fetchColumn();

        return $this->countByNotificationCache[$cacheKey];
    }

    private function countImporters(int $notificationId): int
    {
        if (array_key_exists($notificationId, $this->importerCountCache)) {
            return $this->importerCountCache[$notificationId];
        }

        $sql = '
            SELECT COUNT(DISTINCT npwi.person_id)
            FROM notification_preliminary_weight npw
            INNER JOIN notification_preliminary_weight_importers npwi
                ON npwi.notification_preliminary_weight_id = npw.id
            WHERE npw.notification_id = :notification_id
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();

        $this->importerCountCache[$notificationId] = (int)$stmt->fetchColumn();

        return $this->importerCountCache[$notificationId];
    }

    private function stringValue($value): ?string
    {
        $value = trim((string)$value);
        return $value === '' ? null : $value;
    }

    private function dateComponentValue($dateValue, string $format): ?int
    {
        $dateValue = trim((string)$dateValue);
        if ($dateValue === '') {
            return null;
        }

        $timestamp = strtotime($dateValue);
        if ($timestamp === false) {
            return null;
        }

        return (int)date($format, $timestamp);
    }

    private function dayOfYearValue($dateValue): ?int
    {
        $dateValue = trim((string)$dateValue);
        if ($dateValue === '') {
            return null;
        }

        $timestamp = strtotime($dateValue);
        if ($timestamp === false) {
            return null;
        }

        return ((int)date('z', $timestamp)) + 1;
    }

    private function timeComponentValue($timeValue, string $format): ?int
    {
        $timeValue = trim((string)$timeValue);
        if ($timeValue === '') {
            return null;
        }

        $timestamp = strtotime('1970-01-01 ' . $timeValue);
        if ($timestamp === false) {
            return null;
        }

        return (int)date($format, $timestamp);
    }
}
