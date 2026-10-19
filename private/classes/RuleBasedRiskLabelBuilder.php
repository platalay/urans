<?php

class RuleBasedRiskLabelBuilder
{
    private const LABEL_SOURCE_FIELD = 'event_outcome_score';
    private const LABEL_SOURCE_TABLE = 'notification_preliminary_weight.excess_percent|vessel_compliance_records|transhipment_controls';
    private const LABEL_SOURCE_SERVICE = 'RuleBasedRiskLabelBuilder::build';
    private const WEIGHT_LOW_MAX_PERCENT = 5.0;
    private const WEIGHT_MEDIUM_MAX_PERCENT = 10.0;
    private const OUTCOME_WINDOW_DAYS = 30;

    private PDO $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    public function build(int $notificationId, ?array $labelRules = null, ?string $missingWeightPolicy = null, ?string $ambiguousWeightPolicy = null): array
    {
        $notification = $this->fetchNotification($notificationId);

        if ($notification === null) {
            return [
                'label_code' => 'RISK_LEVEL',
                'label_value' => null,
                'label_source_value' => null,
                'label_source_field' => self::LABEL_SOURCE_FIELD,
                'label_source_table' => self::LABEL_SOURCE_TABLE,
                'label_source_service' => self::LABEL_SOURCE_SERVICE,
                'raw_label_source_value' => null,
                'normalized_source_value' => null,
                'matched_rule' => null,
                'source_value_type' => 'none',
                'source_bucket' => 'NO_VALID_SOURCE',
                'thresholds' => $this->thresholds(),
                'unit_hint' => 'percent',
                'exclusion_reason' => 'LABEL_SOURCE_MISSING',
                'label_source_found' => false,
                'rule_reasons' => [
                    'notification_not_found',
                ],
            ];
        }

        $notificationDate = (string)($notification['notification_date'] ?? '');
        $assessmentDateTime = (string)($notification['assessment_datetime'] ?? '');

        if ($labelRules !== null) {
            return $this->buildConfiguredMlLabel(
                $notification,
                $labelRules,
                $missingWeightPolicy,
                $ambiguousWeightPolicy
            );
        }

        $complianceSignals = $this->fetchComplianceSignals($notificationId, $notificationDate, $assessmentDateTime);
        $weightSignal = $this->fetchWeightSignal($notificationId, $notificationDate, $assessmentDateTime);
        $controlSignal = $this->fetchControlSignal($notificationId, $notificationDate, $assessmentDateTime);

        $matchedRule = null;
        $labelValue = null;
        $sourceBucket = 'NO_VALID_SOURCE';
        $sourceValueType = 'none';
        $labelSourceValue = null;
        $rawSourceValue = $weightSignal['raw_value'];
        $normalizedSourceValue = $weightSignal['normalized_value'];
        $reasons = [];

        $hasSevereOutcome = (
            $complianceSignals['inspection_refused_count'] > 0
            || $complianceSignals['license_revoked_count'] > 0
            || $complianceSignals['vessel_detained_count'] > 0
            || $complianceSignals['legal_violation_count'] > 0
            || $complianceSignals['abnormal_event_count'] > 0
        );

        if ($hasSevereOutcome) {
            $labelValue = 'HIGH';
            $matchedRule = 'CONFIRMED_SEVERE_OUTCOME';
            $sourceBucket = 'LEGAL_EVENT';
            $sourceValueType = 'categorical';
            $labelSourceValue = 'LEGAL_EVENT';
            if ($rawSourceValue === null) {
                $rawSourceValue = (float)(
                    $complianceSignals['inspection_refused_count']
                    + $complianceSignals['license_revoked_count']
                    + $complianceSignals['vessel_detained_count']
                    + $complianceSignals['legal_violation_count']
                    + $complianceSignals['abnormal_event_count']
                );
                $normalizedSourceValue = $rawSourceValue;
            }
            $reasons[] = 'severe_outcome_detected';
        } elseif ($weightSignal['normalized_value'] !== null && $weightSignal['normalized_value'] > self::WEIGHT_MEDIUM_MAX_PERCENT) {
            $labelValue = 'HIGH';
            $matchedRule = 'WEIGHT_EXCESS_GT_10_PERCENT';
            $sourceBucket = 'CONTROL_WEIGHT';
            $sourceValueType = 'numeric';
            $labelSourceValue = 'CONTROL_WEIGHT';
            $reasons[] = 'confirmed_weight_difference_gt_10_percent';
        } elseif ($weightSignal['normalized_value'] !== null && $weightSignal['normalized_value'] > self::WEIGHT_LOW_MAX_PERCENT) {
            $labelValue = 'MEDIUM';
            $matchedRule = 'WEIGHT_EXCESS_GT_5_TO_10_PERCENT';
            $sourceBucket = 'CONTROL_WEIGHT';
            $sourceValueType = 'numeric';
            $labelSourceValue = 'CONTROL_WEIGHT';
            $reasons[] = 'confirmed_weight_difference_gt_5_percent';
        } elseif ($complianceSignals['administrative_action_count'] > 0 || $complianceSignals['warning_like_count'] > 0) {
            $labelValue = 'MEDIUM';
            $matchedRule = 'CONFIRMED_WARNING_OR_ADMIN_ACTION';
            $sourceBucket = 'INSPECTION_OUTCOME';
            $sourceValueType = 'categorical';
            $labelSourceValue = 'INSPECTION_OUTCOME';
            if ($rawSourceValue === null) {
                $rawSourceValue = (float)($complianceSignals['administrative_action_count'] + $complianceSignals['warning_like_count']);
                $normalizedSourceValue = $rawSourceValue;
            }
            $reasons[] = 'warning_or_partial_non_compliance';
        } elseif (
            $controlSignal['completed_count'] > 0
            && $weightSignal['normalized_value'] !== null
            && $weightSignal['normalized_value'] <= self::WEIGHT_LOW_MAX_PERCENT
            && !$hasSevereOutcome
            && $complianceSignals['administrative_action_count'] === 0
            && $complianceSignals['warning_like_count'] === 0
        ) {
            $labelValue = 'LOW';
            $matchedRule = 'CONTROL_COMPLETED_WEIGHT_LE_5_PERCENT';
            $sourceBucket = 'INSPECTION_OUTCOME';
            $sourceValueType = 'numeric';
            $labelSourceValue = 'INSPECTION_OUTCOME';
            $reasons[] = 'completed_control_with_low_confirmed_weight_difference';
        }

        $hasAnySource = (
            $weightSignal['has_source']
            || $controlSignal['total_count'] > 0
            || $complianceSignals['total_records'] > 0
        );

        $exclusionReason = null;
        if ($labelValue === null) {
            $exclusionReason = $hasAnySource ? 'LABEL_RULE_UNMATCHED' : 'LABEL_SOURCE_MISSING';
            if (empty($reasons)) {
                $reasons[] = $hasAnySource ? 'outcome_found_but_no_rule_matched' : 'no_outcome_source_for_notification';
            }
        }

        if ($labelSourceValue === null) {
            $labelSourceValue = $sourceBucket;
        }

        return [
            'label_code' => 'RISK_LEVEL',
            'label_value' => $labelValue,
            'label_source_value' => $labelSourceValue,
            'label_source_field' => self::LABEL_SOURCE_FIELD,
            'label_source_table' => self::LABEL_SOURCE_TABLE,
            'label_source_service' => self::LABEL_SOURCE_SERVICE,
            'raw_label_source_value' => $rawSourceValue,
            'normalized_source_value' => $normalizedSourceValue,
            'matched_rule' => $matchedRule,
            'source_value_type' => $sourceValueType,
            'source_bucket' => $sourceBucket,
            'thresholds' => $this->thresholds(),
            'unit_hint' => $weightSignal['unit_hint'],
            'exclusion_reason' => $exclusionReason,
            'label_source_found' => $hasAnySource,
            'rule_reasons' => array_values(array_unique($reasons)),
        ];
    }

    private function buildConfiguredMlLabel(array $notification, array $labelRules, ?string $missingWeightPolicy, ?string $ambiguousWeightPolicy): array
    {
        $notificationId = (int)$notification['id'];
        $notificationDate = (string)($notification['notification_date'] ?? '');
        $assessmentDateTime = (string)($notification['assessment_datetime'] ?? '');
        $weightSignal = $this->fetchMlWeightSignal($notificationId, $notificationDate, $assessmentDateTime);
        $missingWeightPolicy = strtoupper(trim((string)$missingWeightPolicy));
        $ambiguousWeightPolicy = strtoupper(trim((string)$ambiguousWeightPolicy));

        if ($weightSignal['row_count'] === 0 && $missingWeightPolicy === 'EXCLUDE_FROM_LABELLED_DATASET') {
            return $this->configuredMlExclusionResult($weightSignal, 'LABEL_MISSING_WEIGHT_EXCLUDED', 'missing_preliminary_weight');
        }
        if ($weightSignal['row_count'] > 1 && $ambiguousWeightPolicy === 'EXCLUDE_FROM_LABELLED_DATASET') {
            return $this->configuredMlExclusionResult($weightSignal, 'LABEL_AMBIGUOUS_WEIGHT_EXCLUDED', 'ambiguous_preliminary_weight');
        }
        if ($weightSignal['normalized_value'] === null) {
            return $this->configuredMlExclusionResult($weightSignal, 'LABEL_SOURCE_MISSING', 'preliminary_weight_excess_percent_missing');
        }

        $signals = $this->fetchConfiguredRuleSignals($notification, $notificationDate, $assessmentDateTime);
        $labelValue = !empty($labelRules['base']) ? 'LOW' : null;
        $matchedRule = $labelValue !== null ? 'BASE' : null;
        $reasons = $labelValue !== null ? ['base_low_initialized'] : [];

        $applicableRules = [];
        if (!empty($labelRules['dqf_high']) && $signals['dqf_high_count'] > 0) {
            $applicableRules[] = ['rule' => 'DQF_HIGH', 'severity' => 'HIGH', 'reason' => 'dqf_high_detected'];
        }
        if (!empty($labelRules['rb_006_high']) && $weightSignal['normalized_value'] > self::WEIGHT_MEDIUM_MAX_PERCENT) {
            $applicableRules[] = ['rule' => 'RB-006_HIGH', 'severity' => 'HIGH', 'reason' => 'confirmed_weight_difference_gt_10_percent'];
        }
        if (!empty($labelRules['dqf_warn']) && $signals['dqf_warn_count'] > 0) {
            $applicableRules[] = ['rule' => 'DQF_WARN', 'severity' => 'MEDIUM', 'reason' => 'dqf_warn_detected'];
        }
        if (!empty($labelRules['rb_001']) && $signals['has_vessel_master'] === 0) {
            $applicableRules[] = ['rule' => 'RB-001', 'severity' => 'MEDIUM', 'reason' => 'vessel_master_missing'];
        }
        if (!empty($labelRules['rb_002']) && $signals['cc_count'] >= 2) {
            $applicableRules[] = ['rule' => 'RB-002', 'severity' => 'MEDIUM', 'reason' => 'multiple_validated_carriers'];
        }
        if (!empty($labelRules['rb_003']) && $signals['species_count'] >= 3) {
            $applicableRules[] = ['rule' => 'RB-003', 'severity' => 'MEDIUM', 'reason' => 'multiple_declared_species'];
        }
        if (!empty($labelRules['rb_005']) && $signals['activity_type'] !== 'ICE_SUPPLY' && $signals['species_count'] === 0) {
            $applicableRules[] = ['rule' => 'RB-005', 'severity' => 'MEDIUM', 'reason' => 'species_missing_for_non_ice_notification'];
        }
        if (!empty($labelRules['rb_006_medium']) && $weightSignal['normalized_value'] > self::WEIGHT_LOW_MAX_PERCENT && $weightSignal['normalized_value'] <= self::WEIGHT_MEDIUM_MAX_PERCENT) {
            $applicableRules[] = ['rule' => 'RB-006_MEDIUM', 'severity' => 'MEDIUM', 'reason' => 'confirmed_weight_difference_gt_5_to_10_percent'];
        }
        if (!empty($labelRules['rb_007']) && $signals['declared_port_count'] >= 3) {
            $applicableRules[] = ['rule' => 'RB-007', 'severity' => 'MEDIUM', 'reason' => 'multiple_declared_ports'];
        }
        if (!empty($labelRules['rb_008']) && $signals['declared_port_count'] === 0) {
            $applicableRules[] = ['rule' => 'RB-008', 'severity' => 'MEDIUM', 'reason' => 'landing_port_missing'];
        }

        $severityRank = ['LOW' => 1, 'MEDIUM' => 2, 'HIGH' => 3];
        foreach ($applicableRules as $rule) {
            $reasons[] = $rule['reason'];
            if (($severityRank[$rule['severity']] ?? 0) > ($severityRank[$labelValue] ?? 0)) {
                $labelValue = $rule['severity'];
                $matchedRule = $rule['rule'];
            }
        }

        return [
            'label_code' => 'RISK_LEVEL',
            'label_value' => $labelValue,
            'label_source_value' => 'CONTROL_WEIGHT',
            'label_source_field' => self::LABEL_SOURCE_FIELD,
            'label_source_table' => self::LABEL_SOURCE_TABLE,
            'label_source_service' => self::LABEL_SOURCE_SERVICE,
            'raw_label_source_value' => $weightSignal['raw_value'],
            'normalized_source_value' => $weightSignal['normalized_value'],
            'matched_rule' => $matchedRule,
            'source_value_type' => 'numeric',
            'source_bucket' => 'CONTROL_WEIGHT',
            'thresholds' => $this->thresholds(),
            'unit_hint' => $weightSignal['unit_hint'],
            'weight_evidence' => $weightSignal['weight_evidence'] ?? [],
            'exclusion_reason' => $labelValue === null ? 'LABEL_RULE_UNMATCHED' : null,
            'label_source_found' => true,
            'rule_reasons' => array_values(array_unique($reasons)),
        ];
    }

    private function configuredMlExclusionResult(array $weightSignal, string $exclusionReason, string $reason): array
    {
        return [
            'label_code' => 'RISK_LEVEL',
            'label_value' => null,
            'label_source_value' => 'CONTROL_WEIGHT',
            'label_source_field' => self::LABEL_SOURCE_FIELD,
            'label_source_table' => self::LABEL_SOURCE_TABLE,
            'label_source_service' => self::LABEL_SOURCE_SERVICE,
            'raw_label_source_value' => $weightSignal['raw_value'],
            'normalized_source_value' => $weightSignal['normalized_value'],
            'matched_rule' => null,
            'source_value_type' => 'numeric',
            'source_bucket' => 'CONTROL_WEIGHT',
            'thresholds' => $this->thresholds(),
            'unit_hint' => $weightSignal['unit_hint'],
            'weight_evidence' => $weightSignal['weight_evidence'] ?? [],
            'exclusion_reason' => $exclusionReason,
            'label_source_found' => $weightSignal['row_count'] > 0,
            'rule_reasons' => [$reason],
        ];
    }

    protected function fetchNotification(int $notificationId): ?array
    {
        $sql = '
            SELECT
                n.id,
                n.vessel_master_id,
                n.activity_type,
                n.notification_date,
                n.notification_time,
                TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time, ""), "00:00:00")) AS assessment_datetime
            FROM notifications n
            WHERE n.id = :id
            LIMIT 1
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    protected function fetchComplianceSignals(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        $windowEnd = $this->resolveWindowEndDate($notificationDate, $assessmentDateTime);
        if ($notificationDate === '' || $windowEnd === '') {
            return [
                'total_records' => 0,
                'legal_violation_count' => 0,
                'abnormal_event_count' => 0,
                'administrative_action_count' => 0,
                'inspection_refused_count' => 0,
                'license_revoked_count' => 0,
                'vessel_detained_count' => 0,
                'warning_like_count' => 0,
            ];
        }

        $sql = '
            SELECT
                COUNT(*) AS total_records,
                SUM(vcr.record_group = "LEGAL_VIOLATION") AS legal_violation_count,
                SUM(vcr.record_group = "ABNORMAL_EVENT") AS abnormal_event_count,
                SUM(vcr.record_group = "ADMINISTRATIVE_ACTION") AS administrative_action_count,
                SUM(vcr.inspection_refused_flag = 1) AS inspection_refused_count,
                SUM(vcr.license_revoked_flag = 1) AS license_revoked_count,
                SUM(vcr.vessel_detained_flag = 1) AS vessel_detained_count,
                SUM(UPPER(COALESCE(vcr.case_status, "")) IN ("WARNING", "PARTIAL", "PENDING_VERIFICATION")) AS warning_like_count
            FROM vessel_compliance_records vcr
            LEFT JOIN transhipment_controls tc
                ON tc.id = vcr.transhipment_control_id
            WHERE vcr.record_status = "ACTIVE"
              AND (
                  vcr.notification_id = :notification_id_direct
                  OR (tc.notification_id = :notification_id_via_tc AND vcr.transhipment_control_id IS NOT NULL)
              )
              AND vcr.record_date >= :notification_date
              AND vcr.record_date <= :window_end
        ';

        $stmt = $this->database->prepare($sql);
          $stmt->bindValue(':notification_id_direct', $notificationId, PDO::PARAM_INT);
          $stmt->bindValue(':notification_id_via_tc', $notificationId, PDO::PARAM_INT);
        $stmt->bindValue(':notification_date', $notificationDate, PDO::PARAM_STR);
        $stmt->bindValue(':window_end', $windowEnd, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_records' => (int)($row['total_records'] ?? 0),
            'legal_violation_count' => (int)($row['legal_violation_count'] ?? 0),
            'abnormal_event_count' => (int)($row['abnormal_event_count'] ?? 0),
            'administrative_action_count' => (int)($row['administrative_action_count'] ?? 0),
            'inspection_refused_count' => (int)($row['inspection_refused_count'] ?? 0),
            'license_revoked_count' => (int)($row['license_revoked_count'] ?? 0),
            'vessel_detained_count' => (int)($row['vessel_detained_count'] ?? 0),
            'warning_like_count' => (int)($row['warning_like_count'] ?? 0),
        ];
    }

    protected function fetchControlSignal(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        $windowEnd = $this->resolveWindowEndDate($notificationDate, $assessmentDateTime);
        if ($notificationDate === '' || $windowEnd === '') {
            return [
                'total_count' => 0,
                'completed_count' => 0,
            ];
        }

        $sql = '
            SELECT
                COUNT(*) AS total_count,
                SUM(UPPER(COALESCE(control_status, "")) IN ("COMPLETED", "COMPLIANT", "CLOSED")) AS completed_count
            FROM transhipment_controls
            WHERE notification_id = :notification_id
              AND control_date >= :notification_date
              AND control_date <= :window_end
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->bindValue(':notification_date', $notificationDate, PDO::PARAM_STR);
        $stmt->bindValue(':window_end', $windowEnd, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_count' => (int)($row['total_count'] ?? 0),
            'completed_count' => (int)($row['completed_count'] ?? 0),
        ];
    }

    protected function fetchWeightSignal(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        $windowEnd = $this->resolveWindowEndDate($notificationDate, $assessmentDateTime);
        if ($notificationDate === '' || $windowEnd === '') {
            return [
                'has_source' => false,
                'raw_value' => null,
                'normalized_value' => null,
                'unit_hint' => 'percent',
                'weight_evidence' => [],
            ];
        }

        $sql = '
            SELECT
                excess_percent
            FROM notification_preliminary_weight
            WHERE notification_id = :notification_id
              AND assessment_date >= :notification_date
              AND assessment_date <= :window_end
              AND excess_percent IS NOT NULL
            ORDER BY ABS(excess_percent) DESC, assessment_date DESC, id DESC
            LIMIT 1
        ';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->bindValue(':notification_date', $notificationDate, PDO::PARAM_STR);
        $stmt->bindValue(':window_end', $windowEnd, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return [
                'has_source' => false,
                'raw_value' => null,
                'normalized_value' => null,
                'unit_hint' => 'percent',
            ];
        }

        $raw = isset($row['excess_percent']) ? (float)$row['excess_percent'] : null;
        if ($raw === null) {
            return [
                'has_source' => false,
                'raw_value' => null,
                'normalized_value' => null,
                'unit_hint' => 'percent',
            ];
        }

        return $this->weightSignalFromStoredPercent($raw);
    }

    protected function fetchMlWeightSignal(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        $windowEnd = $this->resolveWindowEndDate($notificationDate, $assessmentDateTime);
        if ($notificationDate === '' || $windowEnd === '') {
            return [
                'row_count' => 0,
                'has_source' => false,
                'raw_value' => null,
                'normalized_value' => null,
                'unit_hint' => 'percent',
            ];
        }

        $sql = '
            SELECT cc_weight_kg, estimated_weight_kg, excess_weight_kg, excess_percent
            FROM notification_preliminary_weight
            WHERE notification_id = :notification_id
        ';
        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (count($rows) !== 1 || !array_key_exists('excess_percent', $rows[0]) || $rows[0]['excess_percent'] === null) {
            return [
                'row_count' => count($rows),
                'has_source' => false,
                'raw_value' => null,
                'normalized_value' => null,
                'unit_hint' => 'percent',
                'weight_evidence' => [],
            ];
        }

        return array_merge($this->weightSignalFromStoredPercent((float)$rows[0]['excess_percent']), [
            'row_count' => 1,
            'weight_evidence' => [
                'source_table' => 'notification_preliminary_weight',
                'source_fields' => [
                    'cc_weight_kg' => $rows[0]['cc_weight_kg'] === null ? null : (float)$rows[0]['cc_weight_kg'],
                    'estimated_weight_kg' => $rows[0]['estimated_weight_kg'] === null ? null : (float)$rows[0]['estimated_weight_kg'],
                    'excess_weight_kg' => $rows[0]['excess_weight_kg'] === null ? null : (float)$rows[0]['excess_weight_kg'],
                    'excess_percent' => (float)$rows[0]['excess_percent'],
                ],
            ],
        ]);
    }

    protected function fetchConfiguredRuleSignals(array $notification, string $notificationDate, string $assessmentDateTime): array
    {
        $notificationId = (int)($notification['id'] ?? 0);
        $vesselId = (int)($notification['vessel_master_id'] ?? 0);
        $dqfHighCount = 0;
        $dqfWarnCount = 0;

        if ($vesselId > 0) {
            $stmt = $this->database->prepare('
                SELECT severity, COUNT(*) AS total
                FROM vessel_dqf_flag
                WHERE vessel_id = :vessel_id
                  AND is_active = 1
                GROUP BY severity
            ');
            $stmt->bindValue(':vessel_id', $vesselId, PDO::PARAM_INT);
            $stmt->execute();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                if (($row['severity'] ?? '') === 'HIGH') {
                    $dqfHighCount = (int)($row['total'] ?? 0);
                } elseif (($row['severity'] ?? '') === 'WARN') {
                    $dqfWarnCount = (int)($row['total'] ?? 0);
                }
            }
        }

        return [
            'activity_type' => strtoupper(trim((string)($notification['activity_type'] ?? ''))),
            'has_vessel_master' => $vesselId > 0 ? 1 : 0,
            'dqf_high_count' => $dqfHighCount,
            'dqf_warn_count' => $dqfWarnCount,
            'cc_count' => $this->countConfiguredRuleRows('notification_cc', $notificationId),
            'species_count' => $this->countConfiguredRuleRows('notification_species', $notificationId),
            'declared_port_count' => $this->countConfiguredRuleRows('notification_port', $notificationId),
        ];
    }

    private function countConfiguredRuleRows(string $table, int $notificationId): int
    {
        $sql = sprintf('SELECT COUNT(*) FROM %s WHERE notification_id = :notification_id', $table);
        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    protected function weightSignalFromStoredPercent(float $raw): array
    {
        return [
            'has_source' => true,
            'raw_value' => $raw,
            'normalized_value' => $raw,
            'unit_hint' => 'percent',
        ];
    }

    private function resolveWindowEndDate(string $notificationDate, string $assessmentDateTime): string
    {
        if ($notificationDate === '') {
            return '';
        }

        $base = DateTimeImmutable::createFromFormat('Y-m-d', $notificationDate);
        if (!$base) {
            return '';
        }

        $windowEnd = $base->modify('+' . self::OUTCOME_WINDOW_DAYS . ' days')->format('Y-m-d');
        if ($assessmentDateTime === '') {
            return $windowEnd;
        }

        $assessmentDate = substr($assessmentDateTime, 0, 10);
        if ($assessmentDate === '' || $assessmentDate < $notificationDate) {
            return $windowEnd;
        }

        return $assessmentDate < $windowEnd ? $assessmentDate : $windowEnd;
    }

    private function thresholds(): array
    {
        return [
            'low_max_percent' => self::WEIGHT_LOW_MAX_PERCENT,
            'medium_max_percent' => self::WEIGHT_MEDIUM_MAX_PERCENT,
            'high_gt_percent' => self::WEIGHT_MEDIUM_MAX_PERCENT,
        ];
    }
}
