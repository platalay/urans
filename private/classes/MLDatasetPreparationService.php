<?php

class MLDatasetPreparationService
{
    private PDO $database;
    private NotificationFeatureBuilder $featureBuilder;
    private RuleBasedRiskLabelBuilder $labelBuilder;

    public function __construct(PDO $database)
    {
        $this->database = $database;
        $this->featureBuilder = new NotificationFeatureBuilder($database);
        $this->labelBuilder = new RuleBasedRiskLabelBuilder($database);
    }

    public function prepare(array $criteria): array
    {
        $dateFrom = trim((string)($criteria['date_from'] ?? ''));
        $dateTo = trim((string)($criteria['date_to'] ?? ''));
        $countryIds = $this->normalizeIntArray($criteria['country_ids'] ?? []);
        $activityTypes = $this->normalizeStringArray($criteria['activity_types'] ?? []);
        $selectedFeatureGroups = $this->normalizeFeatureGroupKeys($criteria['selected_feature_groups'] ?? []);
        $minimumCompleteness = (float)($criteria['minimum_completeness'] ?? 0);
        $missingPolicy = strtoupper(trim((string)($criteria['missing_policy'] ?? 'KEEP_NULL')));
        $previewLimit = (int)($criteria['preview_limit'] ?? 20);
        $datasetSource = trim((string)($criteria['dataset_source'] ?? 'notification_records'));

        if ($previewLimit <= 0) {
            $previewLimit = 20;
        }

        if ($previewLimit > 20) {
            $previewLimit = 20;
        }

        $featureCodes = array_key_exists('selected_feature_codes', $criteria)
            ? $this->validateExplicitFeatureCodes($criteria['selected_feature_codes'])
            : $this->featureBuilder->expandFeatureGroups($selectedFeatureGroups);
        $featureCodes = array_values(array_diff($featureCodes, $this->featureBuilder->labelLeakageFeatureCodes()));
        if (empty($featureCodes)) {
            throw new InvalidArgumentException('ML_FEATURE_SELECTION_REQUIRED');
        }

        $featureDefinitions = $this->featureBuilder->describeFeatures($featureCodes);

        $notificationIds = $this->fetchCandidateNotificationIds($dateFrom, $dateTo, $countryIds, $activityTypes);

        $summary = [
            'total_notifications' => count($notificationIds),
            'rows_built' => 0,
            'rows_excluded' => 0,
            'selected_feature_count' => count($featureCodes),
            'average_completeness' => 0.0,
            'label_distribution' => [
                'LOW' => 0,
                'MEDIUM' => 0,
                'HIGH' => 0,
            ],
        ];

        $rows = [];
        $warnings = [];
        $missingSummary = [];
        $completenessTotal = 0.0;

        foreach ($featureDefinitions as $definition) {
            $missingSummary[$definition['code']] = [
                'feature_code' => $definition['code'],
                'missing_count' => 0,
                'missing_percent' => 0.0,
            ];
        }

        foreach ($notificationIds as $notificationId) {
            $featureRow = $this->featureBuilder->build((int)$notificationId, $featureCodes);
            $labelRow = $this->labelBuilder->build((int)$notificationId);

            $rowWarnings = array_merge(
                $featureRow['metadata']['warnings'] ?? [],
                $labelRow['rule_reasons'] ?? []
            );

            $features = $featureRow['features'] ?? [];
            $availableCount = (int)($featureRow['metadata']['available_feature_count'] ?? 0);
            $selectedCount = (int)($featureRow['metadata']['selected_feature_count'] ?? 0);
            $completeness = (float)($featureRow['metadata']['completeness_percent'] ?? 0);

            $row = [
                'notification_id' => (int)$notificationId,
                'vessel_master_id' => $featureRow['vessel_master_id'] ?? null,
                'assessment_datetime' => $featureRow['assessment_datetime'] ?? '',
                'features' => [],
                'label_code' => $labelRow['label_code'] ?? 'RISK_LEVEL',
                'label_value' => $labelRow['label_value'] ?? 'LOW',
                'completeness_percent' => $completeness,
            ];

            foreach ($featureDefinitions as $definition) {
                $featureCode = $definition['code'];
                $rawValue = $features[$featureCode] ?? null;
                $row['features'][$featureCode] = $this->applyMissingPolicy($rawValue, $definition['type'], $missingPolicy);

                if ($rawValue === null) {
                    $missingSummary[$featureCode]['missing_count']++;
                }
            }

            if ($selectedCount > 0) {
                $completenessTotal += $completeness;
            }

            if ($completeness < $minimumCompleteness) {
                $summary['rows_excluded']++;
                continue;
            }

            $summary['rows_built']++;
            $summary['label_distribution'][$row['label_value']] = ($summary['label_distribution'][$row['label_value']] ?? 0) + 1;

            if (count($rows) < $previewLimit) {
                $rows[] = $row;
            }

            if (!empty($rowWarnings)) {
                $warnings = array_values(array_unique(array_merge($warnings, $rowWarnings)));
            }
        }

        foreach ($missingSummary as $featureCode => $entry) {
            $entry['missing_percent'] = $summary['rows_built'] > 0
                ? round(($entry['missing_count'] / max(1, $summary['rows_built'])) * 100, 2)
                : 0.0;
            $missingSummary[$featureCode] = $entry;
        }

        $summary['average_completeness'] = $summary['rows_built'] > 0
            ? round($completenessTotal / max(1, $summary['rows_built']), 2)
            : 0.0;

        $columns = [
            ['key' => 'notification_id', 'label' => 'notification_id'],
            ['key' => 'vessel_master_id', 'label' => 'vessel_master_id'],
            ['key' => 'assessment_datetime', 'label' => 'assessment_datetime'],
        ];

        foreach ($featureDefinitions as $definition) {
            $columns[] = [
                'key' => $definition['code'],
                'label' => $definition['code'],
                'type' => $definition['type'],
            ];
        }

        $columns[] = [
            'key' => 'label_value',
            'label' => 'RISK_LEVEL',
        ];
        $columns[] = [
            'key' => 'completeness_percent',
            'label' => 'completeness_percent',
        ];

        return [
            'summary' => $summary,
            'columns' => $columns,
            'rows' => $rows,
            'missing_data_summary' => array_values($missingSummary),
            'warnings' => array_values(array_unique($warnings)),
            'dataset_source' => $datasetSource,
        ];
    }

    private function validateExplicitFeatureCodes($values): array
    {
        if (!is_array($values)) {
            throw new InvalidArgumentException('ML_FEATURE_SELECTION_INVALID');
        }

        $requestedCodes = [];
        foreach ($values as $value) {
            if (!is_scalar($value)) {
                throw new InvalidArgumentException('ML_FEATURE_SELECTION_INVALID');
            }
            $code = trim((string)$value);
            if ($code !== '') {
                $requestedCodes[] = $code;
            }
        }
        $requestedCodes = array_values(array_unique($requestedCodes));

        if (empty($requestedCodes)) {
            throw new InvalidArgumentException('ML_FEATURE_SELECTION_REQUIRED');
        }

        $supportedCodes = array_flip($this->featureBuilder->supportedFeatureCodes());
        foreach ($requestedCodes as $code) {
            if (!isset($supportedCodes[$code])) {
                throw new InvalidArgumentException('ML_FEATURE_CODE_UNKNOWN');
            }
        }

        $definitionsByCode = [];
        foreach ($this->featureBuilder->describeFeatures($requestedCodes) as $definition) {
            $definitionsByCode[(string)($definition['code'] ?? '')] = $definition;
        }
        foreach ($requestedCodes as $code) {
            $definition = $definitionsByCode[$code] ?? null;
            if ($definition === null) {
                throw new InvalidArgumentException('ML_FEATURE_CODE_UNKNOWN');
            }
            if (empty($definition['is_active']) || trim((string)($definition['unavailable_reason'] ?? '')) !== '') {
                throw new InvalidArgumentException('ML_FEATURE_CODE_UNAVAILABLE');
            }
        }

        return $requestedCodes;
    }

    private function fetchCandidateNotificationIds(string $dateFrom, string $dateTo, array $countryIds, array $activityTypes): array
    {
        $where = ['n.notification_date BETWEEN :date_from AND :date_to'];
        $params = [
            ':date_from' => $dateFrom,
            ':date_to' => $dateTo,
        ];

        $countryNames = $this->fetchCountryNamesByIds($countryIds);
        if (!empty($countryIds) || !empty($countryNames)) {
            $countryConditions = [];
            if (!empty($countryIds)) {
                $countryIdPlaceholders = [];
                foreach ($countryIds as $index => $countryId) {
                    $placeholder = ':country_id_' . $index;
                    $countryIdPlaceholders[] = $placeholder;
                    $params[$placeholder] = (int)$countryId;
                }
                $countryConditions[] = 'vm.flag_state_id IN (' . implode(',', $countryIdPlaceholders) . ')';
            }
            if (!empty($countryNames)) {
                $countryNamePlaceholders = [];
                foreach ($countryNames as $index => $countryName) {
                    $placeholder = ':country_name_' . $index;
                    $countryNamePlaceholders[] = $placeholder;
                    $params[$placeholder] = strtoupper((string)$countryName);
                }
                $countryConditions[] = 'UPPER(COALESCE(NULLIF(vm.flag_country, ""), "")) IN (' . implode(',', $countryNamePlaceholders) . ')';
            }
            if (!empty($countryConditions)) {
                $where[] = '(' . implode(' OR ', $countryConditions) . ')';
            }
        }

        if (!empty($activityTypes)) {
            $activityPlaceholders = [];
            foreach ($activityTypes as $index => $activityType) {
                $placeholder = ':activity_type_' . $index;
                $activityPlaceholders[] = $placeholder;
                $params[$placeholder] = strtoupper((string)$activityType);
            }
            $where[] = 'n.activity_type IN (' . implode(',', $activityPlaceholders) . ')';
        }

        $sql = '
            SELECT n.id
            FROM notifications n
            LEFT JOIN vessel_master vm
                ON vm.id = n.vessel_master_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY n.notification_date ASC, n.notification_time ASC, n.id ASC
            LIMIT 5000
        ';

        $stmt = $this->database->prepare($sql);
        foreach ($params as $placeholder => $value) {
            $stmt->bindValue($placeholder, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }

        $stmt->execute();

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    private function fetchCountryNamesByIds(array $countryIds): array
    {
        if (empty($countryIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($countryIds), '?'));
        $stmt = $this->database->prepare(
            'SELECT country_name_en FROM ref_countries WHERE id IN (' . $placeholders . ')'
        );
        $stmt->execute($countryIds);

        return array_map('strtoupper', array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
    }

    private function normalizeIntArray($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $normalized = [];
        foreach ($values as $value) {
            $id = (int)$value;
            if ($id > 0) {
                $normalized[] = $id;
            }
        }

        return array_values(array_unique($normalized));
    }

    private function normalizeStringArray($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $normalized = [];
        foreach ($values as $value) {
            $text = strtoupper(trim((string)$value));
            if ($text !== '') {
                $normalized[] = $text;
            }
        }

        return array_values(array_unique($normalized));
    }

    private function normalizeFeatureGroupKeys($values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $normalized = [];
        foreach ($values as $value) {
            if (!is_scalar($value)) {
                continue;
            }

            $text = strtolower(trim((string)$value));
            if ($text !== '') {
                $normalized[] = $text;
            }
        }

        return array_values(array_unique($normalized));
    }

    private function applyMissingPolicy($value, string $type, string $missingPolicy)
    {
        if ($value !== null) {
            return $value;
        }

        if ($missingPolicy === 'ZERO_FOR_COUNT_FLAG' && in_array($type, ['count', 'flag'], true)) {
            return 0;
        }

        return null;
    }
}
