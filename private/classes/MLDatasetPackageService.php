<?php

class MLDatasetPackageService
{
    private const STATUS_PREPARING = 'PREPARING';
    private const STATUS_READY = 'READY';
    private const STATUS_EMPTY_DATASET = 'EMPTY_DATASET';
    private const STATUS_INVALID_LABEL_DISTRIBUTION = 'INVALID_LABEL_DISTRIBUTION';
    private const STATUS_FAILED = 'FAILED';

    private const FEATURE_SET_VERSION = 'FS-1.0';
    private const LABEL_VERSION = 'RULE_BASED_V1';
    private const GOVERNANCE_LABEL_DEFINITION_REF = 'LD-RISK-001:v1.0';

    private const RUN_ID_PATTERN = '/\ADS-\d{8}-\d{6}-[A-F0-9]{4,8}\z/';
    private const MAX_DATE_RANGE_DAYS = 366;

    private PDO $database;
    private NotificationFeatureBuilder $featureBuilder;
    private RuleBasedRiskLabelBuilder $labelBuilder;
    private ?MLLabelDefinitionResolver $labelDefinitionResolver = null;
    private ?MLLabelDefinitionResolver $governanceDefinitionResolver = null;
    private ?MLLabelDefinitionEvaluator $labelDefinitionEvaluator = null;

    public function __construct(
        PDO $database,
        ?NotificationFeatureBuilder $featureBuilder = null,
        ?RuleBasedRiskLabelBuilder $labelBuilder = null,
        ?MLLabelDefinitionResolver $labelDefinitionResolver = null,
        ?MLLabelDefinitionEvaluator $labelDefinitionEvaluator = null,
        ?MLLabelDefinitionResolver $governanceDefinitionResolver = null
    )
    {
        $this->database = $database;
        $this->featureBuilder = $featureBuilder ?? new NotificationFeatureBuilder($database);
        $this->labelBuilder = $labelBuilder ?? new RuleBasedRiskLabelBuilder($database);
        $this->labelDefinitionResolver = $labelDefinitionResolver;
        $this->labelDefinitionEvaluator = $labelDefinitionEvaluator;
        $this->governanceDefinitionResolver = $governanceDefinitionResolver;
    }

    public function createRun(array $criteria, int $createdBy): array
    {
        $normalized = $this->normalizeCriteria($criteria);
        $governanceDefinitionRef = (string)$normalized['label_definition_ref'];
        $governanceDefinition = $this->governanceDefinitionResolver()->resolve($governanceDefinitionRef);
        $governanceDefinitionSnapshot = $this->governanceDefinitionResolver()->canonicalSerialize($governanceDefinitionRef);
        $governanceDefinitionHash = $this->governanceDefinitionResolver()->canonicalHash($governanceDefinitionRef);
        $shadowParityEnabled = (bool)($normalized['shadow_parity_enabled'] ?? false);
        $shadowDefinitionRef = (string)($normalized['shadow_definition_ref'] ?? 'LD-RISK-001:v1.0');
        $shadowDefinition = null;
        $shadowDefinitionHash = null;
        $shadowDefinitionSnapshot = null;

        if ($shadowParityEnabled) {
            try {
                $shadowDefinition = $this->labelDefinitionResolver()->resolve($shadowDefinitionRef);
                $shadowDefinitionSnapshot = $this->labelDefinitionResolver()->canonicalSerialize($shadowDefinitionRef);
                $shadowDefinitionHash = $this->labelDefinitionResolver()->canonicalHash($shadowDefinitionRef);
            } catch (Throwable $exception) {
                $shadowDefinition = null;
                $shadowDefinitionSnapshot = null;
                $shadowDefinitionHash = null;
            }
        }
        $this->ensureStorageDirectories();

        $runId = $this->generateRunId();
        $this->assertValidRunId($runId);

        $runDir = $this->runDatasetDir($runId);
        $tmpRunDir = $this->runTmpDir($runId);

        $this->createDirectory($runDir);
        $this->createDirectory($tmpRunDir);

        $now = gmdate('c');
        $labelDefinitionHash = $this->labelDefinitionHash($normalized);

        $manifest = [
            'dataset_run_id' => $runId,
            'status' => self::STATUS_PREPARING,
            'run_message' => null,
            'date_from' => $normalized['date_from'],
            'date_to' => $normalized['date_to'],
            'country_ids' => $normalized['country_ids'],
            'activity_types' => $normalized['activity_types'],
            'selected_feature_groups' => $normalized['selected_feature_groups'],
            'selected_feature_codes' => $normalized['selected_feature_codes'],
            'selected_feature_types' => $normalized['selected_feature_types'],
            'selected_feature_requirements' => $normalized['selected_feature_requirements'],
            'completeness_feature_codes' => $normalized['completeness_feature_codes'],
            'required_feature_codes' => $normalized['required_feature_codes'],
            'label_rules' => $normalized['label_rules'],
            'label_rule_configuration_status' => 'CONFIGURED_AND_APPLIED_TO_LABEL_EXECUTION',
            'label_rule_configuration_fallback' => 'NEW_RUNS_WITHOUT_LABEL_RULE_CODES_USE_STEP_15_DEFAULTS; OLD_MANIFESTS_RETAIN_LEGACY_LABEL_EXECUTION',
            'missing_weight_policy' => $normalized['missing_weight_policy'],
            'ambiguous_weight_policy' => $normalized['ambiguous_weight_policy'],
            'label_feature_overlap_warnings' => $normalized['label_feature_overlap_warnings'],
            'label_definition_ref' => $governanceDefinitionRef,
            'label_definition_code' => $governanceDefinition['label_definition_code'],
            'label_definition_version' => $governanceDefinition['label_definition_version'],
            'label_definition_snapshot' => $governanceDefinitionSnapshot,
            'governance_definition_hash' => $governanceDefinitionHash,
            'governance_definition_hash_algorithm_version' => $governanceDefinition['hash_algorithm_version'],
            'shadow_parity_enabled' => $shadowParityEnabled,
            'shadow_definition_ref' => $shadowParityEnabled ? $shadowDefinitionRef : null,
            'shadow_definition_hash' => $shadowDefinitionHash,
            'shadow_definition_snapshot' => $shadowDefinitionSnapshot,
            'shadow_parity_status' => $shadowParityEnabled ? 'NOT_STARTED' : 'DISABLED',
            'shadow_match_count' => 0,
            'shadow_mismatch_count' => 0,
            'shadow_error_count' => 0,
            'minimum_completeness' => $normalized['minimum_completeness'],
            'missing_policy' => $normalized['missing_policy'],
            'total_days' => count($normalized['days']),
            'processed_days' => 0,
            'processed_rows' => 0,
            'total_notifications' => 0,
            'rows_built' => 0,
            'rows_excluded' => 0,
            'feature_count' => count($normalized['selected_feature_codes']),
            'average_completeness' => 0.0,
            'label_distribution' => [
                'LOW' => 0,
                'MEDIUM' => 0,
                'HIGH' => 0,
            ],
            'trained_classes' => [],
            'missing_classes' => ['LOW', 'MEDIUM', 'HIGH'],
            'model_scope' => 'no_labeled_classes',
            'warnings' => array_values(array_unique(array_merge(
                !empty($normalized['leakage_feature_codes'])
                    ? array_map(static fn(string $code): string => 'DATA_LEAKAGE_EXCLUDED:' . $code, $normalized['leakage_feature_codes'])
                    : [],
                $normalized['label_feature_overlap_warnings']
            ))),
            'exclusion_breakdown' => $this->defaultExclusionBreakdown(),
            'label_debug_summary' => $this->defaultLabelDebugSummary(),
            'label_source_diagnostics' => $this->defaultLabelSourceDiagnostics(),
            'label_coverage_summary' => $this->defaultLabelCoverageSummary(),
            'minimum_rows_per_class' => 20,
            'can_train_model' => false,
            'current_processing_date' => null,
            'next_date' => $normalized['days'][0] ?? null,
            'created_by' => $createdBy,
            'created_at' => $now,
            'started_at' => $now,
            'completed_at' => null,
            'failed_at' => null,
            'failure_message' => null,
            'dataset_file' => 'dataset.csv',
            'exclusion_report_file' => 'exclusion_report.csv',
            'feature_file' => 'features.json',
            'label_file' => 'label.json',
            'label_audit_file' => 'label_audit.csv',
            'label_definition_hash' => $labelDefinitionHash,
            'days' => $normalized['days'],
            'preview_limit' => max(1, min(20, (int)$normalized['preview_limit'])),
        ];

        $featuresMetadata = [
            'dataset_run_id' => $runId,
            'feature_set_version' => self::FEATURE_SET_VERSION,
            'generated_at' => $now,
            'features' => $normalized['feature_definitions'],
            'ordered_feature_codes' => $normalized['selected_feature_codes'],
            'feature_groups' => $normalized['selected_feature_groups'],
            'completeness_feature_codes' => $normalized['completeness_feature_codes'],
            'required_feature_codes' => $normalized['required_feature_codes'],
        ];

        $labelMetadata = [
            'dataset_run_id' => $runId,
            'label_code' => 'RISK_LEVEL',
            'allowed_values' => ['LOW', 'MEDIUM', 'HIGH'],
            'source' => 'RULE_BASED_RISK',
            'label_source_field' => 'event_outcome_score',
            'label_source_tables' => [
                'notification_preliminary_weight.excess_percent',
                'vessel_compliance_records',
                'transhipment_controls',
            ],
            'thresholds' => [
                'low_max_percent' => 5,
                'medium_max_percent' => 10,
                'high_gt_percent' => 10,
            ],
            'class_definitions' => [
                'LOW' => 'confirmed completed compliant outcome and absolute weight difference <= 5% with no confirmed violation',
                'MEDIUM' => 'confirmed difference > 5% and <= 10% or warning/admin outcome',
                'HIGH' => 'confirmed difference > 10% or severe confirmed outcome',
                'UNLABELED' => 'insufficient confirmed outcome evidence',
            ],
            'fallback_label' => null,
            'null_handling' => 'generated_label=NULL, exclusion_reason=LABEL_SOURCE_MISSING|LABEL_RULE_UNMATCHED',
            'label_version' => self::LABEL_VERSION,
            'label_definition_hash' => $labelDefinitionHash,
            'label_definition_ref' => $governanceDefinitionRef,
            'label_definition_code' => $governanceDefinition['label_definition_code'],
            'label_definition_version' => $governanceDefinition['label_definition_version'],
            'governance_definition_hash' => $governanceDefinitionHash,
            'governance_definition_hash_algorithm_version' => $governanceDefinition['hash_algorithm_version'],
            'governance_definition_snapshot' => $governanceDefinitionSnapshot,
            'governance_resolved_rules' => $governanceDefinition['ordered_rules'],
            'label_rules' => $normalized['label_rules'],
            'label_rule_configuration_status' => 'CONFIGURED_AND_APPLIED_TO_LABEL_EXECUTION',
            'label_rule_configuration_fallback' => 'NEW_RUNS_WITHOUT_LABEL_RULE_CODES_USE_STEP_15_DEFAULTS; OLD_MANIFESTS_RETAIN_LEGACY_LABEL_EXECUTION',
            'missing_weight_policy' => $normalized['missing_weight_policy'],
            'ambiguous_weight_policy' => $normalized['ambiguous_weight_policy'],
            'feature_overlap_warnings' => $normalized['label_feature_overlap_warnings'],
            'generated_at' => $now,
        ];

        $this->writeCsvRow($runDir . DIRECTORY_SEPARATOR . 'dataset.csv.part', $this->csvHeader($manifest), true);
        $this->writeCsvRow($runDir . DIRECTORY_SEPARATOR . 'exclusion_report.csv.part', $this->exclusionCsvHeader(), true);
        $this->writeCsvRow($runDir . DIRECTORY_SEPARATOR . 'label_audit.csv.part', $this->labelAuditCsvHeader(), true);
        $this->writeJson($runDir . DIRECTORY_SEPARATOR . 'manifest.json.part', $manifest);
        $this->writeJson($runDir . DIRECTORY_SEPARATOR . 'features.json.part', $featuresMetadata);
        $this->writeJson($runDir . DIRECTORY_SEPARATOR . 'label.json.part', $labelMetadata);
        $this->appendLog($runId, 'RUN_CREATED');

        $this->audit('ML_DATASET_PREPARE_START', $runId, [
            'dataset_run_id' => $runId,
            'date_from' => $manifest['date_from'],
            'date_to' => $manifest['date_to'],
            'selected_feature_count' => $manifest['feature_count'],
            'rows_built' => 0,
            'rows_excluded' => 0,
            'status' => $manifest['status'],
            'actor_user_id' => $createdBy,
        ]);

        return $this->buildStatusPayload($manifest, []);
    }

    public function processDay(string $runId, string $processDate): array
    {
        $this->assertValidRunId($runId);
        $processDate = $this->normalizeDate($processDate, 'process_date');

        $manifest = $this->loadManifest($runId);
        if (!in_array($manifest['status'], [self::STATUS_PREPARING, self::STATUS_FAILED], true)) {
            throw new RuntimeException('RUN_NOT_PROCESSABLE');
        }

        if (!in_array($processDate, $manifest['days'], true)) {
            throw new RuntimeException('PROCESS_DATE_OUT_OF_RANGE');
        }

        $readyDayPath = $this->dayReadyFilePath($runId, $processDate);
        $readyExclusionPath = $this->dayExclusionReadyFilePath($runId, $processDate);
        $readyLabelAuditPath = $this->dayLabelAuditReadyFilePath($runId, $processDate);
        $summaryPath = $this->daySummaryPath($runId, $processDate);

        if (is_file($readyDayPath) && is_file($readyExclusionPath) && is_file($readyLabelAuditPath) && is_file($summaryPath)) {
            $aggregate = $this->rebuildAggregate($manifest, $runId);
            $manifest = $this->applyAggregateToManifest($manifest, $aggregate);
            $manifest['status'] = self::STATUS_PREPARING;
            $manifest['run_message'] = null;
            $manifest['failure_message'] = null;
            $manifest['failed_at'] = null;
            $this->saveManifestPart($runId, $manifest);
            return $this->buildStatusPayload($manifest, $this->previewRows($manifest));
        }

        $manifest['status'] = self::STATUS_PREPARING;
        $manifest['run_message'] = null;
        $manifest['failed_at'] = null;
        $manifest['failure_message'] = null;
        $manifest['current_processing_date'] = $processDate;
        $this->saveManifestPart($runId, $manifest);

        $dayPartPath = $this->dayPartFilePath($runId, $processDate);
        $dayExclusionPartPath = $this->dayExclusionPartFilePath($runId, $processDate);

        try {
            $notificationIds = $this->fetchCandidateNotificationIdsForDay(
                $processDate,
                $manifest['country_ids'],
                $manifest['activity_types']
            );

            $daySummary = $this->processDayRows(
                $dayPartPath,
                $notificationIds,
                $manifest
            );

            if (is_file($readyDayPath)) {
                @unlink($readyDayPath);
            }
            if (is_file($readyExclusionPath)) {
                @unlink($readyExclusionPath);
            }
            if (is_file($readyLabelAuditPath)) {
                @unlink($readyLabelAuditPath);
            }
            if (!@rename($dayPartPath, $readyDayPath)) {
                throw new RuntimeException('DAY_FILE_FINALIZE_FAILED');
            }
            if (!@rename($dayExclusionPartPath, $readyExclusionPath)) {
                throw new RuntimeException('DAY_EXCLUSION_FILE_FINALIZE_FAILED');
            }
            if (!@rename($this->dayLabelAuditPartFilePath($runId, $processDate), $readyLabelAuditPath)) {
                throw new RuntimeException('DAY_LABEL_AUDIT_FILE_FINALIZE_FAILED');
            }

            $this->writeJson($summaryPath, $daySummary);
            $this->appendLog($runId, 'DAY_PROCESSED', [
                'process_date' => $processDate,
                'total_notifications' => $daySummary['total_notifications'],
                'rows_built' => $daySummary['rows_built'],
                'rows_excluded' => $daySummary['rows_excluded'],
            ]);
            $this->appendLog($runId, 'LABEL_DEBUG_SAMPLES', [
                'process_date' => $processDate,
                'label_source_field' => $daySummary['label_source_diagnostics']['label_source_field'] ?? 'event_outcome_score',
                'samples' => $daySummary['label_source_diagnostics']['sample_rows'] ?? [],
            ]);

            $manifest = $this->loadManifest($runId);
            $aggregate = $this->rebuildAggregate($manifest, $runId);
            $manifest = $this->applyAggregateToManifest($manifest, $aggregate);
            $manifest['status'] = self::STATUS_PREPARING;
            $manifest['run_message'] = null;
            $manifest['failed_at'] = null;
            $manifest['failure_message'] = null;
            $this->saveManifestPart($runId, $manifest);

            return $this->buildStatusPayload($manifest, []);
        } catch (Throwable $exception) {
            $this->failRun($runId, $exception->getMessage(), $processDate);
            throw $exception;
        }
    }

    public function finalizeRun(string $runId): array
    {
        $this->assertValidRunId($runId);

        $manifest = $this->loadManifest($runId);
        if ($manifest['status'] === self::STATUS_READY) {
            return $this->buildStatusPayload($manifest, $this->previewRows($manifest));
        }

        if ($manifest['processed_days'] < $manifest['total_days']) {
            throw new RuntimeException('RUN_INCOMPLETE_DAYS');
        }

        $runDir = $this->runDatasetDir($runId);
        $datasetPartPath = $runDir . DIRECTORY_SEPARATOR . 'dataset.csv.part';
        $exclusionPartPath = $runDir . DIRECTORY_SEPARATOR . 'exclusion_report.csv.part';
        $labelAuditPartPath = $runDir . DIRECTORY_SEPARATOR . 'label_audit.csv.part';

        $this->mergeDailyFiles($runId, $manifest, $datasetPartPath);
        $this->mergeDailyExclusionFiles($runId, $manifest, $exclusionPartPath);
        $this->mergeDailyLabelAuditFiles($runId, $manifest, $labelAuditPartPath);
        if (!empty($manifest['shadow_parity_enabled'])) {
            try {
                $this->mergeDailyShadowParityArtifacts($runId, $manifest);
            } catch (Throwable $exception) {
                $manifest['shadow_error_count'] = (int)($manifest['shadow_error_count'] ?? 0) + 1;
                $manifest['shadow_parity_status'] = 'SHADOW_ERROR';
            }
        }

        $now = gmdate('c');
        $distinctClassCount = $this->countDistinctLabelClasses($manifest['label_distribution'] ?? []);
        if ((int)($manifest['processed_rows'] ?? 0) > 0 && (int)($manifest['rows_built'] ?? 0) === 0) {
            $manifest['status'] = self::STATUS_EMPTY_DATASET;
            $manifest['run_message'] = 'No training rows were generated. Review exclusion reasons.';
        } elseif ((int)($manifest['rows_built'] ?? 0) > 0 && $distinctClassCount < 2) {
            $manifest['status'] = self::STATUS_INVALID_LABEL_DISTRIBUTION;
            $onlyClass = $this->singleClassLabel($manifest['label_distribution'] ?? []);
            $manifest['run_message'] = 'Training requires at least two label classes. Current dataset contains only ' . ($onlyClass ?? 'one class') . '.';
        } else {
            $manifest['status'] = self::STATUS_READY;
            $manifest['run_message'] = null;
        }
        $manifest['current_processing_date'] = null;
        $manifest['completed_at'] = $now;
        $manifest['failed_at'] = null;
        if ($manifest['status'] === self::STATUS_EMPTY_DATASET) {
            $manifest['failure_message'] = 'No training rows were generated. Review exclusion reasons.';
        } elseif ($manifest['status'] === self::STATUS_INVALID_LABEL_DISTRIBUTION) {
            $manifest['failure_message'] = $manifest['run_message'];
        } else {
            $manifest['failure_message'] = null;
        }

        $this->saveManifestPart($runId, $manifest);

        $this->finalizePackageFiles($runDir);

        $this->appendLog($runId, 'RUN_FINALIZED', [
            'rows_built' => $manifest['rows_built'],
            'rows_excluded' => $manifest['rows_excluded'],
            'total_notifications' => $manifest['total_notifications'],
        ]);

        $this->audit('ML_DATASET_PREPARE_COMPLETE', $runId, [
            'dataset_run_id' => $runId,
            'date_from' => $manifest['date_from'],
            'date_to' => $manifest['date_to'],
            'selected_feature_count' => $manifest['feature_count'],
            'rows_built' => $manifest['rows_built'],
            'rows_excluded' => $manifest['rows_excluded'],
            'status' => $manifest['status'],
            'actor_user_id' => (int)($manifest['created_by'] ?? 0),
        ]);

        $manifest = $this->loadManifest($runId);
        return $this->buildStatusPayload($manifest, $this->previewRows($manifest));
    }

    public function getRunStatus(string $runId): array
    {
        $this->assertValidRunId($runId);
        $manifest = $this->loadManifest($runId);

        $preview = [];
        if (in_array(($manifest['status'] ?? ''), [self::STATUS_READY, self::STATUS_EMPTY_DATASET, self::STATUS_INVALID_LABEL_DISTRIBUTION], true)) {
            $preview = $this->previewRows($manifest);
        }

        return $this->buildStatusPayload($manifest, $preview);
    }

    public function getLatestRunStatus(?int $createdBy = null): ?array
    {
        $datasetsDir = $this->mlDatasetsPath();
        if (!is_dir($datasetsDir)) {
            return null;
        }

        $folders = @scandir($datasetsDir);
        if (!is_array($folders)) {
            return null;
        }

        $latestManifest = null;
        foreach ($folders as $folder) {
            if ($folder === '.' || $folder === '..') {
                continue;
            }
            if (!preg_match(self::RUN_ID_PATTERN, $folder)) {
                continue;
            }

            $manifest = $this->loadManifestNoThrow($folder);
            if ($manifest === null) {
                continue;
            }
            if ($createdBy !== null && (int)($manifest['created_by'] ?? 0) !== $createdBy) {
                continue;
            }

            if ($latestManifest === null || strcmp((string)($manifest['created_at'] ?? ''), (string)($latestManifest['created_at'] ?? '')) > 0) {
                $latestManifest = $manifest;
            }
        }

        if ($latestManifest === null) {
            return null;
        }

        $preview = [];
        if (in_array(($latestManifest['status'] ?? ''), [self::STATUS_READY, self::STATUS_EMPTY_DATASET, self::STATUS_INVALID_LABEL_DISTRIBUTION], true)) {
            $preview = $this->previewRows($latestManifest);
        }

        return $this->buildStatusPayload($latestManifest, $preview);
    }

    public function failRun(string $runId, string $failureMessage, ?string $processDate = null): array
    {
        $this->assertValidRunId($runId);
        $manifest = $this->loadManifest($runId);

        if (($manifest['status'] ?? '') === self::STATUS_READY) {
            throw new RuntimeException('RUN_ALREADY_READY');
        }

        $manifest['status'] = self::STATUS_FAILED;
        $manifest['failed_at'] = gmdate('c');
        $manifest['failure_message'] = $failureMessage;
        $manifest['run_message'] = $failureMessage;
        if ($processDate !== null) {
            $manifest['current_processing_date'] = $processDate;
        }

        $this->saveManifestPart($runId, $manifest);
        $this->appendLog($runId, 'RUN_FAILED', [
            'process_date' => $processDate,
            'failure_message' => $failureMessage,
        ]);

        $this->audit('ML_DATASET_PREPARE_FAIL', $runId, [
            'dataset_run_id' => $runId,
            'date_from' => $manifest['date_from'] ?? null,
            'date_to' => $manifest['date_to'] ?? null,
            'selected_feature_count' => $manifest['feature_count'] ?? null,
            'rows_built' => $manifest['rows_built'] ?? 0,
            'rows_excluded' => $manifest['rows_excluded'] ?? 0,
            'status' => $manifest['status'],
            'actor_user_id' => (int)($manifest['created_by'] ?? 0),
            'failure_message' => $failureMessage,
        ]);

        return $this->buildStatusPayload($manifest, []);
    }

    public function downloadPath(string $runId, string $fileName): array
    {
        $this->assertValidRunId($runId);

        $allowed = [
            'dataset.csv',
            'exclusion_report.csv',
            'manifest.json',
            'features.json',
            'label.json',
            'label_audit.csv',
            'preparation.log',
        ];

        if (!in_array($fileName, $allowed, true)) {
            throw new RuntimeException('INVALID_DOWNLOAD_FILE');
        }

        $runDir = $this->runDatasetDir($runId);
        $fullPath = $runDir . DIRECTORY_SEPARATOR . $fileName;

        if (!is_file($fullPath)) {
            throw new RuntimeException('DOWNLOAD_FILE_NOT_FOUND');
        }

        $realRunDir = realpath($runDir);
        $realFilePath = realpath($fullPath);
        if ($realRunDir === false || $realFilePath === false) {
            throw new RuntimeException('DOWNLOAD_PATH_INVALID');
        }

        if (strpos($realFilePath, $realRunDir) !== 0) {
            throw new RuntimeException('DOWNLOAD_PATH_REJECTED');
        }

        return [
            'file_name' => $fileName,
            'file_path' => $realFilePath,
        ];
    }

    public function readLabelAudit(string $runId, ?string $label = null, int $page = 1, int $pageSize = 25, ?int $notificationId = null): array
    {
        $this->assertValidRunId($runId);
        $manifest = $this->loadManifest($runId);
        $auditPath = $this->runDatasetDir($runId) . DIRECTORY_SEPARATOR . 'label_audit.csv';
        if (!is_file($auditPath)) {
            return ['available' => false, 'rows' => [], 'total_rows' => 0, 'page' => 1, 'page_size' => 0];
        }

        $label = strtoupper(trim((string)$label));
        if ($label !== '' && !in_array($label, ['LOW', 'MEDIUM', 'HIGH'], true)) {
            throw new InvalidArgumentException('LABEL_AUDIT_LABEL_INVALID');
        }
        $page = max(1, $page);
        $pageSize = max(1, min(100, $pageSize));
        $handle = @fopen($auditPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('LABEL_AUDIT_READ_FAILED');
        }
        $header = fgetcsv($handle);
        if (!is_array($header)) {
            fclose($handle);
            throw new RuntimeException('LABEL_AUDIT_INVALID');
        }

        $matches = [];
        while (($csvRow = fgetcsv($handle)) !== false) {
            $row = [];
            foreach ($header as $index => $column) {
                $row[$column] = $csvRow[$index] ?? '';
            }
            if (($label !== '' && strtoupper((string)($row['final_label'] ?? '')) !== $label)
                || ($notificationId !== null && (int)($row['notification_id'] ?? 0) !== $notificationId)) {
                continue;
            }
            foreach (['triggered_rules', 'rule_severities', 'rule_evidence'] as $jsonField) {
                $decoded = json_decode((string)($row[$jsonField] ?? ''), true);
                $row[$jsonField] = is_array($decoded) ? $decoded : [];
            }
            $matches[] = $row;
        }
        fclose($handle);

        $offset = ($page - 1) * $pageSize;
        return [
            'available' => true,
            'dataset_run_id' => $runId,
            'label_definition_hash' => $manifest['label_definition_hash'] ?? null,
            'rows' => array_slice($matches, $offset, $pageSize),
            'total_rows' => count($matches),
            'page' => $page,
            'page_size' => $pageSize,
        ];
    }

    private function processDayRows(string $dayPartPath, array $notificationIds, array $manifest): array
    {
        $header = $this->csvHeader($manifest);
        $handle = @fopen($dayPartPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('DAY_FILE_CREATE_FAILED');
        }

        if (fputcsv($handle, $header) === false) {
            fclose($handle);
            throw new RuntimeException('DAY_HEADER_WRITE_FAILED');
        }

        $dayExclusionPartPath = str_replace('.csv.part', '.exclusion.csv.part', $dayPartPath);
        $dayLabelAuditPartPath = str_replace('.csv.part', '.label_audit.csv.part', $dayPartPath);
        $exclusionHandle = @fopen($dayExclusionPartPath, 'wb');
        if ($exclusionHandle === false) {
            fclose($handle);
            throw new RuntimeException('DAY_EXCLUSION_FILE_CREATE_FAILED');
        }

        if (fputcsv($exclusionHandle, $this->exclusionCsvHeader()) === false) {
            fclose($handle);
            fclose($exclusionHandle);
            throw new RuntimeException('DAY_EXCLUSION_HEADER_WRITE_FAILED');
        }

        $labelAuditHandle = @fopen($dayLabelAuditPartPath, 'wb');
        if ($labelAuditHandle === false) {
            fclose($handle);
            fclose($exclusionHandle);
            throw new RuntimeException('DAY_LABEL_AUDIT_FILE_CREATE_FAILED');
        }
        if (fputcsv($labelAuditHandle, $this->labelAuditCsvHeader()) === false) {
            fclose($handle);
            fclose($exclusionHandle);
            fclose($labelAuditHandle);
            throw new RuntimeException('DAY_LABEL_AUDIT_HEADER_WRITE_FAILED');
        }

        $featureCodes = $manifest['selected_feature_codes'];
        $featureTypes = $manifest['selected_feature_types'];
        $featureRequirements = is_array($manifest['selected_feature_requirements'] ?? null)
            ? $manifest['selected_feature_requirements']
            : [];
        $requiredFeatureCodes = is_array($manifest['required_feature_codes'] ?? null)
            ? $manifest['required_feature_codes']
            : [];
        $completenessFeatureCodes = is_array($manifest['completeness_feature_codes'] ?? null)
            ? $manifest['completeness_feature_codes']
            : [];

        $summary = [
            'processed_rows' => count($notificationIds),
            'total_notifications' => count($notificationIds),
            'rows_built' => 0,
            'rows_excluded' => 0,
            'completeness_total' => 0.0,
            'label_distribution' => [
                'LOW' => 0,
                'MEDIUM' => 0,
                'HIGH' => 0,
            ],
            'warnings' => [],
            'missing_counts' => array_fill_keys($featureCodes, 0),
            'exclusion_breakdown' => $this->defaultExclusionBreakdown(),
            'label_debug_summary' => $this->defaultLabelDebugSummary(),
            'label_source_diagnostics' => $this->defaultLabelSourceDiagnostics(),
            'label_coverage_summary' => $this->defaultLabelCoverageSummary(),
            'shadow_match_count' => 0,
            'shadow_mismatch_count' => 0,
            'shadow_error_count' => 0,
            'shadow_parity_rows' => [],
        ];

        $shadowDefinition = null;
        $shadowDefinitionHash = null;
        $shadowDefinitionError = null;
        if (!empty($manifest['shadow_parity_enabled'])) {
            try {
                $shadowDefinition = $this->resolveShadowDefinition($manifest);
                $shadowDefinitionHash = (string)($manifest['shadow_definition_hash'] ?? '');
            } catch (Throwable $exception) {
                $shadowDefinitionError = $exception->getMessage();
            }
        }

        $minimumCompleteness = (float)$manifest['minimum_completeness'];
        $missingPolicy = (string)$manifest['missing_policy'];
        $seenNotificationIds = [];

        foreach ($notificationIds as $notificationId) {
            $featureRow = $this->featureBuilder->build((int)$notificationId, $featureCodes);
            $labelRow = $this->labelBuilder->build(
                (int)$notificationId,
                isset($manifest['label_rules']) && is_array($manifest['label_rules']) ? $manifest['label_rules'] : null,
                isset($manifest['missing_weight_policy']) ? (string)$manifest['missing_weight_policy'] : null,
                isset($manifest['ambiguous_weight_policy']) ? (string)$manifest['ambiguous_weight_policy'] : null
            );

            $labelValueRaw = $labelRow['label_value'] ?? null;
            $labelValue = is_string($labelValueRaw) ? strtoupper(trim($labelValueRaw)) : '';
            $rawSourceValue = $labelRow['raw_label_source_value'] ?? null;
            $normalizedSourceValue = $labelRow['normalized_source_value'] ?? null;

            if (!empty($manifest['shadow_parity_enabled'])) {
                $shadowResult = null;
                $shadowParityStatus = 'SHADOW_ERROR';
                $shadowError = $shadowDefinitionError;
                if ($shadowDefinition !== null) {
                    try {
                    $shadowInput = [
                        'weight_row_count' => (int)($labelRow['label_source_found'] ?? 0),
                        'excess_percent' => $normalizedSourceValue ?? $rawSourceValue,
                    ];
                    $shadowResult = $this->labelDefinitionEvaluator()->evaluate($shadowDefinition, $shadowInput);
                    $shadowParityStatus = $this->compareShadowResult($labelRow, $shadowResult);
                    } catch (Throwable $exception) {
                        $shadowError = $exception->getMessage();
                    }
                }
                $summary['shadow_match_count'] = (int)($summary['shadow_match_count'] ?? 0) + ($shadowParityStatus === 'MATCH' ? 1 : 0);
                $summary['shadow_mismatch_count'] = (int)($summary['shadow_mismatch_count'] ?? 0) + ($shadowParityStatus === 'MISMATCH' ? 1 : 0);
                $summary['shadow_error_count'] = (int)($summary['shadow_error_count'] ?? 0) + ($shadowParityStatus === 'SHADOW_ERROR' ? 1 : 0);
                $summary['shadow_parity_rows'][] = [
                    'dataset_run_id' => (string)$manifest['dataset_run_id'],
                    'notification_id' => (int)$notificationId,
                    'current_label' => $labelValue !== '' ? $labelValue : null,
                    'shadow_label' => $shadowResult['label_value'] ?? null,
                    'current_matched_rule' => $labelRow['matched_rule'] ?? null,
                    'shadow_matched_rule' => $shadowResult['matched_rule'] ?? null,
                    'current_exclusion_reason' => $labelRow['exclusion_reason'] ?? null,
                    'shadow_exclusion_reason' => $shadowResult['exclusion_reason'] ?? null,
                    'parity_status' => $shadowParityStatus,
                    'resolved_definition_code' => $shadowDefinition['label_definition_code'] ?? null,
                    'resolved_definition_version' => $shadowDefinition['label_definition_version'] ?? null,
                    'canonical_definition_hash' => $shadowDefinitionHash,
                    'excess_percent' => $labelRow['normalized_source_value'] ?? null,
                    'weight_row_count' => (int)($labelRow['label_source_found'] ?? 0),
                    'mismatch_reason' => $shadowError,
                ];
            }

            $features = $featureRow['features'] ?? [];
            $preparedFeatures = [];
            foreach ($featureCodes as $featureCode) {
                $rawValue = $features[$featureCode] ?? null;
                $type = (string)($featureTypes[$featureCode] ?? 'count');
                $preparedFeatures[$featureCode] = $this->applyMissingPolicy($rawValue, $type, $missingPolicy);
            }

            [$completeness, $missingForCompleteness] = $this->calculateCompleteness(
                $preparedFeatures,
                $completenessFeatureCodes,
                $featureRequirements
            );

            $summary['completeness_total'] += $completeness;

            foreach ($featureCodes as $featureCode) {
                if (($features[$featureCode] ?? null) === null) {
                    $summary['missing_counts'][$featureCode] = (int)$summary['missing_counts'][$featureCode] + 1;
                }
            }

            $labelSourceFound = (bool)($labelRow['label_source_found'] ?? false);
            $summary['label_debug_summary']['source_rows_found'] += $labelSourceFound ? 1 : 0;
            $summary['label_debug_summary']['rows_with_label_source'] += $labelSourceFound ? 1 : 0;
            $summary['label_debug_summary']['rows_without_label_source'] += $labelSourceFound ? 0 : 1;

            $matchedRule = (string)($labelRow['matched_rule'] ?? '');
            $labelSourceField = (string)($labelRow['label_source_field'] ?? 'event_outcome_score');
            $sourceBucket = strtoupper(trim((string)($labelRow['source_bucket'] ?? 'NO_VALID_SOURCE')));
            if ($sourceBucket === '') {
                $sourceBucket = 'NO_VALID_SOURCE';
            }

            $summary['label_source_diagnostics']['label_source_field'] = $labelSourceField;
            $summary['label_source_diagnostics']['source_breakdown'][$sourceBucket] = (int)($summary['label_source_diagnostics']['source_breakdown'][$sourceBucket] ?? 0) + 1;

            $rawNumeric = is_numeric($rawSourceValue) ? (float)$rawSourceValue : null;
            if ($rawNumeric === null) {
                $summary['label_source_diagnostics']['numeric']['null_count']++;
            } else {
                $summary['label_source_diagnostics']['numeric']['values'][] = $rawNumeric;
                if ($rawNumeric === 0.0) {
                    $summary['label_source_diagnostics']['numeric']['zero_count']++;
                } elseif ($rawNumeric < 0.0) {
                    $summary['label_source_diagnostics']['numeric']['lt_zero_count']++;
                } else {
                    $summary['label_source_diagnostics']['numeric']['gt_zero_count']++;
                }
            }

            $categoricalSourceValue = $rawNumeric === null
                ? strtoupper(trim((string)($labelRow['label_source_value'] ?? 'NULL')))
                : null;
            if ($categoricalSourceValue !== null) {
                if ($categoricalSourceValue === '') {
                    $categoricalSourceValue = 'NULL';
                }
                $summary['label_source_diagnostics']['categorical_breakdown'][$categoricalSourceValue] = (int)($summary['label_source_diagnostics']['categorical_breakdown'][$categoricalSourceValue] ?? 0) + 1;
            }

            if (count($summary['label_source_diagnostics']['sample_rows']) < 20) {
                $summary['label_source_diagnostics']['sample_rows'][] = [
                    'notification_id' => (int)$notificationId,
                    'vessel_master_id' => $featureRow['vessel_master_id'] ?? null,
                    'label_source_field' => $labelSourceField,
                    'raw_label_source_value' => $rawSourceValue,
                    'normalized_source_value' => $normalizedSourceValue,
                    'matched_rule' => $matchedRule !== '' ? $matchedRule : null,
                    'generated_label' => $labelValue !== '' ? $labelValue : null,
                ];
            }

            if (in_array($labelValue, ['LOW', 'MEDIUM', 'HIGH'], true)) {
                $summary['label_debug_summary']['generated_' . strtolower($labelValue)]++;
            }

            $missingRequiredFeatures = $this->missingRequiredFeatures($requiredFeatureCodes, $preparedFeatures);
            $invalidFeatureCodes = $this->invalidFeatureCodes($preparedFeatures, $featureTypes);
            $isDuplicate = isset($seenNotificationIds[(string)$notificationId]);

            $exclusionReason = null;
            if ($notificationId <= 0 || $this->isBlank($featureRow['assessment_datetime'] ?? null)) {
                $exclusionReason = 'REQUIRED_FIELD_MISSING';
            } elseif (!empty($featureRow['metadata']['warnings'] ?? []) && in_array('NOTIFICATION_NOT_FOUND', $featureRow['metadata']['warnings'], true)) {
                $exclusionReason = 'FEATURE_EXTRACTION_FAILED';
            } elseif ($isDuplicate) {
                $exclusionReason = 'DUPLICATE_ROW';
            } elseif ($this->isBlank($labelValue)) {
                $candidateReason = strtoupper(trim((string)($labelRow['exclusion_reason'] ?? 'LABEL_SOURCE_MISSING')));
                $allowedLabelReasons = [
                    'LABEL_SOURCE_MISSING',
                    'LABEL_RULE_UNMATCHED',
                    'LABEL_MISSING',
                    'LABEL_MISSING_WEIGHT_EXCLUDED',
                    'LABEL_AMBIGUOUS_WEIGHT_EXCLUDED',
                ];
                $exclusionReason = in_array($candidateReason, $allowedLabelReasons, true)
                    ? $candidateReason
                    : 'LABEL_SOURCE_MISSING';
            } elseif (!in_array($labelValue, ['LOW', 'MEDIUM', 'HIGH'], true)) {
                $exclusionReason = 'INVALID_LABEL_VALUE';
                $summary['label_debug_summary']['invalid_labels']++;
            } elseif (!empty($missingRequiredFeatures)) {
                $exclusionReason = 'REQUIRED_FIELD_MISSING';
            } elseif (!empty($invalidFeatureCodes)) {
                $exclusionReason = 'INVALID_FEATURE_VALUE';
            } elseif ($completeness < $minimumCompleteness) {
                $exclusionReason = 'COMPLETENESS_BELOW_THRESHOLD';
            }

            $seenNotificationIds[(string)$notificationId] = true;

            if (in_array($exclusionReason, [
                'LABEL_SOURCE_MISSING',
                'LABEL_RULE_UNMATCHED',
                'LABEL_MISSING',
                'LABEL_MISSING_WEIGHT_EXCLUDED',
                'LABEL_AMBIGUOUS_WEIGHT_EXCLUDED',
            ], true)) {
                $summary['label_coverage_summary']['unlabeled_rows']++;
            }

            if ($exclusionReason !== null) {
                $summary['rows_excluded']++;
                $summary['exclusion_breakdown'][$exclusionReason] = (int)($summary['exclusion_breakdown'][$exclusionReason] ?? 0) + 1;
                if ($exclusionReason === 'LABEL_MISSING_WEIGHT_EXCLUDED') {
                    $summary['label_coverage_summary']['label_missing_weight_excluded']++;
                } elseif ($exclusionReason === 'LABEL_AMBIGUOUS_WEIGHT_EXCLUDED') {
                    $summary['label_coverage_summary']['label_ambiguous_weight_excluded']++;
                }

                $errorMessage = array_values(array_unique(array_filter(array_merge(
                    (array)($featureRow['metadata']['warnings'] ?? []),
                    (array)($labelRow['rule_reasons'] ?? []),
                    !empty($missingForCompleteness) ? ['MISSING_FOR_COMPLETENESS:' . implode('|', $missingForCompleteness)] : [],
                    !empty($invalidFeatureCodes) ? ['INVALID_FEATURE_CODES:' . implode('|', $invalidFeatureCodes)] : []
                ))));

                $exclusionRow = [
                    $this->sanitizeCsvValue((int)$notificationId),
                    $this->sanitizeCsvValue($featureRow['vessel_master_id'] ?? null),
                    $this->sanitizeCsvValue((string)($featureRow['assessment_datetime'] ?? '')),
                    $this->sanitizeCsvValue($exclusionReason),
                    $this->sanitizeCsvValue($completeness),
                    $this->sanitizeCsvValue(implode('|', $missingRequiredFeatures)),
                    $this->sanitizeCsvValue((string)($labelRow['label_source_value'] ?? '')),
                    $this->sanitizeCsvValue($labelValue),
                    $this->sanitizeCsvValue(implode(' | ', $errorMessage)),
                ];

                if (fputcsv($exclusionHandle, $exclusionRow) === false) {
                    fclose($handle);
                    fclose($exclusionHandle);
                    fclose($labelAuditHandle);
                    throw new RuntimeException('DAY_EXCLUSION_ROW_WRITE_FAILED');
                }

                continue;
            }

            $row = [
                $this->sanitizeCsvValue((int)$notificationId),
                $this->sanitizeCsvValue($featureRow['vessel_master_id'] ?? null),
                $this->sanitizeCsvValue((string)($featureRow['assessment_datetime'] ?? '')),
            ];

            foreach ($featureCodes as $featureCode) {
                $row[] = $this->sanitizeCsvValue($preparedFeatures[$featureCode] ?? null);
            }

            $row[] = $this->sanitizeCsvValue($labelValue);
            $row[] = $this->sanitizeCsvValue($completeness);

            if (fputcsv($handle, $row) === false) {
                fclose($handle);
                fclose($exclusionHandle);
                fclose($labelAuditHandle);
                throw new RuntimeException('DAY_ROW_WRITE_FAILED');
            }

            $auditRow = $this->buildLabelAuditRow(
                (int)$notificationId,
                $featureRow,
                $labelRow,
                $labelValue,
                (string)($manifest['label_definition_hash'] ?? '')
            );
            if (fputcsv($labelAuditHandle, $auditRow) === false) {
                fclose($handle);
                fclose($exclusionHandle);
                fclose($labelAuditHandle);
                throw new RuntimeException('DAY_LABEL_AUDIT_ROW_WRITE_FAILED');
            }

            $summary['rows_built']++;
            $summary['label_distribution'][$labelValue] = (int)($summary['label_distribution'][$labelValue] ?? 0) + 1;
            $summary['label_coverage_summary']['labeled_rows']++;
            $summary['label_coverage_summary']['class_counts'][$labelValue] = (int)($summary['label_coverage_summary']['class_counts'][$labelValue] ?? 0) + 1;
            $summary['label_coverage_summary']['labelled_' . strtolower($labelValue)]++;

            $rowWarnings = array_merge(
                $featureRow['metadata']['warnings'] ?? [],
                $labelRow['rule_reasons'] ?? []
            );
            if (!empty($rowWarnings)) {
                $summary['warnings'] = array_values(array_unique(array_merge($summary['warnings'], $rowWarnings)));
            }
        }

        if (!empty($manifest['shadow_parity_enabled'])) {
            $shadowRows = is_array($summary['shadow_parity_rows'] ?? null) ? $summary['shadow_parity_rows'] : [];
            try {
                $this->writeShadowParityDayArtifact((string)$manifest['dataset_run_id'], (string)$manifest['current_processing_date'], $shadowRows);
            } catch (Throwable $exception) {
                $summary['shadow_error_count']++;
            }
            $summary['shadow_parity_status'] = ($summary['shadow_error_count'] ?? 0) > 0
                ? 'SHADOW_ERROR'
                : ((($summary['shadow_mismatch_count'] ?? 0) > 0) ? 'MISMATCH' : 'MATCH');
            unset($summary['shadow_parity_rows']);
        }

        $summary['label_source_diagnostics'] = $this->finalizeLabelSourceDiagnostics(
            $summary['label_source_diagnostics'],
            (int)$summary['processed_rows']
        );
        $summary['label_coverage_summary'] = $this->finalizeLabelCoverageSummary(
            $summary['label_coverage_summary'],
            (int)$summary['processed_rows']
        );
        $summary['label_coverage_summary']['source_breakdown'] = $summary['label_source_diagnostics']['source_breakdown'] ?? [
            'CONTROL_WEIGHT' => 0,
            'INSPECTION_OUTCOME' => 0,
            'LEGAL_EVENT' => 0,
            'NO_VALID_SOURCE' => 0,
        ];

        fclose($handle);
        fclose($exclusionHandle);
        fclose($labelAuditHandle);

        return $summary;
    }

    private function rebuildAggregate(array $manifest, string $runId): array
    {
        $featureCodes = $manifest['selected_feature_codes'];
        $days = $manifest['days'] ?? [];

        $aggregate = [
            'processed_days' => 0,
            'processed_rows' => 0,
            'total_notifications' => 0,
            'rows_built' => 0,
            'rows_excluded' => 0,
            'completeness_total' => 0.0,
            'label_distribution' => [
                'LOW' => 0,
                'MEDIUM' => 0,
                'HIGH' => 0,
            ],
            'warnings' => [],
            'missing_counts' => array_fill_keys($featureCodes, 0),
            'exclusion_breakdown' => $this->defaultExclusionBreakdown(),
            'label_debug_summary' => $this->defaultLabelDebugSummary(),
            'label_source_diagnostics' => $this->defaultLabelSourceDiagnostics(),
            'label_coverage_summary' => $this->defaultLabelCoverageSummary(),
            'shadow_match_count' => 0,
            'shadow_mismatch_count' => 0,
            'shadow_error_count' => 0,
            'next_date' => null,
        ];

        foreach ($days as $day) {
            $summaryPath = $this->daySummaryPath($runId, $day);
            $readyPath = $this->dayReadyFilePath($runId, $day);

            if (!is_file($summaryPath) || !is_file($readyPath)) {
                if ($aggregate['next_date'] === null) {
                    $aggregate['next_date'] = $day;
                }
                continue;
            }

            $daySummary = $this->readJson($summaryPath);
            $aggregate['processed_days']++;
            $aggregate['processed_rows'] += (int)($daySummary['processed_rows'] ?? $daySummary['total_notifications'] ?? 0);
            $aggregate['total_notifications'] += (int)($daySummary['total_notifications'] ?? 0);
            $aggregate['rows_built'] += (int)($daySummary['rows_built'] ?? 0);
            $aggregate['rows_excluded'] += (int)($daySummary['rows_excluded'] ?? 0);
            $aggregate['completeness_total'] += (float)($daySummary['completeness_total'] ?? 0.0);
            $aggregate['shadow_match_count'] += (int)($daySummary['shadow_match_count'] ?? 0);
            $aggregate['shadow_mismatch_count'] += (int)($daySummary['shadow_mismatch_count'] ?? 0);
            $aggregate['shadow_error_count'] += (int)($daySummary['shadow_error_count'] ?? 0);

            foreach (['LOW', 'MEDIUM', 'HIGH'] as $labelKey) {
                $aggregate['label_distribution'][$labelKey] += (int)($daySummary['label_distribution'][$labelKey] ?? 0);
            }

            $aggregate['warnings'] = array_values(array_unique(array_merge(
                $aggregate['warnings'],
                is_array($daySummary['warnings'] ?? null) ? $daySummary['warnings'] : []
            )));

            $dayMissing = is_array($daySummary['missing_counts'] ?? null) ? $daySummary['missing_counts'] : [];
            foreach ($featureCodes as $featureCode) {
                $aggregate['missing_counts'][$featureCode] += (int)($dayMissing[$featureCode] ?? 0);
            }

            $dayExclusionBreakdown = is_array($daySummary['exclusion_breakdown'] ?? null)
                ? $daySummary['exclusion_breakdown']
                : [];
            foreach (array_keys($aggregate['exclusion_breakdown']) as $reason) {
                $aggregate['exclusion_breakdown'][$reason] += (int)($dayExclusionBreakdown[$reason] ?? 0);
            }

            $dayLabelDebug = is_array($daySummary['label_debug_summary'] ?? null)
                ? $daySummary['label_debug_summary']
                : [];
            foreach (array_keys($aggregate['label_debug_summary']) as $labelDebugKey) {
                $aggregate['label_debug_summary'][$labelDebugKey] += (int)($dayLabelDebug[$labelDebugKey] ?? 0);
            }

            $daySourceDiagnostics = is_array($daySummary['label_source_diagnostics'] ?? null)
                ? $daySummary['label_source_diagnostics']
                : [];
            $aggregate['label_source_diagnostics']['label_source_field'] = (string)($daySourceDiagnostics['label_source_field'] ?? $aggregate['label_source_diagnostics']['label_source_field']);

            $dayNumeric = is_array($daySourceDiagnostics['numeric'] ?? null) ? $daySourceDiagnostics['numeric'] : [];
            $aggregate['label_source_diagnostics']['numeric']['null_count'] += (int)($dayNumeric['null_count'] ?? 0);
            $aggregate['label_source_diagnostics']['numeric']['zero_count'] += (int)($dayNumeric['zero_count'] ?? 0);
            $aggregate['label_source_diagnostics']['numeric']['lt_zero_count'] += (int)($dayNumeric['lt_zero_count'] ?? 0);
            $aggregate['label_source_diagnostics']['numeric']['gt_zero_count'] += (int)($dayNumeric['gt_zero_count'] ?? 0);
            if (!empty($dayNumeric['values']) && is_array($dayNumeric['values'])) {
                foreach ($dayNumeric['values'] as $numericValue) {
                    if (is_numeric($numericValue)) {
                        $aggregate['label_source_diagnostics']['numeric']['values'][] = (float)$numericValue;
                    }
                }
            }

            $dayCategorical = is_array($daySourceDiagnostics['categorical_breakdown'] ?? null)
                ? $daySourceDiagnostics['categorical_breakdown']
                : [];
            foreach ($dayCategorical as $sourceValue => $sourceCount) {
                $key = (string)$sourceValue;
                $aggregate['label_source_diagnostics']['categorical_breakdown'][$key] = (int)($aggregate['label_source_diagnostics']['categorical_breakdown'][$key] ?? 0) + (int)$sourceCount;
            }

            $daySourceBreakdown = is_array($daySourceDiagnostics['source_breakdown'] ?? null)
                ? $daySourceDiagnostics['source_breakdown']
                : [];
            foreach ($daySourceBreakdown as $sourceKey => $sourceCount) {
                $key = strtoupper(trim((string)$sourceKey));
                if ($key === '') {
                    $key = 'NO_VALID_SOURCE';
                }
                $aggregate['label_source_diagnostics']['source_breakdown'][$key] = (int)($aggregate['label_source_diagnostics']['source_breakdown'][$key] ?? 0) + (int)$sourceCount;
            }

            $daySamples = is_array($daySourceDiagnostics['sample_rows'] ?? null)
                ? $daySourceDiagnostics['sample_rows']
                : [];
            foreach ($daySamples as $sampleRow) {
                if (count($aggregate['label_source_diagnostics']['sample_rows']) >= 20) {
                    break;
                }
                if (is_array($sampleRow)) {
                    $aggregate['label_source_diagnostics']['sample_rows'][] = $sampleRow;
                }
            }

            $dayCoverage = is_array($daySummary['label_coverage_summary'] ?? null)
                ? $daySummary['label_coverage_summary']
                : [];
            $aggregate['label_coverage_summary']['labeled_rows'] += (int)($dayCoverage['labeled_rows'] ?? 0);
            $aggregate['label_coverage_summary']['unlabeled_rows'] += (int)($dayCoverage['unlabeled_rows'] ?? 0);
            $dayCoverageClasses = is_array($dayCoverage['class_counts'] ?? null) ? $dayCoverage['class_counts'] : [];
            foreach (['LOW', 'MEDIUM', 'HIGH'] as $labelKey) {
                $aggregate['label_coverage_summary']['class_counts'][$labelKey] += (int)($dayCoverageClasses[$labelKey] ?? 0);
                $aggregate['label_coverage_summary']['labelled_' . strtolower($labelKey)] += (int)($dayCoverage['labelled_' . strtolower($labelKey)] ?? 0);
            }
            $aggregate['label_coverage_summary']['label_missing_weight_excluded'] += (int)($dayCoverage['label_missing_weight_excluded'] ?? 0);
            $aggregate['label_coverage_summary']['label_ambiguous_weight_excluded'] += (int)($dayCoverage['label_ambiguous_weight_excluded'] ?? 0);
        }

        return $aggregate;
    }

    private function applyAggregateToManifest(array $manifest, array $aggregate): array
    {
        $manifest['processed_days'] = $aggregate['processed_days'];
        $manifest['processed_rows'] = $aggregate['processed_rows'];
        $manifest['total_notifications'] = $aggregate['total_notifications'];
        $manifest['rows_built'] = $aggregate['rows_built'];
        $manifest['rows_excluded'] = $aggregate['rows_excluded'];
        $manifest['shadow_match_count'] = $aggregate['shadow_match_count'];
        $manifest['shadow_mismatch_count'] = $aggregate['shadow_mismatch_count'];
        $manifest['shadow_error_count'] = $aggregate['shadow_error_count'];
        $manifest['shadow_parity_status'] = empty($manifest['shadow_parity_enabled'])
            ? 'DISABLED'
            : ($aggregate['shadow_error_count'] > 0
                ? 'SHADOW_ERROR'
                : ($aggregate['shadow_mismatch_count'] > 0 ? 'MISMATCH' : 'MATCH'));
        $manifest['label_distribution'] = $aggregate['label_distribution'];
        $manifest['warnings'] = $aggregate['warnings'];
        $manifest['next_date'] = $aggregate['next_date'];
        $manifest['exclusion_breakdown'] = $aggregate['exclusion_breakdown'];
        $manifest['label_debug_summary'] = $aggregate['label_debug_summary'];
        $manifest['label_source_diagnostics'] = $this->finalizeLabelSourceDiagnostics(
            $aggregate['label_source_diagnostics'],
            (int)$manifest['processed_rows']
        );
        $manifest['label_coverage_summary'] = $this->finalizeLabelCoverageSummary(
            $aggregate['label_coverage_summary'],
            (int)$manifest['processed_rows']
        );
        $manifest['label_coverage_summary']['source_breakdown'] = $manifest['label_source_diagnostics']['source_breakdown'] ?? [
            'CONTROL_WEIGHT' => 0,
            'INSPECTION_OUTCOME' => 0,
            'LEGAL_EVENT' => 0,
            'NO_VALID_SOURCE' => 0,
        ];

        $distinctClassCount = $this->countDistinctLabelClasses($manifest['label_distribution']);
        $expectedClasses = ['LOW', 'MEDIUM', 'HIGH'];
        $trainedClasses = [];
        foreach ($expectedClasses as $labelKey) {
            $count = (int)($manifest['label_distribution'][$labelKey] ?? 0);
            if ($count > 0) {
                $trainedClasses[] = $labelKey;
            }
        }
        $missingClasses = array_values(array_diff($expectedClasses, $trainedClasses));

        $minimumRowsPerClass = (int)($manifest['minimum_rows_per_class'] ?? 20);
        $manifest['can_train_model'] = ((int)$manifest['rows_built'] > 0 && $distinctClassCount >= 2);
        $manifest['trained_classes'] = $trainedClasses;
        $manifest['missing_classes'] = $missingClasses;
        if (count($trainedClasses) >= 3) {
            $manifest['model_scope'] = 'full_three_class_classification';
        } elseif (count($trainedClasses) === 2) {
            $manifest['model_scope'] = 'binary_effective_classification_not_full_three_class';
        } elseif (count($trainedClasses) === 1) {
            $manifest['model_scope'] = 'single_class_only_not_trainable';
        } else {
            $manifest['model_scope'] = 'no_labeled_classes';
        }

        if ($manifest['can_train_model'] && !empty($missingClasses)) {
            foreach ($missingClasses as $missingClass) {
                $manifest['warnings'][] = 'MISSING_EXPECTED_CLASS:' . $missingClass;
            }
        }

        if ($minimumRowsPerClass > 0) {
            foreach (['LOW', 'MEDIUM', 'HIGH'] as $labelKey) {
                $count = (int)($manifest['label_distribution'][$labelKey] ?? 0);
                if ($count > 0 && $count < $minimumRowsPerClass) {
                    $manifest['warnings'][] = 'CLASS_COUNT_BELOW_MINIMUM:' . $labelKey . ':' . $count . '/' . $minimumRowsPerClass;
                }
            }
            $manifest['warnings'] = array_values(array_unique($manifest['warnings']));
        }

        $manifest['average_completeness'] = $aggregate['processed_rows'] > 0
            ? round($aggregate['completeness_total'] / max(1, $aggregate['processed_rows']), 2)
            : 0.0;

        $missingDataSummary = [];
        foreach ($manifest['selected_feature_codes'] as $featureCode) {
            $missingCount = (int)($aggregate['missing_counts'][$featureCode] ?? 0);
            $missingDataSummary[] = [
                'feature_code' => $featureCode,
                'missing_count' => $missingCount,
                'missing_percent' => $manifest['processed_rows'] > 0
                    ? round(($missingCount / max(1, (int)$manifest['processed_rows'])) * 100, 2)
                    : 0.0,
            ];
        }

        $manifest['missing_data_summary'] = $missingDataSummary;

        if ($manifest['processed_days'] >= $manifest['total_days']) {
            $manifest['next_date'] = null;
        }

        return $manifest;
    }

    private function mergeDailyFiles(string $runId, array $manifest, string $targetDatasetPartPath): void
    {
        $targetHandle = @fopen($targetDatasetPartPath, 'wb');
        if ($targetHandle === false) {
            throw new RuntimeException('DATASET_PART_CREATE_FAILED');
        }

        $firstFile = true;
        foreach ($manifest['days'] as $day) {
            $readyPath = $this->dayReadyFilePath($runId, $day);
            if (!is_file($readyPath)) {
                fclose($targetHandle);
                throw new RuntimeException('DAY_FILE_MISSING_FOR_FINALIZE');
            }

            $sourceHandle = @fopen($readyPath, 'rb');
            if ($sourceHandle === false) {
                fclose($targetHandle);
                throw new RuntimeException('DAY_FILE_OPEN_FAILED');
            }

            $lineIndex = 0;
            while (($line = fgets($sourceHandle)) !== false) {
                if (!$firstFile && $lineIndex === 0) {
                    $lineIndex++;
                    continue;
                }

                if (fwrite($targetHandle, $line) === false) {
                    fclose($sourceHandle);
                    fclose($targetHandle);
                    throw new RuntimeException('DATASET_PART_WRITE_FAILED');
                }
                $lineIndex++;
            }

            fclose($sourceHandle);
            $firstFile = false;
        }

        fclose($targetHandle);
    }

    private function mergeDailyExclusionFiles(string $runId, array $manifest, string $targetExclusionPartPath): void
    {
        $targetHandle = @fopen($targetExclusionPartPath, 'wb');
        if ($targetHandle === false) {
            throw new RuntimeException('EXCLUSION_PART_CREATE_FAILED');
        }

        $header = $this->exclusionCsvHeader();
        if (fputcsv($targetHandle, $header) === false) {
            fclose($targetHandle);
            throw new RuntimeException('EXCLUSION_PART_HEADER_WRITE_FAILED');
        }

        foreach ($manifest['days'] as $day) {
            $readyPath = $this->dayExclusionReadyFilePath($runId, $day);
            if (!is_file($readyPath)) {
                continue;
            }

            $sourceHandle = @fopen($readyPath, 'rb');
            if ($sourceHandle === false) {
                fclose($targetHandle);
                throw new RuntimeException('EXCLUSION_DAY_FILE_OPEN_FAILED');
            }

            $lineIndex = 0;
            while (($line = fgets($sourceHandle)) !== false) {
                if ($lineIndex === 0) {
                    $lineIndex++;
                    continue;
                }

                if (fwrite($targetHandle, $line) === false) {
                    fclose($sourceHandle);
                    fclose($targetHandle);
                    throw new RuntimeException('EXCLUSION_PART_WRITE_FAILED');
                }

                $lineIndex++;
            }

            fclose($sourceHandle);
        }

        fclose($targetHandle);
    }

    private function mergeDailyLabelAuditFiles(string $runId, array $manifest, string $targetAuditPartPath): void
    {
        $targetHandle = @fopen($targetAuditPartPath, 'wb');
        if ($targetHandle === false) {
            throw new RuntimeException('LABEL_AUDIT_PART_CREATE_FAILED');
        }
        if (fputcsv($targetHandle, $this->labelAuditCsvHeader()) === false) {
            fclose($targetHandle);
            throw new RuntimeException('LABEL_AUDIT_PART_HEADER_WRITE_FAILED');
        }

        foreach ($manifest['days'] as $day) {
            $sourceHandle = @fopen($this->dayLabelAuditReadyFilePath($runId, $day), 'rb');
            if ($sourceHandle === false) {
                fclose($targetHandle);
                throw new RuntimeException('LABEL_AUDIT_DAY_FILE_OPEN_FAILED');
            }
            $lineIndex = 0;
            while (($line = fgets($sourceHandle)) !== false) {
                if ($lineIndex++ === 0) {
                    continue;
                }
                if (fwrite($targetHandle, $line) === false) {
                    fclose($sourceHandle);
                    fclose($targetHandle);
                    throw new RuntimeException('LABEL_AUDIT_PART_WRITE_FAILED');
                }
            }
            fclose($sourceHandle);
        }

        fclose($targetHandle);
    }

    protected function mergeDailyShadowParityArtifacts(string $runId, array $manifest): void
    {
        $targetPath = $this->runDatasetDir($runId) . DIRECTORY_SEPARATOR . 'label_shadow_parity.csv';
        $targetHandle = @fopen($targetPath, 'wb');
        if ($targetHandle === false) {
            throw new RuntimeException('LABEL_SHADOW_PARITY_WRITE_FAILED');
        }
        if (fputcsv($targetHandle, $this->shadowParityCsvHeader()) === false) {
            fclose($targetHandle);
            throw new RuntimeException('LABEL_SHADOW_PARITY_HEADER_WRITE_FAILED');
        }
        foreach ($manifest['days'] as $day) {
            $sourcePath = $this->dayShadowParityReadyFilePath($runId, $day);
            if (!is_file($sourcePath)) {
                continue;
            }
            $sourceHandle = @fopen($sourcePath, 'rb');
            if ($sourceHandle === false) {
                fclose($targetHandle);
                throw new RuntimeException('LABEL_SHADOW_PARITY_DAY_FILE_OPEN_FAILED');
            }
            $lineIndex = 0;
            while (($line = fgets($sourceHandle)) !== false) {
                if ($lineIndex++ === 0) {
                    continue;
                }
                if (fwrite($targetHandle, $line) === false) {
                    fclose($sourceHandle);
                    fclose($targetHandle);
                    throw new RuntimeException('LABEL_SHADOW_PARITY_WRITE_FAILED');
                }
            }
            fclose($sourceHandle);
        }
        fclose($targetHandle);
    }

    private function finalizePackageFiles(string $runDir): void
    {
        $mapping = [
            'dataset.csv.part' => 'dataset.csv',
            'exclusion_report.csv.part' => 'exclusion_report.csv',
            'label_audit.csv.part' => 'label_audit.csv',
            'manifest.json.part' => 'manifest.json',
            'features.json.part' => 'features.json',
            'label.json.part' => 'label.json',
        ];

        foreach ($mapping as $partFile => $finalFile) {
            $partPath = $runDir . DIRECTORY_SEPARATOR . $partFile;
            $finalPath = $runDir . DIRECTORY_SEPARATOR . $finalFile;

            if (!is_file($partPath)) {
                throw new RuntimeException('FINALIZE_PART_FILE_MISSING');
            }

            if (is_file($finalPath) && !@unlink($finalPath)) {
                throw new RuntimeException('FINALIZE_OVERWRITE_FAILED');
            }

            if (!@rename($partPath, $finalPath)) {
                throw new RuntimeException('FINALIZE_RENAME_FAILED');
            }
        }
    }

    private function previewRows(array $manifest): array
    {
        $runId = (string)$manifest['dataset_run_id'];
        $datasetPath = $this->runDatasetDir($runId) . DIRECTORY_SEPARATOR . 'dataset.csv';
        if (!is_file($datasetPath)) {
            return [
                'columns' => $this->csvHeader($manifest),
                'rows' => [],
            ];
        }

        $handle = @fopen($datasetPath, 'rb');
        if ($handle === false) {
            return [
                'columns' => $this->csvHeader($manifest),
                'rows' => [],
            ];
        }

        $header = fgetcsv($handle) ?: $this->csvHeader($manifest);
        $rows = [];
        $limit = max(1, min(20, (int)($manifest['preview_limit'] ?? 20)));

        while (($csvRow = fgetcsv($handle)) !== false) {
            if (count($rows) >= $limit) {
                break;
            }

            $mapped = [];
            foreach ($header as $index => $column) {
                $mapped[$column] = $csvRow[$index] ?? '';
            }
            $rows[] = $mapped;
        }

        fclose($handle);

        return [
            'columns' => $header,
            'rows' => $rows,
        ];
    }

    private function normalizeCriteria(array $criteria): array
    {
        $datasetSource = trim((string)($criteria['dataset_source'] ?? 'notification_records'));
        $allowedDatasetSources = ['notification_records', 'inspection_history', 'combined_dataset'];
        if (!in_array($datasetSource, $allowedDatasetSources, true)) {
            throw new InvalidArgumentException('DATASET_SOURCE_INVALID');
        }

        $dateFrom = $this->normalizeDate((string)($criteria['date_from'] ?? ''), 'date_from');
        $dateTo = $this->normalizeDate((string)($criteria['date_to'] ?? ''), 'date_to');

        if ($dateFrom > $dateTo) {
            throw new InvalidArgumentException('DATE_RANGE_INVALID');
        }

        $dateFromObj = new DateTimeImmutable($dateFrom);
        $dateToObj = new DateTimeImmutable($dateTo);
        $daysSpan = (int)$dateFromObj->diff($dateToObj)->days + 1;
        if ($daysSpan > self::MAX_DATE_RANGE_DAYS) {
            throw new InvalidArgumentException('DATE_RANGE_TOO_LARGE');
        }

        $countryIds = $this->normalizeIntArray($criteria['country_ids'] ?? []);
        $activityTypes = $this->normalizeActivityTypes($criteria['activity_types'] ?? []);
        $selectedGroups = $this->normalizeFeatureGroupKeys($criteria['selected_feature_groups'] ?? []);

        $featureCatalog = require CONFIG_PATH . '/ml_feature_groups.php';
        foreach ($selectedGroups as $groupKey) {
            if (!isset($featureCatalog[$groupKey])) {
                throw new InvalidArgumentException('FEATURE_GROUP_INVALID');
            }
        }

        // Explicit feature codes are authoritative. Group expansion is retained only for legacy callers
        // that do not supply the selected_feature_codes field at all.
        $featureCodes = array_key_exists('selected_feature_codes', $criteria)
            ? $this->validateExplicitFeatureCodes($criteria['selected_feature_codes'])
            : $this->featureBuilder->expandFeatureGroups($selectedGroups);
        $leakageCodes = $this->featureBuilder->labelLeakageFeatureCodes();
        $detectedLeakageCodes = array_values(array_intersect($featureCodes, $leakageCodes));
        if (!empty($detectedLeakageCodes)) {
            $featureCodes = array_values(array_diff($featureCodes, $detectedLeakageCodes));
        }
        if (empty($featureCodes)) {
            throw new InvalidArgumentException('ML_FEATURE_SELECTION_REQUIRED');
        }

        $featureDefinitions = $this->featureBuilder->describeFeatures($featureCodes);
        $featureTypes = [];
        $featureRequirements = [];
        $requiredFeatureCodes = [];
        $completenessFeatureCodes = [];
        foreach ($featureDefinitions as $definition) {
            $code = (string)$definition['code'];
            $type = (string)($definition['type'] ?? 'count');
            $isActive = (bool)($definition['is_active'] ?? true);
            $requiredForTraining = (bool)($definition['required_for_training'] ?? false);
            $participatesInCompleteness = (bool)($definition['participates_in_completeness'] ?? false);
            $nullable = (bool)($definition['nullable'] ?? !$requiredForTraining);

            $featureTypes[$code] = $type;
            $featureRequirements[$code] = [
                'is_active' => $isActive,
                'required_for_training' => $requiredForTraining,
                'participates_in_completeness' => $participatesInCompleteness,
                'nullable' => $nullable,
            ];

            if ($isActive && $requiredForTraining) {
                $requiredFeatureCodes[] = $code;
            }

            if ($isActive && ($participatesInCompleteness || $requiredForTraining)) {
                $completenessFeatureCodes[] = $code;
            }
        }

        if (empty($completenessFeatureCodes)) {
            foreach ($featureDefinitions as $definition) {
                $code = (string)$definition['code'];
                $type = (string)($definition['type'] ?? 'count');
                $isActive = (bool)($definition['is_active'] ?? true);
                if ($isActive && in_array($type, ['categorical', 'flag'], true)) {
                    $completenessFeatureCodes[] = $code;
                }
            }
        }

        $missingPolicy = strtoupper(trim((string)($criteria['missing_policy'] ?? 'KEEP_NULL')));
        $allowedMissingPolicies = ['KEEP_NULL', 'DROP_INCOMPLETE_ROW', 'ZERO_FOR_COUNT_FLAG'];
        if (!in_array($missingPolicy, $allowedMissingPolicies, true)) {
            $missingPolicy = 'KEEP_NULL';
        }

        $minimumCompleteness = (float)($criteria['minimum_completeness'] ?? 0);
        if ($minimumCompleteness < 0) {
            $minimumCompleteness = 0;
        }
        if ($minimumCompleteness > 100) {
            $minimumCompleteness = 100;
        }

        $days = $this->dateRangeDays($dateFrom, $dateTo);
        $labelConfig = $this->normalizeLabelConfiguration(
            $criteria,
            array_values(array_unique(array_merge($featureCodes, $detectedLeakageCodes)))
        );

        return [
            'dataset_source' => $datasetSource,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'country_ids' => $countryIds,
            'activity_types' => $activityTypes,
            'selected_feature_groups' => $selectedGroups,
            'selected_feature_codes' => $featureCodes,
            'selected_feature_types' => $featureTypes,
            'selected_feature_requirements' => $featureRequirements,
            'completeness_feature_codes' => array_values(array_unique($completenessFeatureCodes)),
            'required_feature_codes' => array_values(array_unique($requiredFeatureCodes)),
            'feature_definitions' => $featureDefinitions,
            'label_rules' => $labelConfig['label_rules'],
            'missing_weight_policy' => $labelConfig['missing_weight_policy'],
            'ambiguous_weight_policy' => $labelConfig['ambiguous_weight_policy'],
            'label_feature_overlap_warnings' => $labelConfig['overlap_warnings'],
            'minimum_completeness' => $minimumCompleteness,
            'missing_policy' => $missingPolicy,
            'days' => $days,
            'preview_limit' => (int)($criteria['preview_limit'] ?? 20),
            'leakage_feature_codes' => $detectedLeakageCodes,
            'shadow_parity_enabled' => (bool)($criteria['shadow_parity_enabled'] ?? false),
            'shadow_definition_ref' => trim((string)($criteria['shadow_definition_ref'] ?? 'LD-RISK-001:v1.0')),
            'label_definition_ref' => $this->normalizeGovernanceDefinitionReference($criteria),
        ];
    }

    private function normalizeGovernanceDefinitionReference(array $criteria): string
    {
        $reference = array_key_exists('label_definition_ref', $criteria)
            ? trim((string)$criteria['label_definition_ref'])
            : self::GOVERNANCE_LABEL_DEFINITION_REF;

        if ($reference === '') {
            throw new InvalidArgumentException('LABEL_DEFINITION_REFERENCE');
        }

        $this->governanceDefinitionResolver()->resolve($reference);
        $definitions = require CONFIG_PATH . '/ml_label_definitions.php';
        if (($definitions[$reference]['status'] ?? null) !== 'CURRENT_BEHAVIOR_BASELINE') {
            throw new InvalidArgumentException('LABEL_DEFINITION_NOT_APPROVED');
        }

        return $reference;
    }

    private function normalizeLabelConfiguration(array $criteria, array $featureCodes): array
    {
        $catalog = require CONFIG_PATH . '/ml_label_rules.php';
        $selectedCodes = $criteria['label_rule_codes'] ?? null;
        if ($selectedCodes === null) {
            $selectedCodes = [];
            foreach ($catalog as $code => $definition) {
                if (!empty($definition['default_enabled'])) {
                    $selectedCodes[] = $code;
                }
            }
        }
        if (!is_array($selectedCodes)) {
            throw new InvalidArgumentException('ML_LABEL_RULE_SELECTION_INVALID');
        }

        $selectedSet = [];
        foreach ($selectedCodes as $code) {
            if (!is_scalar($code)) {
                throw new InvalidArgumentException('ML_LABEL_RULE_SELECTION_INVALID');
            }
            $normalizedCode = strtoupper(trim((string)$code));
            if ($normalizedCode === '' || !isset($catalog[$normalizedCode])) {
                throw new InvalidArgumentException('ML_LABEL_RULE_UNKNOWN');
            }
            if (empty($catalog[$normalizedCode]['selectable'])) {
                throw new InvalidArgumentException('ML_LABEL_RULE_NOT_SELECTABLE');
            }
            $selectedSet[$normalizedCode] = true;
        }
        $selectedSet['BASE'] = true;

        $labelRules = [];
        $overlapWarnings = [];
        $featureSet = array_flip($featureCodes);
        foreach ($catalog as $code => $definition) {
            if (empty($definition['selectable'])) {
                continue;
            }
            $enabled = isset($selectedSet[$code]);
            $labelRules[(string)$definition['key']] = $enabled;
            if (!$enabled) {
                continue;
            }
            $overlaps = [];
            foreach (($definition['overlap_features'] ?? []) as $featureCode) {
                if (isset($featureSet[$featureCode])) {
                    $overlaps[] = $featureCode;
                }
            }
            if (!empty($overlaps)) {
                $overlapWarnings[] = 'LABEL_FEATURE_OVERLAP:' . $code . ':' . implode('|', $overlaps);
            }
        }

        $missingWeightPolicy = strtoupper(trim((string)($criteria['missing_weight_policy'] ?? 'EXCLUDE_FROM_LABELLED_DATASET')));
        if (!in_array($missingWeightPolicy, ['EXCLUDE_FROM_LABELLED_DATASET', 'UNKNOWN', 'ASSIGN_LOW'], true)) {
            throw new InvalidArgumentException('ML_MISSING_WEIGHT_POLICY_INVALID');
        }
        $ambiguousWeightPolicy = strtoupper(trim((string)($criteria['ambiguous_weight_policy'] ?? 'EXCLUDE_FROM_LABELLED_DATASET')));
        if ($ambiguousWeightPolicy !== 'EXCLUDE_FROM_LABELLED_DATASET') {
            throw new InvalidArgumentException('ML_AMBIGUOUS_WEIGHT_POLICY_INVALID');
        }

        return [
            'label_rules' => $labelRules,
            'missing_weight_policy' => $missingWeightPolicy,
            'ambiguous_weight_policy' => $ambiguousWeightPolicy,
            'overlap_warnings' => array_values(array_unique($overlapWarnings)),
        ];
    }

    private function fetchCandidateNotificationIdsForDay(string $day, array $countryIds, array $activityTypes): array
    {
        $where = ['n.notification_date = :process_date'];
        $params = [':process_date' => $day];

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
            ORDER BY n.notification_time ASC, n.id ASC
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

    private function writeCsvRow(string $filePath, array $row, bool $truncate = false): void
    {
        $mode = $truncate ? 'wb' : 'ab';
        $handle = @fopen($filePath, $mode);
        if ($handle === false) {
            throw new RuntimeException('CSV_WRITE_FAILED');
        }

        if (fputcsv($handle, $row) === false) {
            fclose($handle);
            throw new RuntimeException('CSV_WRITE_FAILED');
        }

        fclose($handle);
    }

    private function writeJson(string $path, array $payload): void
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new RuntimeException('JSON_ENCODE_FAILED');
        }

        if (@file_put_contents($path, $json . PHP_EOL, LOCK_EX) === false) {
            throw new RuntimeException('JSON_WRITE_FAILED');
        }
    }

    private function readJson(string $path): array
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('JSON_READ_FAILED');
        }

        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('JSON_INVALID');
        }

        return $decoded;
    }

    private function saveManifestPart(string $runId, array $manifest): void
    {
        $runDir = $this->runDatasetDir($runId);
        $this->writeJson($runDir . DIRECTORY_SEPARATOR . 'manifest.json.part', $manifest);
    }

    private function loadManifest(string $runId): array
    {
        $manifest = $this->loadManifestNoThrow($runId);
        if ($manifest === null) {
            throw new RuntimeException('RUN_NOT_FOUND');
        }

        return $manifest;
    }

    private function loadManifestNoThrow(string $runId): ?array
    {
        $runDir = $this->runDatasetDir($runId);
        $partPath = $runDir . DIRECTORY_SEPARATOR . 'manifest.json.part';
        $finalPath = $runDir . DIRECTORY_SEPARATOR . 'manifest.json';

        if (is_file($partPath)) {
            try {
                return $this->readJson($partPath);
            } catch (Throwable $exception) {
                return null;
            }
        }

        if (is_file($finalPath)) {
            try {
                return $this->readJson($finalPath);
            } catch (Throwable $exception) {
                return null;
            }
        }

        return null;
    }

    private function csvHeader(array $manifest): array
    {
        return array_merge(
            ['notification_id', 'vessel_master_id', 'assessment_datetime'],
            $manifest['selected_feature_codes'],
            ['RISK_LEVEL', 'completeness_percent']
        );
    }

    private function exclusionCsvHeader(): array
    {
        return [
            'notification_id',
            'vessel_master_id',
            'assessment_datetime',
            'exclusion_reason',
            'completeness_percent',
            'missing_required_features',
            'label_source_value',
            'generated_label',
            'error_message',
        ];
    }

    private function labelAuditCsvHeader(): array
    {
        return ['notification_id', 'vessel_master_id', 'vessel_name_snapshot', 'assessment_datetime', 'final_label', 'winning_rule', 'winning_severity', 'triggered_rules', 'rule_severities', 'rule_evidence', 'label_definition_hash'];
    }

    private function buildLabelAuditRow(int $notificationId, array $featureRow, array $labelRow, string $labelValue, string $labelDefinitionHash): array
    {
        $ruleDetails = $this->auditRuleDetails($labelRow);
        return [
            $notificationId,
            $featureRow['vessel_master_id'] ?? null,
            $this->fetchVesselNameSnapshot($notificationId),
            (string)($featureRow['assessment_datetime'] ?? ''),
            $labelValue,
            (string)($labelRow['matched_rule'] ?? ''),
            $labelValue,
            $this->deterministicJson(array_column($ruleDetails, 'rule')),
            $this->deterministicJson(array_column($ruleDetails, 'severity')),
            $this->deterministicJson($ruleDetails),
            $labelDefinitionHash,
        ];
    }

    private function auditRuleDetails(array $labelRow): array
    {
        $reasonMap = [
            'base_low_initialized' => ['BASE', 'LOW'], 'dqf_high_detected' => ['DQF_HIGH', 'HIGH'], 'dqf_warn_detected' => ['DQF_WARN', 'MEDIUM'],
            'vessel_master_missing' => ['RB-001', 'MEDIUM'], 'multiple_validated_carriers' => ['RB-002', 'MEDIUM'],
            'multiple_declared_species' => ['RB-003', 'MEDIUM'], 'species_missing_for_non_ice_notification' => ['RB-005', 'MEDIUM'],
            'confirmed_weight_difference_gt_5_to_10_percent' => ['RB-006_MEDIUM', 'MEDIUM'], 'confirmed_weight_difference_gt_10_percent' => ['RB-006_HIGH', 'HIGH'],
            'multiple_declared_ports' => ['RB-007', 'MEDIUM'], 'landing_port_missing' => ['RB-008', 'MEDIUM'],
        ];
        $sourceValues = ['raw_label_source_value' => $labelRow['raw_label_source_value'] ?? null, 'normalized_source_value' => $labelRow['normalized_source_value'] ?? null, 'source_bucket' => $labelRow['source_bucket'] ?? null, 'label_source_value' => $labelRow['label_source_value'] ?? null];
        $details = [];
        foreach ((array)($labelRow['rule_reasons'] ?? []) as $reason) {
            if (isset($reasonMap[$reason])) {
                [$rule, $severity] = $reasonMap[$reason];
                $evidence = ['source_values' => $sourceValues];
                if ($rule === 'RB-006_HIGH' || $rule === 'RB-006_MEDIUM') {
                    $percent = $labelRow['normalized_source_value'] ?? null;
                    $evidence = array_merge((array)($labelRow['weight_evidence'] ?? []), [
                        'formula' => '(estimated_weight_kg - cc_weight_kg) / estimated_weight_kg * 100',
                        'threshold' => $rule === 'RB-006_HIGH' ? '> 10%' : '> 5% AND <= 10%',
                        'comparison' => $rule === 'RB-006_HIGH' ? (string)$percent . ' > 10' : (string)$percent . ' > 5 AND ' . (string)$percent . ' <= 10',
                        'result' => true,
                    ]);
                }
                $details[] = ['rule' => $rule, 'severity' => $severity, 'reason' => $reason, 'evidence' => $evidence];
            }
        }
        return $details;
    }

    private function fetchVesselNameSnapshot(int $notificationId): string
    {
        $stmt = $this->database->prepare('SELECT COALESCE(NULLIF(TRIM(n.vessel_name), ""), NULLIF(TRIM(vm.vessel_name), ""), NULLIF(TRIM(vm.registry_id), ""), NULLIF(TRIM(vm.license_no), ""), "") FROM notifications n LEFT JOIN vessel_master vm ON vm.id = n.vessel_master_id WHERE n.id = :notification_id LIMIT 1');
        $stmt->bindValue(':notification_id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();
        return (string)($stmt->fetchColumn() ?: '');
    }

    private function deterministicJson(array $value): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            throw new RuntimeException('LABEL_AUDIT_JSON_ENCODE_FAILED');
        }
        return $json;
    }

    private function labelDefinitionHash(array $normalized): string
    {
        return hash('sha256', $this->deterministicJson(['label_version' => self::LABEL_VERSION, 'label_rules' => $normalized['label_rules'], 'missing_weight_policy' => $normalized['missing_weight_policy'], 'ambiguous_weight_policy' => $normalized['ambiguous_weight_policy'], 'thresholds' => ['low_max_percent' => 5, 'medium_max_percent' => 10, 'high_gt_percent' => 10]]));
    }

    private function defaultExclusionBreakdown(): array
    {
        return [
            'LABEL_MISSING' => 0,
            'LABEL_SOURCE_MISSING' => 0,
            'LABEL_RULE_UNMATCHED' => 0,
            'LABEL_MISSING_WEIGHT_EXCLUDED' => 0,
            'LABEL_AMBIGUOUS_WEIGHT_EXCLUDED' => 0,
            'COMPLETENESS_BELOW_THRESHOLD' => 0,
            'REQUIRED_FIELD_MISSING' => 0,
            'INVALID_FEATURE_VALUE' => 0,
            'INVALID_LABEL_VALUE' => 0,
            'DATE_OUT_OF_RANGE' => 0,
            'ACTIVITY_TYPE_FILTERED' => 0,
            'COUNTRY_FILTERED' => 0,
            'DUPLICATE_ROW' => 0,
            'FEATURE_EXTRACTION_FAILED' => 0,
        ];
    }

    private function defaultLabelDebugSummary(): array
    {
        return [
            'source_rows_found' => 0,
            'rows_with_label_source' => 0,
            'rows_without_label_source' => 0,
            'generated_low' => 0,
            'generated_medium' => 0,
            'generated_high' => 0,
            'invalid_labels' => 0,
        ];
    }

    private function defaultLabelSourceDiagnostics(): array
    {
        return [
            'label_source_field' => 'event_outcome_score',
            'label_source_table' => 'notification_preliminary_weight.excess_percent|vessel_compliance_records|transhipment_controls',
            'label_source_service' => 'RuleBasedRiskLabelBuilder::build',
            'thresholds' => [
                'low_max_percent' => 5,
                'medium_max_percent' => 10,
                'high_gt_percent' => 10,
            ],
            'class_definitions' => [
                'LOW' => 'confirmed completed compliant outcome and absolute weight difference <= 5% with no confirmed violation',
                'MEDIUM' => 'confirmed difference > 5% and <= 10% or warning/admin outcome',
                'HIGH' => 'confirmed difference > 10% or severe confirmed outcome',
                'UNLABELED' => 'insufficient confirmed outcome evidence',
            ],
            'fallback_label' => null,
            'null_handling' => 'generated_label=NULL, exclusion_reason=LABEL_SOURCE_MISSING|LABEL_RULE_UNMATCHED',
            'numeric' => [
                'null_count' => 0,
                'zero_count' => 0,
                'lt_zero_count' => 0,
                'gt_zero_count' => 0,
                'minimum' => null,
                'maximum' => null,
                'average' => null,
                'median' => null,
                'p25' => null,
                'p75' => null,
                'p90' => null,
                'p95' => null,
                'values' => [],
            ],
            'categorical_breakdown' => [],
            'source_breakdown' => [
                'CONTROL_WEIGHT' => 0,
                'INSPECTION_OUTCOME' => 0,
                'LEGAL_EVENT' => 0,
                'NO_VALID_SOURCE' => 0,
            ],
            'sample_rows' => [],
        ];
    }

    private function defaultLabelCoverageSummary(): array
    {
        return [
            'total_candidate_rows' => 0,
            'activity_matched_candidates' => 0,
            'labeled_rows' => 0,
            'final_labelled_rows' => 0,
            'unlabeled_rows' => 0,
            'labelled_low' => 0,
            'labelled_medium' => 0,
            'labelled_high' => 0,
            'label_missing_weight_excluded' => 0,
            'label_ambiguous_weight_excluded' => 0,
            'label_coverage_percent' => 0.0,
            'class_counts' => [
                'LOW' => 0,
                'MEDIUM' => 0,
                'HIGH' => 0,
            ],
            'class_percentages' => [
                'LOW' => 0.0,
                'MEDIUM' => 0.0,
                'HIGH' => 0.0,
            ],
            'source_breakdown' => [
                'CONTROL_WEIGHT' => 0,
                'INSPECTION_OUTCOME' => 0,
                'LEGAL_EVENT' => 0,
                'NO_VALID_SOURCE' => 0,
            ],
        ];
    }

    private function finalizeLabelSourceDiagnostics(array $diagnostics, int $processedRows): array
    {
        $numeric = is_array($diagnostics['numeric'] ?? null) ? $diagnostics['numeric'] : [];
        $values = [];
        foreach (($numeric['values'] ?? []) as $value) {
            if (is_numeric($value)) {
                $values[] = (float)$value;
            }
        }

        sort($values);
        $count = count($values);
        $sum = $count > 0 ? array_sum($values) : 0.0;

        $numeric['minimum'] = $count > 0 ? $values[0] : null;
        $numeric['maximum'] = $count > 0 ? $values[$count - 1] : null;
        $numeric['average'] = $count > 0 ? round($sum / $count, 6) : null;
        $numeric['median'] = $this->percentile($values, 0.5);
        $numeric['p25'] = $this->percentile($values, 0.25);
        $numeric['p75'] = $this->percentile($values, 0.75);
        $numeric['p90'] = $this->percentile($values, 0.90);
        $numeric['p95'] = $this->percentile($values, 0.95);

        if (!isset($numeric['null_count'])) {
            $numeric['null_count'] = 0;
        }
        if (!isset($numeric['zero_count'])) {
            $numeric['zero_count'] = 0;
        }
        if (!isset($numeric['lt_zero_count'])) {
            $numeric['lt_zero_count'] = 0;
        }
        if (!isset($numeric['gt_zero_count'])) {
            $numeric['gt_zero_count'] = 0;
        }

        if ($processedRows > 0) {
            foreach ($diagnostics['categorical_breakdown'] as $sourceValue => $countValue) {
                $diagnostics['categorical_breakdown'][$sourceValue] = [
                    'count' => (int)$countValue,
                    'percentage' => round(((int)$countValue / $processedRows) * 100, 2),
                ];
            }
        } else {
            foreach ($diagnostics['categorical_breakdown'] as $sourceValue => $countValue) {
                $diagnostics['categorical_breakdown'][$sourceValue] = [
                    'count' => (int)$countValue,
                    'percentage' => 0.0,
                ];
            }
        }

        $numeric['values'] = $values;
        $diagnostics['numeric'] = $numeric;

        return $diagnostics;
    }

    private function finalizeLabelCoverageSummary(array $coverage, int $processedRows): array
    {
        $coverage['total_candidate_rows'] = $processedRows;
        $coverage['activity_matched_candidates'] = $processedRows;

        $labeledRows = (int)($coverage['labeled_rows'] ?? 0);
        $unlabeledRows = (int)($coverage['unlabeled_rows'] ?? 0);
        if ($unlabeledRows < ($processedRows - $labeledRows)) {
            $unlabeledRows = max(0, $processedRows - $labeledRows);
        }

        $coverage['labeled_rows'] = $labeledRows;
        $coverage['final_labelled_rows'] = $labeledRows;
        $coverage['unlabeled_rows'] = $unlabeledRows;
        $coverage['label_coverage_percent'] = $processedRows > 0
            ? round(($labeledRows / $processedRows) * 100, 2)
            : 0.0;

        foreach (['LOW', 'MEDIUM', 'HIGH'] as $labelKey) {
            $count = (int)($coverage['class_counts'][$labelKey] ?? 0);
            $coverage['class_counts'][$labelKey] = $count;
            $coverage['labelled_' . strtolower($labelKey)] = (int)($coverage['labelled_' . strtolower($labelKey)] ?? $count);
            $coverage['class_percentages'][$labelKey] = $processedRows > 0
                ? round(($count / $processedRows) * 100, 2)
                : 0.0;
        }

        if (!isset($coverage['source_breakdown']) || !is_array($coverage['source_breakdown'])) {
            $coverage['source_breakdown'] = [
                'CONTROL_WEIGHT' => 0,
                'INSPECTION_OUTCOME' => 0,
                'LEGAL_EVENT' => 0,
                'NO_VALID_SOURCE' => 0,
            ];
        }

        $coverage['label_missing_weight_excluded'] = (int)($coverage['label_missing_weight_excluded'] ?? 0);
        $coverage['label_ambiguous_weight_excluded'] = (int)($coverage['label_ambiguous_weight_excluded'] ?? 0);

        return $coverage;
    }

    private function percentile(array $sortedValues, float $p): ?float
    {
        $count = count($sortedValues);
        if ($count === 0) {
            return null;
        }

        if ($count === 1) {
            return (float)$sortedValues[0];
        }

        $index = ($count - 1) * $p;
        $lower = (int)floor($index);
        $upper = (int)ceil($index);

        if ($lower === $upper) {
            return (float)$sortedValues[$lower];
        }

        $weight = $index - $lower;
        $value = ((1.0 - $weight) * (float)$sortedValues[$lower]) + ($weight * (float)$sortedValues[$upper]);

        return round($value, 6);
    }

    private function countDistinctLabelClasses(array $distribution): int
    {
        $count = 0;
        foreach (['LOW', 'MEDIUM', 'HIGH'] as $labelKey) {
            if ((int)($distribution[$labelKey] ?? 0) > 0) {
                $count++;
            }
        }

        return $count;
    }

    private function singleClassLabel(array $distribution): ?string
    {
        $nonZero = [];
        foreach (['LOW', 'MEDIUM', 'HIGH'] as $labelKey) {
            if ((int)($distribution[$labelKey] ?? 0) > 0) {
                $nonZero[] = $labelKey;
            }
        }

        return count($nonZero) === 1 ? $nonZero[0] : null;
    }

    private function calculateCompleteness(array $preparedFeatures, array $completenessFeatureCodes, array $featureRequirements): array
    {
        if (empty($completenessFeatureCodes)) {
            return [100.0, []];
        }

        $total = 0;
        $available = 0;
        $missing = [];

        foreach ($completenessFeatureCodes as $featureCode) {
            $requirements = $featureRequirements[$featureCode] ?? [];
            $isActive = (bool)($requirements['is_active'] ?? true);
            if (!$isActive) {
                continue;
            }

            $total++;
            $value = $preparedFeatures[$featureCode] ?? null;
            if ($this->isBlank($value)) {
                $missing[] = $featureCode;
                continue;
            }

            $available++;
        }

        if ($total === 0) {
            return [100.0, []];
        }

        return [round(($available / $total) * 100, 2), $missing];
    }

    private function missingRequiredFeatures(array $requiredFeatureCodes, array $preparedFeatures): array
    {
        $missing = [];
        foreach ($requiredFeatureCodes as $featureCode) {
            $value = $preparedFeatures[$featureCode] ?? null;
            if ($this->isBlank($value)) {
                $missing[] = $featureCode;
            }
        }

        return $missing;
    }

    private function invalidFeatureCodes(array $preparedFeatures, array $featureTypes): array
    {
        $invalid = [];
        foreach ($preparedFeatures as $featureCode => $value) {
            if ($value === null || $value === '') {
                continue;
            }

            $type = (string)($featureTypes[$featureCode] ?? 'count');
            if (in_array($type, ['count', 'amount', 'percentage', 'days'], true) && is_numeric($value)) {
                $numericValue = (float)$value;
                if (is_nan($numericValue) || is_infinite($numericValue)) {
                    $invalid[] = (string)$featureCode;
                }
            }
        }

        return $invalid;
    }

    private function isBlank($value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value) && trim($value) === '') {
            return true;
        }

        return false;
    }

    private function applyMissingPolicy($value, string $type, string $missingPolicy)
    {
        if ($value !== null) {
            return $value;
        }

        if ($missingPolicy === 'ZERO_FOR_COUNT_FLAG' && in_array($type, ['count', 'flag'], true)) {
            return 0;
        }

        if ($missingPolicy === 'DROP_INCOMPLETE_ROW') {
            return null;
        }

        return null;
    }

    private function sanitizeCsvValue($value)
    {
        if ($value === null) {
            return '';
        }

        if (!is_string($value)) {
            return $value;
        }

        $trimmed = ltrim($value);
        if ($trimmed !== '' && preg_match('/^[=+\-@]/', $trimmed)) {
            return "'" . $value;
        }

        return $value;
    }

    private function normalizeDate(string $value, string $fieldName): string
    {
        $value = trim($value);
        $date = DateTime::createFromFormat('Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException(strtoupper($fieldName) . '_INVALID');
        }

        return $value;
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

    private function normalizeActivityTypes($values): array
    {
        $allowed = ['TRANSSHIPMENT', 'LANDING', 'ICE_SUPPLY'];
        if (!is_array($values)) {
            return [];
        }

        $normalized = [];
        foreach ($values as $value) {
            $text = strtoupper(trim((string)$value));
            if ($text !== '' && in_array($text, $allowed, true)) {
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

    private function dateRangeDays(string $dateFrom, string $dateTo): array
    {
        $days = [];
        $cursor = new DateTimeImmutable($dateFrom);
        $end = new DateTimeImmutable($dateTo);

        while ($cursor <= $end) {
            $days[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }

        return $days;
    }

    private function ensureStorageDirectories(): void
    {
        $paths = [
            $this->mlBasePath(),
            $this->mlDatasetsPath(),
            $this->mlModelsPath(),
            $this->mlLogsPath(),
            $this->mlTmpPath(),
        ];

        foreach ($paths as $path) {
            $this->createDirectory($path);
            if (!is_writable($path)) {
                throw new RuntimeException('ML_STORAGE_NOT_WRITABLE');
            }
        }
    }

    private function createDirectory(string $path): void
    {
        if (is_dir($path)) {
            return;
        }

        if (!@mkdir($path, 0775, true) && !is_dir($path)) {
            throw new RuntimeException('ML_STORAGE_CREATE_FAILED');
        }
    }

    private function mlBasePath(): string
    {
        return STORAGE_PATH . DIRECTORY_SEPARATOR . 'ml';
    }

    private function mlDatasetsPath(): string
    {
        return $this->mlBasePath() . DIRECTORY_SEPARATOR . 'datasets';
    }

    private function mlModelsPath(): string
    {
        return $this->mlBasePath() . DIRECTORY_SEPARATOR . 'models';
    }

    private function mlLogsPath(): string
    {
        return $this->mlBasePath() . DIRECTORY_SEPARATOR . 'logs';
    }

    private function mlTmpPath(): string
    {
        return $this->mlBasePath() . DIRECTORY_SEPARATOR . 'tmp';
    }

    private function runDatasetDir(string $runId): string
    {
        return $this->mlDatasetsPath() . DIRECTORY_SEPARATOR . $runId;
    }

    private function runTmpDir(string $runId): string
    {
        return $this->mlTmpPath() . DIRECTORY_SEPARATOR . $runId;
    }

    private function dayPartFilePath(string $runId, string $processDate): string
    {
        return $this->runTmpDir($runId) . DIRECTORY_SEPARATOR . $processDate . '.csv.part';
    }

    private function dayReadyFilePath(string $runId, string $processDate): string
    {
        return $this->runTmpDir($runId) . DIRECTORY_SEPARATOR . $processDate . '.csv.ready';
    }

    private function daySummaryPath(string $runId, string $processDate): string
    {
        return $this->runTmpDir($runId) . DIRECTORY_SEPARATOR . $processDate . '.summary.json';
    }

    private function dayExclusionPartFilePath(string $runId, string $processDate): string
    {
        return $this->runTmpDir($runId) . DIRECTORY_SEPARATOR . $processDate . '.exclusion.csv.part';
    }

    private function dayExclusionReadyFilePath(string $runId, string $processDate): string
    {
        return $this->runTmpDir($runId) . DIRECTORY_SEPARATOR . $processDate . '.exclusion.csv.ready';
    }

    private function dayLabelAuditPartFilePath(string $runId, string $processDate): string
    {
        return $this->runTmpDir($runId) . DIRECTORY_SEPARATOR . $processDate . '.label_audit.csv.part';
    }

    private function dayLabelAuditReadyFilePath(string $runId, string $processDate): string
    {
        return $this->runTmpDir($runId) . DIRECTORY_SEPARATOR . $processDate . '.label_audit.csv.ready';
    }

    private function dayShadowParityReadyFilePath(string $runId, string $processDate): string
    {
        return $this->runTmpDir($runId) . DIRECTORY_SEPARATOR . $processDate . '.label_shadow_parity.csv.ready';
    }

    private function generateRunId(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = strtoupper(bin2hex(random_bytes(2)));
            $candidate = 'DS-' . gmdate('Ymd-His') . '-' . $suffix;

            $path = $this->runDatasetDir($candidate);
            if (!is_dir($path)) {
                return $candidate;
            }
        }

        throw new RuntimeException('RUN_ID_GENERATION_FAILED');
    }

    private function assertValidRunId(string $runId): void
    {
        if (!preg_match(self::RUN_ID_PATTERN, $runId)) {
            throw new InvalidArgumentException('DATASET_RUN_ID_INVALID');
        }
    }

    private function appendLog(string $runId, string $event, array $context = []): void
    {
        $runDir = $this->runDatasetDir($runId);
        $line = '[' . gmdate('c') . '] ' . $event;
        if (!empty($context)) {
            $encoded = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($encoded !== false) {
                $line .= ' ' . $encoded;
            }
        }
        $line .= PHP_EOL;

        @file_put_contents($runDir . DIRECTORY_SEPARATOR . 'preparation.log', $line, FILE_APPEND | LOCK_EX);
    }

    private function buildStatusPayload(array $manifest, array $preview): array
    {
        $labelDistribution = is_array($manifest['label_distribution'] ?? null)
            ? $manifest['label_distribution']
            : ['LOW' => 0, 'MEDIUM' => 0, 'HIGH' => 0];

        $expectedClasses = ['LOW', 'MEDIUM', 'HIGH'];
        $trainedClasses = [];
        foreach ($expectedClasses as $labelKey) {
            $count = (int)($labelDistribution[$labelKey] ?? 0);
            if ($count > 0) {
                $trainedClasses[] = $labelKey;
            }
        }

        $missingClasses = array_values(array_diff($expectedClasses, $trainedClasses));
        $modelScope = 'no_labeled_classes';
        if (count($trainedClasses) >= 3) {
            $modelScope = 'full_three_class_classification';
        } elseif (count($trainedClasses) === 2) {
            $modelScope = 'binary_effective_classification_not_full_three_class';
        } elseif (count($trainedClasses) === 1) {
            $modelScope = 'single_class_only_not_trainable';
        }

        $canTrainModel = (bool)($manifest['can_train_model'] ?? false);
        $warnings = is_array($manifest['warnings'] ?? null) ? $manifest['warnings'] : [];
        if ($canTrainModel && !empty($missingClasses)) {
            foreach ($missingClasses as $missingClass) {
                $warnings[] = 'MISSING_EXPECTED_CLASS:' . $missingClass;
            }
            $warnings = array_values(array_unique($warnings));
        }

        $summary = [
            'dataset_run_id' => $manifest['dataset_run_id'],
            'status' => $manifest['status'],
            'date_from' => $manifest['date_from'],
            'date_to' => $manifest['date_to'],
            'country_ids' => $manifest['country_ids'],
            'activity_types' => $manifest['activity_types'],
            'selected_feature_groups' => $manifest['selected_feature_groups'],
            'selected_feature_codes' => $manifest['selected_feature_codes'],
            'label_rules' => $manifest['label_rules'] ?? null,
            'label_rule_configuration_status' => $manifest['label_rule_configuration_status'] ?? null,
            'label_rule_configuration_fallback' => $manifest['label_rule_configuration_fallback'] ?? null,
            'missing_weight_policy' => $manifest['missing_weight_policy'] ?? null,
            'ambiguous_weight_policy' => $manifest['ambiguous_weight_policy'] ?? null,
            'label_feature_overlap_warnings' => $manifest['label_feature_overlap_warnings'] ?? [],
            'minimum_completeness' => $manifest['minimum_completeness'],
            'missing_policy' => $manifest['missing_policy'],
            'total_days' => (int)$manifest['total_days'],
            'processed_days' => (int)$manifest['processed_days'],
            'progress_percent' => (int)($manifest['total_days'] > 0 ? floor(((int)$manifest['processed_days'] / (int)$manifest['total_days']) * 100) : 0),
            'current_processing_date' => $manifest['current_processing_date'],
            'next_date' => $manifest['next_date'],
            'processed_rows' => (int)($manifest['processed_rows'] ?? $manifest['total_notifications'] ?? 0),
            'total_notifications' => (int)$manifest['total_notifications'],
            'rows_built' => (int)$manifest['rows_built'],
            'rows_excluded' => (int)$manifest['rows_excluded'],
            'feature_count' => (int)$manifest['feature_count'],
            'selected_feature_count' => (int)$manifest['feature_count'],
            'average_completeness' => (float)$manifest['average_completeness'],
            'label_distribution' => $labelDistribution,
            'label_class_count' => $this->countDistinctLabelClasses($labelDistribution),
            'can_train_model' => $canTrainModel,
            'trained_classes' => $trainedClasses,
            'missing_classes' => $missingClasses,
            'model_scope' => $modelScope,
            'minimum_rows_per_class' => (int)($manifest['minimum_rows_per_class'] ?? 20),
            'warnings' => $warnings,
            'run_message' => $manifest['run_message'] ?? null,
            'failure_message' => $manifest['failure_message'],
            'created_at' => $manifest['created_at'],
            'started_at' => $manifest['started_at'],
            'completed_at' => $manifest['completed_at'],
            'failed_at' => $manifest['failed_at'],
            'files' => [
                'dataset' => $manifest['dataset_file'],
                'exclusion_report' => $manifest['exclusion_report_file'] ?? 'exclusion_report.csv',
                'manifest' => 'manifest.json',
                'features' => $manifest['feature_file'],
                'label' => $manifest['label_file'],
                'log' => 'preparation.log',
            ],
            'missing_data_summary' => $manifest['missing_data_summary'] ?? [],
            'exclusion_breakdown' => $manifest['exclusion_breakdown'] ?? $this->defaultExclusionBreakdown(),
            'label_debug_summary' => $manifest['label_debug_summary'] ?? $this->defaultLabelDebugSummary(),
            'label_source_diagnostics' => $manifest['label_source_diagnostics'] ?? $this->defaultLabelSourceDiagnostics(),
            'label_coverage_summary' => $manifest['label_coverage_summary'] ?? $this->defaultLabelCoverageSummary(),
            'label_definition_ref' => $manifest['label_definition_ref'] ?? null,
            'label_definition_code' => $manifest['label_definition_code'] ?? null,
            'label_definition_version' => $manifest['label_definition_version'] ?? null,
            'governance_definition_hash' => $manifest['governance_definition_hash'] ?? null,
            'governance_definition_hash_algorithm_version' => $manifest['governance_definition_hash_algorithm_version'] ?? null,
            'label_definition_snapshot' => $manifest['label_definition_snapshot'] ?? null,
            'shadow_parity_enabled' => (bool)($manifest['shadow_parity_enabled'] ?? false),
            'shadow_definition_ref' => $manifest['shadow_definition_ref'] ?? null,
            'shadow_definition_hash' => $manifest['shadow_definition_hash'] ?? null,
            'shadow_parity_status' => $manifest['shadow_parity_status'] ?? 'DISABLED',
            'shadow_match_count' => (int)($manifest['shadow_match_count'] ?? 0),
            'shadow_mismatch_count' => (int)($manifest['shadow_mismatch_count'] ?? 0),
            'shadow_error_count' => (int)($manifest['shadow_error_count'] ?? 0),
        ];

        return [
            'summary' => $summary,
            'preview' => [
                'columns' => $preview['columns'] ?? $this->csvHeader($manifest),
                'rows' => $preview['rows'] ?? [],
            ],
        ];
    }

    private function audit(string $action, string $runId, array $payload): void
    {
        if (!function_exists('audit_log')) {
            return;
        }

        $description = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($description === false) {
            $description = 'dataset_run_id=' . $runId;
        }

        audit_log($action, 'ml_dataset_runs', $runId, $description);
    }

    private function labelDefinitionResolver(): MLLabelDefinitionResolver
    {
        if ($this->labelDefinitionResolver === null) {
            $this->labelDefinitionResolver = new MLLabelDefinitionResolver();
        }
        return $this->labelDefinitionResolver;
    }

    private function governanceDefinitionResolver(): MLLabelDefinitionResolver
    {
        if ($this->governanceDefinitionResolver === null) {
            $this->governanceDefinitionResolver = new MLLabelDefinitionResolver();
        }
        return $this->governanceDefinitionResolver;
    }

    private function labelDefinitionEvaluator(): MLLabelDefinitionEvaluator
    {
        if ($this->labelDefinitionEvaluator === null) {
            $this->labelDefinitionEvaluator = new MLLabelDefinitionEvaluator();
        }
        return $this->labelDefinitionEvaluator;
    }

    private function resolveShadowDefinition(array $manifest): array
    {
        $reference = (string)($manifest['shadow_definition_ref'] ?? 'LD-RISK-001:v1.0');
        return $this->labelDefinitionResolver()->resolve($reference);
    }

    private function compareShadowResult(array $labelRow, array $shadowResult): string
    {
        $current = [
            'label_value' => $labelRow['label_value'] ?? null,
            'matched_rule' => $labelRow['matched_rule'] ?? null,
            'exclusion_reason' => $labelRow['exclusion_reason'] ?? null,
            'rule_reasons' => array_values((array)($labelRow['rule_reasons'] ?? [])),
        ];
        $shadow = [
            'label_value' => $shadowResult['label_value'] ?? null,
            'matched_rule' => $shadowResult['matched_rule'] ?? null,
            'exclusion_reason' => $shadowResult['exclusion_reason'] ?? null,
            'rule_reasons' => array_values((array)($shadowResult['rule_reasons'] ?? [])),
        ];
        return $current === $shadow ? 'MATCH' : 'MISMATCH';
    }

    protected function writeShadowParityDayArtifact(string $runId, string $processDate, array $rows): void
    {
        $path = $this->dayShadowParityReadyFilePath($runId, $processDate);
        $temporaryPath = $path . '.part';
        $handle = @fopen($temporaryPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('LABEL_SHADOW_PARITY_WRITE_FAILED');
        }
        if (fputcsv($handle, $this->shadowParityCsvHeader()) === false) {
            fclose($handle);
            @unlink($temporaryPath);
            throw new RuntimeException('LABEL_SHADOW_PARITY_HEADER_WRITE_FAILED');
        }
        foreach ($rows as $row) {
            if (fputcsv($handle, [
                $row['dataset_run_id'], $row['notification_id'], $row['current_label'], $row['shadow_label'],
                $row['current_matched_rule'], $row['shadow_matched_rule'], $row['current_exclusion_reason'], $row['shadow_exclusion_reason'],
                $row['parity_status'], $row['resolved_definition_code'], $row['resolved_definition_version'], $row['canonical_definition_hash'],
                $row['excess_percent'], $row['weight_row_count'], $row['mismatch_reason'],
            ]) === false) {
                fclose($handle);
                @unlink($temporaryPath);
                throw new RuntimeException('LABEL_SHADOW_PARITY_WRITE_FAILED');
            }
        }
        fclose($handle);
        if (is_file($path) && !@unlink($path)) {
            @unlink($temporaryPath);
            throw new RuntimeException('LABEL_SHADOW_PARITY_OVERWRITE_FAILED');
        }
        if (!@rename($temporaryPath, $path)) {
            @unlink($temporaryPath);
            throw new RuntimeException('LABEL_SHADOW_PARITY_FINALIZE_FAILED');
        }
    }

    private function shadowParityCsvHeader(): array
    {
        return ['dataset_run_id', 'notification_id', 'current_label', 'shadow_label', 'current_matched_rule', 'shadow_matched_rule', 'current_exclusion_reason', 'shadow_exclusion_reason', 'parity_status', 'resolved_definition_code', 'resolved_definition_version', 'canonical_definition_hash', 'excess_percent', 'weight_row_count', 'mismatch_reason'];
    }
}
