<?php

declare(strict_types=1);

class DecisionTreeTrainingService
{
    private const RUN_ID_PATTERN = '/\AMR-\d{8}-\d{6}-[A-F0-9]{4,8}\z/';

    private const ALGO_DECISION_TREE = 'DECISION_TREE';
    private const ALGO_RANDOM_FOREST = 'RANDOM_FOREST';

    private const STATUS_PENDING = 'PENDING';
    private const STATUS_RUNNING = 'RUNNING';
    private const STATUS_READY = 'READY';
    private const STATUS_READY_WITH_WARNING = 'READY_WITH_WARNING';
    private const STATUS_FAILED = 'FAILED';
    private const STATUS_INVALID_DATASET = 'INVALID_DATASET';
    private const STATUS_INVALID_LABEL_DISTRIBUTION = 'INVALID_LABEL_DISTRIBUTION';

    private const STAGE_VALIDATING_DATASET = 'VALIDATING_DATASET';
    private const STAGE_LOADING_DATA = 'LOADING_DATA';
    private const STAGE_PREPROCESSING = 'PREPROCESSING';
    private const STAGE_SPLITTING = 'SPLITTING';
    private const STAGE_TRAINING = 'TRAINING';
    private const STAGE_EVALUATING = 'EVALUATING';
    private const STAGE_EXPORTING_ARTIFACTS = 'EXPORTING_ARTIFACTS';
    private const STAGE_FINALIZING = 'FINALIZING';
    private const STAGE_COMPLETE = 'COMPLETE';

    private PDO $database;
    private MLDatasetPackageService $datasetService;

    public function __construct(PDO $database, ?MLDatasetPackageService $datasetService = null)
    {
        $this->database = $database;
        $this->datasetService = $datasetService ?? new MLDatasetPackageService($database);
        $this->ensureStorageDirectories();
        $this->ensureModelRunTable();
    }

    public function listDatasetRuns(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));

        $datasetsDir = $this->mlDatasetsPath();
        if (!is_dir($datasetsDir)) {
            return [];
        }

        $folders = @scandir($datasetsDir);
        if (!is_array($folders)) {
            return [];
        }

        $rows = [];
        foreach ($folders as $folder) {
            if ($folder === '.' || $folder === '..') {
                continue;
            }
            if (!preg_match('/\ADS-\d{8}-\d{6}-[A-F0-9]{4,8}\z/', $folder)) {
                continue;
            }

            $manifest = $this->readDatasetManifestNoThrow($folder);
            if ($manifest === null) {
                continue;
            }

            $rows[] = [
                'dataset_run_id' => $folder,
                'status' => (string)($manifest['status'] ?? 'UNKNOWN'),
                'rows_built' => (int)($manifest['rows_built'] ?? 0),
                'processed_rows' => (int)($manifest['processed_rows'] ?? 0),
                'feature_count' => (int)($manifest['feature_count'] ?? 0),
                'label_distribution' => (array)($manifest['label_distribution'] ?? []),
                'trained_classes' => (array)($manifest['trained_classes'] ?? []),
                'missing_classes' => (array)($manifest['missing_classes'] ?? []),
                'model_scope' => (string)($manifest['model_scope'] ?? 'no_labeled_classes'),
                'can_train_model' => (bool)($manifest['can_train_model'] ?? false),
                'warnings' => (array)($manifest['warnings'] ?? []),
                'date_from' => (string)($manifest['date_from'] ?? ''),
                'date_to' => (string)($manifest['date_to'] ?? ''),
                'created_at' => (string)($manifest['created_at'] ?? ''),
                'completed_at' => (string)($manifest['completed_at'] ?? ''),
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            return strcmp((string)$b['created_at'], (string)$a['created_at']);
        });

        return array_slice($rows, 0, $limit);
    }

    public function createAndStart(array $request, int $createdBy): array
    {
        $datasetRunId = trim((string)($request['dataset_run_id'] ?? ''));
        if ($datasetRunId === '') {
            throw new InvalidArgumentException('DATASET_RUN_ID_REQUIRED');
        }

        $algorithmCode = $this->normalizeAlgorithmCode($request['algorithm'] ?? null);
        $algorithmSpec = $this->algorithmSpec($algorithmCode);

        $params = $this->normalizeParameters($request, $algorithmCode);
        $datasetPayload = $this->datasetService->getRunStatus($datasetRunId);
        $datasetSummary = (array)($datasetPayload['summary'] ?? []);

        $this->validateDatasetForTraining($datasetSummary, $datasetRunId);
        $classContract = $this->deriveClassContract($datasetSummary);

        $modelRunId = $this->generateModelRunId();
        $this->assertValidModelRunId($modelRunId);

        if ($this->hasRunningModelForDataset($datasetRunId)) {
            throw new RuntimeException('RUN_ALREADY_IN_PROGRESS_FOR_DATASET');
        }

        $runDir = $this->modelRunDir($modelRunId);
        $this->createDirectory($runDir);

        $datasetPath = $this->datasetCsvPath($datasetRunId);
        if (!is_file($datasetPath)) {
            throw new RuntimeException('DATASET_FILE_NOT_FOUND');
        }

        $datasetChecksum = hash_file('sha256', $datasetPath);
        if ($datasetChecksum === false) {
            throw new RuntimeException('DATASET_CHECKSUM_FAILED');
        }

        $manifestPath = $this->datasetManifestPath($datasetRunId);
        if (!is_file($manifestPath)) {
            throw new RuntimeException('DATASET_MANIFEST_FILE_NOT_FOUND');
        }

        $featuresPath = $this->datasetFeaturesPath($datasetRunId);
        if (!is_file($featuresPath)) {
            throw new RuntimeException('DATASET_FEATURE_FILE_NOT_FOUND');
        }

        $labelPath = $this->datasetLabelPath($datasetRunId);
        if (!is_file($labelPath)) {
            throw new RuntimeException('DATASET_LABEL_FILE_NOT_FOUND');
        }

        $rawSelectedFeatures = is_array($datasetSummary['selected_feature_codes'] ?? null)
            ? $datasetSummary['selected_feature_codes']
            : [];

        $trainingContract = [
            'expected_classes' => ['LOW', 'MEDIUM', 'HIGH'],
            'trained_classes' => $classContract['trained_classes'],
            'missing_classes' => $classContract['missing_classes'],
            'model_scope' => $classContract['model_scope'],
            'can_train_model' => $classContract['can_train_model'],
            'minimum_rows_per_class' => (int)($datasetSummary['minimum_rows_per_class'] ?? 20),
            'warnings' => is_array($datasetSummary['warnings'] ?? null) ? $datasetSummary['warnings'] : [],
        ];

        $now = gmdate('c');
        $runManifest = [
            'model_run_id' => $modelRunId,
            'dataset_run_id' => $datasetRunId,
            'algorithm' => $algorithmSpec['classifier_name'],
            'algorithm_code' => $algorithmCode,
            'algorithm_version' => 'scikit-learn',
            'status' => self::STATUS_PENDING,
            'stage' => self::STAGE_VALIDATING_DATASET,
            'stage_percent' => 0,
            'parameters' => $params,
            'raw_selected_features' => $rawSelectedFeatures,
            'training_contract' => $trainingContract,
            'dataset_file' => $datasetPath,
            'dataset_manifest_file' => $manifestPath,
            'dataset_features_file' => $featuresPath,
            'dataset_label_file' => $labelPath,
            'dataset_checksum' => $datasetChecksum,
            'warnings' => [],
            'error_message' => null,
            'created_by' => $createdBy,
            'created_at' => $now,
            'completed_at' => null,
            'artifacts' => [],
            'metrics' => [],
        ];

        $this->writeJson($this->runManifestPath($modelRunId), $runManifest);
        $this->writeJson($this->runProgressPath($modelRunId), [
            'model_run_id' => $modelRunId,
            'status' => self::STATUS_PENDING,
            'stage' => self::STAGE_VALIDATING_DATASET,
            'stage_percent' => 0,
            'message' => 'Model run created',
            'updated_at' => $now,
        ]);

        $this->insertRunRecord([
            'id' => $this->newNumericId(),
            'model_run_id' => $modelRunId,
            'dataset_run_id' => $datasetRunId,
            'algorithm' => $algorithmSpec['classifier_name'],
            'status' => self::STATUS_PENDING,
            'parameters_json' => $params,
            'metrics_json' => [],
            'trained_classes_json' => $trainingContract['trained_classes'],
            'missing_classes_json' => $trainingContract['missing_classes'],
            'model_scope' => $trainingContract['model_scope'],
            'artifact_path' => $runDir,
            'error_message' => null,
            'created_by' => $createdBy,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'completed_at' => null,
        ]);

        $this->audit('MODEL_TRAIN_STARTED', $modelRunId, [
            'model_run_id' => $modelRunId,
            'dataset_run_id' => $datasetRunId,
            'algorithm' => $algorithmSpec['classifier_name'],
            'algorithm_code' => $algorithmCode,
            'parameters' => $params,
            'training_contract' => $trainingContract,
            'created_by' => $createdBy,
        ]);

        $this->launchBackgroundWorker($modelRunId, $algorithmCode);

        return $this->getModelRunStatus($modelRunId);
    }

    public function getModelRunStatus(string $modelRunId): array
    {
        $this->assertValidModelRunId($modelRunId);

        $this->syncRunState($modelRunId);

        $record = $this->getRunRecord($modelRunId);
        if ($record === null) {
            throw new RuntimeException('MODEL_RUN_NOT_FOUND');
        }

        $manifest = $this->readRunManifestNoThrow($modelRunId) ?? [];
        $progress = $this->readRunProgressNoThrow($modelRunId) ?? [];

        $summary = [
            'model_run_id' => $modelRunId,
            'dataset_run_id' => (string)($record['dataset_run_id'] ?? ($manifest['dataset_run_id'] ?? '')),
            'algorithm' => (string)($record['algorithm'] ?? 'DecisionTreeClassifier'),
            'status' => (string)($record['status'] ?? ($manifest['status'] ?? self::STATUS_PENDING)),
            'stage' => (string)($progress['stage'] ?? ($manifest['stage'] ?? self::STAGE_VALIDATING_DATASET)),
            'stage_percent' => (int)($progress['stage_percent'] ?? ($manifest['stage_percent'] ?? 0)),
            'message' => (string)($progress['message'] ?? ''),
            'parameters' => json_decode((string)($record['parameters_json'] ?? '{}'), true) ?: (array)($manifest['parameters'] ?? []),
            'metrics' => json_decode((string)($record['metrics_json'] ?? '{}'), true) ?: (array)($manifest['metrics'] ?? []),
            'trained_classes' => json_decode((string)($record['trained_classes_json'] ?? '[]'), true) ?: (array)($manifest['trained_classes'] ?? []),
            'missing_classes' => json_decode((string)($record['missing_classes_json'] ?? '[]'), true) ?: (array)($manifest['missing_classes'] ?? []),
            'model_scope' => (string)($record['model_scope'] ?? ($manifest['model_scope'] ?? 'no_labeled_classes')),
            'artifact_path' => (string)($record['artifact_path'] ?? ''),
            'artifacts' => (array)($manifest['artifacts'] ?? []),
            'warnings' => (array)($manifest['warnings'] ?? []),
            'error_message' => (string)($record['error_message'] ?? ($manifest['error_message'] ?? '')),
            'created_by' => (int)($record['created_by'] ?? 0),
            'created_at' => (string)($record['created_at'] ?? ''),
            'completed_at' => (string)($record['completed_at'] ?? ''),
            'updated_at' => (string)($progress['updated_at'] ?? ''),
        ];

        return [
            'summary' => $summary,
        ];
    }

    public function getLatestModelRunStatus(?string $datasetRunId = null, ?int $createdBy = null): ?array
    {
        $conditions = [];
        $params = [];

        if ($datasetRunId !== null && $datasetRunId !== '') {
            $conditions[] = 'dataset_run_id = :dataset_run_id';
            $params[':dataset_run_id'] = $datasetRunId;
        }

        if ($createdBy !== null && $createdBy > 0) {
            $conditions[] = 'created_by = :created_by';
            $params[':created_by'] = $createdBy;
        }

        $sql = 'SELECT model_run_id FROM ml_model_runs';
        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT 1';

        $stmt = $this->database->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!is_array($row) || empty($row['model_run_id'])) {
            return null;
        }

        return $this->getModelRunStatus((string)$row['model_run_id']);
    }

    public function runModelWorker(string $modelRunId): void
    {
        $this->assertValidModelRunId($modelRunId);

        $record = $this->getRunRecord($modelRunId);
        if ($record === null) {
            throw new RuntimeException('MODEL_RUN_NOT_FOUND');
        }

        $manifest = $this->readRunManifest($modelRunId);
        $algorithmCode = $this->resolveAlgorithmCode((string)($manifest['algorithm_code'] ?? ''), (string)($record['algorithm'] ?? ''));
        $algorithmSpec = $this->algorithmSpec($algorithmCode);

        $status = (string)($record['status'] ?? self::STATUS_PENDING);
        if (!in_array($status, [self::STATUS_PENDING, self::STATUS_FAILED], true)) {
            return;
        }

        $datasetRunId = (string)($manifest['dataset_run_id'] ?? '');

        try {
            $this->updateProgress($modelRunId, self::STATUS_RUNNING, self::STAGE_VALIDATING_DATASET, 5, 'Validating dataset package and contract');
            $this->updateRunRecord($modelRunId, [
                'status' => self::STATUS_RUNNING,
                'error_message' => null,
            ]);

            $datasetPayload = $this->datasetService->getRunStatus($datasetRunId);
            $datasetSummary = (array)($datasetPayload['summary'] ?? []);
            $this->validateDatasetForTraining($datasetSummary, $datasetRunId);
            $classContract = $this->deriveClassContract($datasetSummary);

            $datasetPath = (string)($manifest['dataset_file'] ?? '');
            if (!is_file($datasetPath)) {
                throw new RuntimeException('DATASET_FILE_NOT_FOUND');
            }

            $datasetChecksumNow = hash_file('sha256', $datasetPath);
            if ($datasetChecksumNow === false) {
                throw new RuntimeException('DATASET_CHECKSUM_FAILED');
            }

            $expectedChecksum = (string)($manifest['dataset_checksum'] ?? '');
            if ($expectedChecksum !== '' && !hash_equals($expectedChecksum, $datasetChecksumNow)) {
                throw new RuntimeException('DATASET_MANIFEST_MISMATCH');
            }

            $this->updateProgress($modelRunId, self::STATUS_RUNNING, self::STAGE_LOADING_DATA, 15, 'Loading dataset and metadata');

            $result = $this->executePythonTrain($modelRunId, $manifest, $datasetSummary, $algorithmCode);

            $resultStatus = (string)($result['status'] ?? self::STATUS_FAILED);
            $warnings = is_array($result['warnings'] ?? null) ? $result['warnings'] : [];
            $metrics = is_array($result['metrics'] ?? null) ? $result['metrics'] : [];
            $trainedClasses = is_array($result['trained_classes'] ?? null) && !empty($result['trained_classes'])
                ? $result['trained_classes']
                : $classContract['trained_classes'];
            $missingClasses = is_array($result['missing_classes'] ?? null) && !empty($result['missing_classes'])
                ? $result['missing_classes']
                : $classContract['missing_classes'];
            $modelScope = (string)($result['model_scope'] ?? $classContract['model_scope']);
            $artifacts = is_array($result['artifacts'] ?? null) ? $result['artifacts'] : [];

            $manifest['status'] = $resultStatus;
            $manifest['stage'] = self::STAGE_COMPLETE;
            $manifest['stage_percent'] = 100;
            $manifest['warnings'] = $warnings;
            $manifest['metrics'] = $metrics;
            $manifest['trained_classes'] = $trainedClasses;
            $manifest['missing_classes'] = $missingClasses;
            $manifest['model_scope'] = $modelScope;
            $manifest['artifacts'] = $artifacts;
            $manifest['error_message'] = (string)($result['error_message'] ?? null);
            $manifest['completed_at'] = gmdate('c');

            $this->writeJson($this->runManifestPath($modelRunId), $manifest);

            $this->updateRunRecord($modelRunId, [
                'status' => $resultStatus,
                'metrics_json' => $metrics,
                'trained_classes_json' => $trainedClasses,
                'missing_classes_json' => $missingClasses,
                'model_scope' => $modelScope,
                'artifact_path' => $this->modelRunDir($modelRunId),
                'error_message' => $manifest['error_message'] !== '' ? $manifest['error_message'] : null,
                'completed_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $this->updateProgress(
                $modelRunId,
                $resultStatus,
                self::STAGE_COMPLETE,
                100,
                $resultStatus === self::STATUS_FAILED ? 'Training failed' : 'Training completed'
            );

            if ($resultStatus === self::STATUS_FAILED || $resultStatus === self::STATUS_INVALID_DATASET || $resultStatus === self::STATUS_INVALID_LABEL_DISTRIBUTION) {
                $this->audit('MODEL_TRAIN_FAILED', $modelRunId, [
                    'model_run_id' => $modelRunId,
                    'dataset_run_id' => $datasetRunId,
                    'algorithm' => $algorithmSpec['classifier_name'],
                    'algorithm_code' => $algorithmCode,
                    'status' => $resultStatus,
                    'error_message' => $manifest['error_message'],
                    'warnings' => $warnings,
                ]);
            } else {
                $this->audit('MODEL_TRAIN_COMPLETED', $modelRunId, [
                    'model_run_id' => $modelRunId,
                    'dataset_run_id' => $datasetRunId,
                    'algorithm' => $algorithmSpec['classifier_name'],
                    'algorithm_code' => $algorithmCode,
                    'status' => $resultStatus,
                    'metrics' => $metrics,
                    'trained_classes' => $trainedClasses,
                    'missing_classes' => $missingClasses,
                    'model_scope' => $modelScope,
                    'warnings' => $warnings,
                ]);
            }
        } catch (Throwable $exception) {
            $message = $exception->getMessage();
            $status = in_array($message, ['INVALID_LABEL_DISTRIBUTION', 'CLASS_COUNT_LT_2'], true)
                ? self::STATUS_INVALID_LABEL_DISTRIBUTION
                : (in_array($message, ['DATASET_FILE_NOT_FOUND', 'DATASET_MANIFEST_MISMATCH', 'DATASET_UNTRAINABLE', 'DATASET_NOT_READY', 'DATASET_ZERO_ROWS'], true)
                    ? self::STATUS_INVALID_DATASET
                    : self::STATUS_FAILED);

            $manifest['status'] = $status;
            $manifest['stage'] = self::STAGE_COMPLETE;
            $manifest['stage_percent'] = 100;
            $manifest['error_message'] = $message;
            $manifest['completed_at'] = gmdate('c');
            $this->writeJson($this->runManifestPath($modelRunId), $manifest);

            $this->updateRunRecord($modelRunId, [
                'status' => $status,
                'error_message' => $message,
                'completed_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->updateProgress($modelRunId, $status, self::STAGE_COMPLETE, 100, 'Training failed: ' . $message);

            $this->audit('MODEL_TRAIN_FAILED', $modelRunId, [
                'model_run_id' => $modelRunId,
                'dataset_run_id' => (string)($manifest['dataset_run_id'] ?? ''),
                'algorithm' => $algorithmSpec['classifier_name'],
                'algorithm_code' => $algorithmCode,
                'status' => $status,
                'error_message' => $message,
            ]);
        }
    }

    public function downloadArtifactPath(string $modelRunId, string $fileName): array
    {
        $this->assertValidModelRunId($modelRunId);

        $manifest = $this->readRunManifest($modelRunId);
        $algorithmCode = $this->resolveAlgorithmCode((string)($manifest['algorithm_code'] ?? ''), (string)($manifest['algorithm'] ?? ''));
        $allowed = $this->allowedArtifactsForAlgorithm($algorithmCode);

        if (!in_array($fileName, $allowed, true)) {
            throw new RuntimeException('INVALID_ARTIFACT_FILE');
        }

        $runDir = $this->modelRunDir($modelRunId);
        $path = $runDir . DIRECTORY_SEPARATOR . $fileName;

        if (!is_file($path)) {
            throw new RuntimeException('ARTIFACT_NOT_FOUND');
        }

        $realDir = realpath($runDir);
        $realPath = realpath($path);
        if ($realDir === false || $realPath === false) {
            throw new RuntimeException('ARTIFACT_PATH_INVALID');
        }

        if (strpos($realPath, $realDir) !== 0) {
            throw new RuntimeException('ARTIFACT_PATH_REJECTED');
        }

        $this->audit('MODEL_ARTIFACT_DOWNLOADED', $modelRunId, [
            'model_run_id' => $modelRunId,
            'file' => $fileName,
        ]);

        return [
            'file_name' => $fileName,
            'file_path' => $realPath,
        ];
    }

    public function explainPrediction(string $modelRunId, array $row): array
    {
        $this->assertValidModelRunId($modelRunId);

        $manifest = $this->readRunManifest($modelRunId);
        $algorithmCode = $this->resolveAlgorithmCode((string)($manifest['algorithm_code'] ?? ''), (string)($manifest['algorithm'] ?? ''));
        $status = (string)($manifest['status'] ?? self::STATUS_PENDING);
        if (!in_array($status, [self::STATUS_READY, self::STATUS_READY_WITH_WARNING], true)) {
            throw new RuntimeException('MODEL_NOT_READY_FOR_EXPLAIN');
        }

        $modelPath = $this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . 'model.joblib';
        $metadataPath = $this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . 'model_metadata.json';

        if (!is_file($modelPath) || !is_file($metadataPath)) {
            throw new RuntimeException('MODEL_ARTIFACT_MISSING');
        }

        $inputPath = $this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . 'explain_input_' . strtoupper(bin2hex(random_bytes(4))) . '.json';
        $outputPath = $this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . 'explain_output_' . strtoupper(bin2hex(random_bytes(4))) . '.json';

        $payload = [
            'model_run_id' => $modelRunId,
            'model_path' => $modelPath,
            'metadata_path' => $metadataPath,
            'row' => $row,
        ];

        $this->writeJson($inputPath, $payload);

        try {
            $this->executePythonExplain($inputPath, $outputPath, $algorithmCode);
            $result = $this->readJson($outputPath);
            if (!is_array($result)) {
                throw new RuntimeException('EXPLAIN_OUTPUT_INVALID');
            }

            return $result;
        } finally {
            if (is_file($inputPath)) {
                @unlink($inputPath);
            }
            if (is_file($outputPath)) {
                @unlink($outputPath);
            }
        }
    }

    public function listModelRuns(?string $datasetRunId = null, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));

        $sql = 'SELECT model_run_id FROM ml_model_runs WHERE status IN (:ready, :ready_warning)';
        $params = [
            ':ready' => self::STATUS_READY,
            ':ready_warning' => self::STATUS_READY_WITH_WARNING,
        ];

        if ($datasetRunId !== null && $datasetRunId !== '') {
            $sql .= ' AND dataset_run_id = :dataset_run_id';
            $params[':dataset_run_id'] = $datasetRunId;
        }

        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT ' . (int)$limit;

        $stmt = $this->database->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $results = [];
        foreach ($rows as $row) {
            $runId = (string)($row['model_run_id'] ?? '');
            if ($runId === '') {
                continue;
            }

            try {
                $statusPayload = $this->getModelRunStatus($runId);
                $summary = (array)($statusPayload['summary'] ?? []);
                $metrics = is_array($summary['metrics'] ?? null) ? $summary['metrics'] : [];
                $parameters = is_array($summary['parameters'] ?? null) ? $summary['parameters'] : [];
                $runDir = $this->modelRunDir($runId);
                $metadata = $this->readArtifactJson($runId, 'model_metadata.json');
                if (empty($metadata)) {
                    $metadata = $this->readArtifactJson($runId, 'metadata.json');
                }
                $modelPath = $runDir . DIRECTORY_SEPARATOR . 'model.joblib';
                $modelSizeBytes = is_file($modelPath) ? (int)filesize($modelPath) : null;
                $algorithmCode = $this->resolveAlgorithmCode((string)($summary['algorithm_code'] ?? ''), (string)($summary['algorithm'] ?? ''));
                $algorithmSpec = $this->algorithmSpec($algorithmCode);

                $results[] = [
                    'model_run_id' => $runId,
                    'dataset_run_id' => (string)($summary['dataset_run_id'] ?? ''),
                    'algorithm' => (string)($summary['algorithm'] ?? 'DecisionTreeClassifier'),
                    'algorithm_code' => $algorithmCode,
                    'algorithm_name' => $algorithmSpec['algorithm_name'],
                    'algorithm_family' => 'TREE_BASED_CLASSIFIER',
                    'supports_tree_visualization' => $algorithmSpec['supports_tree_visualization'],
                    'supports_decision_path' => $algorithmSpec['supports_decision_path'],
                    'supports_feature_importance' => true,
                    'supports_probability' => true,
                    'status' => (string)($summary['status'] ?? ''),
                    'created_at' => (string)($summary['created_at'] ?? ''),
                    'completed_at' => (string)($summary['completed_at'] ?? ''),
                    'max_depth_parameter' => $parameters['max_depth'] ?? null,
                    'metrics' => [
                        'accuracy' => $metrics['accuracy'] ?? null,
                        'balanced_accuracy' => $metrics['balanced_accuracy'] ?? null,
                        'macro_f1' => $metrics['macro_f1'] ?? null,
                        'weighted_f1' => $metrics['weighted_f1'] ?? null,
                        'train_score' => $metrics['train_score'] ?? null,
                        'test_score' => $metrics['test_score'] ?? null,
                        'overfitting_gap' => $metrics['overfitting_gap'] ?? null,
                        'tree_depth' => $metrics['tree_depth'] ?? null,
                        'leaf_count' => $metrics['leaf_count'] ?? null,
                        'tree_count' => $metrics['tree_count'] ?? null,
                        'training_time_seconds' => $metrics['training_time_seconds'] ?? null,
                        'prediction_time_ms' => $metrics['prediction_time_ms'] ?? null,
                        'feature_count' => $metadata['encoded_feature_count'] ?? null,
                        'model_size_bytes' => $modelSizeBytes,
                    ],
                    'warnings' => is_array($summary['warnings'] ?? null) ? $summary['warnings'] : [],
                    'trained_classes' => is_array($summary['trained_classes'] ?? null) ? $summary['trained_classes'] : [],
                    'missing_classes' => is_array($summary['missing_classes'] ?? null) ? $summary['missing_classes'] : [],
                    'model_scope' => (string)($summary['model_scope'] ?? 'no_labeled_classes'),
                ];
            } catch (Throwable $e) {
                continue;
            }
        }

        $this->markReviewCandidate($results);
        return $results;
    }

    public function searchNotifications(array $criteria, int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));

        $notificationId = trim((string)($criteria['notification_id'] ?? ''));
        $vesselName = trim((string)($criteria['vessel_name'] ?? ''));
        $registryNumber = trim((string)($criteria['registry_number'] ?? ''));
        $notificationDate = trim((string)($criteria['notification_date'] ?? ''));

        $where = [];
        $params = [];

        if ($notificationId !== '') {
            if (!ctype_digit($notificationId)) {
                throw new RuntimeException('NOTIFICATION_NOT_FOUND');
            }
            $where[] = 'n.id = :notification_id';
            $params[':notification_id'] = (int)$notificationId;
        }

        if ($vesselName !== '') {
            $where[] = '(n.vessel_name LIKE :vessel_name OR vm.vessel_name LIKE :vessel_name)';
            $params[':vessel_name'] = '%' . $vesselName . '%';
        }

        if ($registryNumber !== '') {
            $where[] = '(n.registry_no LIKE :registry_no OR vm.registry_id LIKE :registry_no OR vm.license_no LIKE :registry_no)';
            $params[':registry_no'] = '%' . $registryNumber . '%';
        }

        if ($notificationDate !== '') {
            $where[] = 'n.notification_date = :notification_date';
            $params[':notification_date'] = $notificationDate;
        }

        $sql = 'SELECT
                    n.id,
                    n.notification_date,
                    n.notification_time,
                    COALESCE(NULLIF(n.vessel_name, ""), NULLIF(vm.vessel_name, ""), "") AS vessel_name,
                    COALESCE(NULLIF(n.registry_no, ""), NULLIF(vm.registry_id, ""), NULLIF(vm.license_no, ""), "") AS registry_number,
                    TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time, ""), "00:00:00")) AS assessment_datetime
                FROM notifications n
                LEFT JOIN vessel_master vm
                    ON vm.id = n.vessel_master_id';

        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }

        $sql .= ' ORDER BY n.notification_date DESC, n.notification_time DESC, n.id DESC LIMIT ' . (int)$limit;

        $stmt = $this->database->prepare($sql);
        foreach ($params as $key => $value) {
            if ($key === ':notification_id') {
                $stmt->bindValue($key, (int)$value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($key, (string)$value, PDO::PARAM_STR);
            }
        }
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $results = [];
        foreach ($rows as $row) {
            $results[] = [
                'notification_id' => (int)($row['id'] ?? 0),
                'notification_date' => (string)($row['notification_date'] ?? ''),
                'notification_time' => (string)($row['notification_time'] ?? ''),
                'assessment_datetime' => (string)($row['assessment_datetime'] ?? ''),
                'vessel_name' => (string)($row['vessel_name'] ?? ''),
                'registry_number' => (string)($row['registry_number'] ?? ''),
            ];
        }

        return $results;
    }

    public function getModelResultBundle(string $modelRunId, ?int $viewedBy = null): array
    {
        $statusPayload = $this->getModelRunStatus($modelRunId);
        $summary = (array)($statusPayload['summary'] ?? []);
        $manifest = $this->readRunManifest($modelRunId);
        $algorithmCode = $this->resolveAlgorithmCode((string)($manifest['algorithm_code'] ?? ''), (string)($summary['algorithm'] ?? ''));
        $algorithmSpec = $this->algorithmSpec($algorithmCode);

        $metadata = $this->readArtifactJson($modelRunId, 'model_metadata.json');
        if (empty($metadata)) {
            $metadata = $this->readArtifactJson($modelRunId, 'metadata.json');
        }
        $metrics = $this->readArtifactJson($modelRunId, 'metrics.json');
        $classificationReport = $this->readArtifactJson($modelRunId, 'classification_report.json');
        $confusionMatrix = $this->readArtifactJson($modelRunId, 'confusion_matrix.json');
        $confusionMatrixNormalized = $this->readArtifactJson($modelRunId, 'confusion_matrix_normalized.json');
        $featureImportance = $this->readArtifactJson($modelRunId, 'feature_importance.json');
        $checksums = $this->readArtifactJson($modelRunId, 'checksums.json');
        $rulesText = $algorithmSpec['supports_decision_path'] ? $this->readArtifactText($modelRunId, 'decision_tree_rules.txt', 500000) : '';

        $trainedClasses = is_array($summary['trained_classes'] ?? null) ? $summary['trained_classes'] : [];
        $missingClasses = is_array($summary['missing_classes'] ?? null) ? $summary['missing_classes'] : [];
        $warnings = is_array($summary['warnings'] ?? null) ? $summary['warnings'] : [];

        $expectedClasses = ['LOW', 'MEDIUM', 'HIGH'];
        $interpretation = $this->buildMetricsInterpretation($metrics);

        $artifactMap = $this->artifactMapForAlgorithm($algorithmCode);

        $artifactCompleteness = [];
        foreach ($artifactMap as $key => $fileName) {
            $artifactCompleteness[$key] = is_file($this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . $fileName);
        }

        $featureImportanceRows = $this->normalizeFeatureImportanceRows($featureImportance, $metadata);
        $leakageFeatureWarnings = $this->featureImportanceLeakageWarnings($metadata);
        if (!empty($leakageFeatureWarnings)) {
            $warnings = array_values(array_unique(array_merge($warnings, $leakageFeatureWarnings)));
        }

        $summaryPanel = [
            'model_run_id' => (string)($summary['model_run_id'] ?? $modelRunId),
            'dataset_run_id' => (string)($summary['dataset_run_id'] ?? ''),
            'algorithm' => (string)($summary['algorithm'] ?? $algorithmSpec['classifier_name']),
            'algorithm_code' => $algorithmCode,
            'algorithm_name' => $algorithmSpec['algorithm_name'],
            'algorithm_family' => 'TREE_BASED_CLASSIFIER',
            'supports_tree_visualization' => $algorithmSpec['supports_tree_visualization'],
            'supports_decision_path' => $algorithmSpec['supports_decision_path'],
            'supports_feature_importance' => true,
            'supports_probability' => true,
            'status' => (string)($summary['status'] ?? ''),
            'created_at' => (string)($summary['created_at'] ?? ''),
            'created_by' => (int)($summary['created_by'] ?? 0),
            'parameters' => is_array($summary['parameters'] ?? null) ? $summary['parameters'] : [],
            'train_rows' => (int)($metrics['train_rows'] ?? 0),
            'test_rows' => (int)($metrics['test_rows'] ?? 0),
            'total_rows' => (int)($metrics['total_rows'] ?? 0),
            'tree_depth' => (int)($metrics['tree_depth'] ?? 0),
            'leaf_count' => (int)($metrics['leaf_count'] ?? 0),
            'tree_count' => (int)($metrics['tree_count'] ?? 0),
            'encoded_feature_count' => (int)($metadata['encoded_feature_count'] ?? 0),
            'expected_classes' => $expectedClasses,
            'trained_classes' => $trainedClasses,
            'missing_classes' => $missingClasses,
            'model_scope' => (string)($summary['model_scope'] ?? 'no_labeled_classes'),
            'warnings' => $warnings,
            'artifact_completeness' => $artifactCompleteness,
            'model_checksum' => (string)($metadata['model_checksum'] ?? ($checksums['model.joblib'] ?? '')),
            'model_scope_warning_message' => $this->modelScopeWarningMessage($trainedClasses, $missingClasses),
        ];

        $bundle = [
            'summary' => $summaryPanel,
            'metrics' => $metrics,
            'metrics_interpretation' => $interpretation,
            'confusion_matrix' => $confusionMatrix,
            'confusion_matrix_normalized' => $confusionMatrixNormalized,
            'classification_report' => $classificationReport,
            'feature_importance' => $featureImportanceRows,
            'feature_importance_leakage_warnings' => $leakageFeatureWarnings,
            'artifacts' => array_merge((array)($manifest['artifacts'] ?? []), $artifactMap),
            'metadata' => $metadata,
        ];

        if ($algorithmSpec['supports_tree_visualization']) {
            $bundle['decision_tree'] = [
                'simplified_image_file' => 'decision_tree_simplified.png',
                'full_image_file' => is_file($this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . 'decision_tree.svg') ? 'decision_tree.svg' : 'decision_tree.png',
                'tree_depth' => (int)($metrics['tree_depth'] ?? 0),
                'leaf_count' => (int)($metrics['leaf_count'] ?? 0),
                'max_depth_parameter' => (is_array($summary['parameters'] ?? null) ? ($summary['parameters']['max_depth'] ?? null) : null),
                'supports_tree_visualization' => true,
            ];

            $bundle['decision_rules'] = [
                'text' => $rulesText,
                'file' => 'decision_tree_rules.txt',
                'supports_decision_rules' => true,
                'explanation' => 'กฎนี้เป็นรูปแบบการแตกกิ่งที่โมเดลเรียนรู้จากข้อมูล ไม่ใช่กฎทางกฎหมายหรือกฎปฏิบัติงานทางการ',
            ];
        }

        if ($algorithmCode === self::ALGO_RANDOM_FOREST) {
            $bundle['forest_summary'] = [
                'tree_count' => (int)($metrics['tree_count'] ?? 0),
                'oob_score' => $metrics['oob_score'] ?? null,
                'training_time_seconds' => $metrics['training_time_seconds'] ?? null,
                'prediction_time_ms' => $metrics['prediction_time_ms'] ?? null,
                'explainability_text' => 'Random Forest prediction is produced by an ensemble of decision trees.',
            ];
        }

        $this->audit('MODEL_RESULT_VIEWED', $modelRunId, [
            'model_run_id' => $modelRunId,
            'dataset_run_id' => (string)($summary['dataset_run_id'] ?? ''),
            'user_id' => $viewedBy,
            'result_status' => (string)($summary['status'] ?? ''),
        ]);

        return $bundle;
    }

    public function predictNotification(string $modelRunId, int $notificationId, int $userId): array
    {
        $this->audit('MODEL_PREDICTION_REQUESTED', $modelRunId, [
            'model_run_id' => $modelRunId,
            'notification_id' => $notificationId,
            'user_id' => $userId,
        ]);

        try {
            if ($notificationId <= 0) {
                throw new RuntimeException('NOTIFICATION_NOT_FOUND');
            }

            $bundle = $this->getModelResultBundle($modelRunId, $userId);
            $summary = (array)($bundle['summary'] ?? []);
            $algorithmCode = $this->resolveAlgorithmCode((string)($summary['algorithm_code'] ?? ''), (string)($summary['algorithm'] ?? ''));
            $status = (string)($summary['status'] ?? '');
            if (!in_array($status, [self::STATUS_READY, self::STATUS_READY_WITH_WARNING], true)) {
                throw new RuntimeException('MODEL_NOT_READY');
            }

            $modelScope = (string)($summary['model_scope'] ?? '');
            if (in_array($modelScope, ['single_class_only_not_trainable', 'no_labeled_classes'], true)) {
                throw new RuntimeException('UNSUPPORTED_MODEL_SCOPE');
            }

            $metadata = is_array($bundle['metadata'] ?? null) ? $bundle['metadata'] : [];
            $rawFeatureList = is_array($metadata['raw_feature_list'] ?? null) ? $metadata['raw_feature_list'] : [];
            $trainedFeatureList = is_array($metadata['trained_feature_list'] ?? null) ? $metadata['trained_feature_list'] : [];
            $numericFeatures = is_array($metadata['numeric_features'] ?? null) ? $metadata['numeric_features'] : [];
            $categoricalFeatures = is_array($metadata['categorical_features'] ?? null) ? $metadata['categorical_features'] : [];

            if (empty($trainedFeatureList)) {
                throw new RuntimeException('FEATURE_CONTRACT_MISMATCH');
            }

            $builder = new NotificationFeatureBuilder($this->database);
            $selectedFeaturesForExtraction = !empty($rawFeatureList) ? $rawFeatureList : $trainedFeatureList;
            $featurePayload = $builder->build($notificationId, $selectedFeaturesForExtraction);
            $featureMetadata = is_array($featurePayload['metadata'] ?? null) ? $featurePayload['metadata'] : [];

            if (in_array('NOTIFICATION_NOT_FOUND', (array)($featureMetadata['warnings'] ?? []), true)) {
                throw new RuntimeException('NOTIFICATION_NOT_FOUND');
            }

            $rawFeatures = is_array($featurePayload['features'] ?? null) ? $featurePayload['features'] : [];

            $row = [];
            $missingFeatures = [];
            foreach ($trainedFeatureList as $featureCode) {
                if (!array_key_exists($featureCode, $rawFeatures)) {
                    if ($featureCode === 'completeness_percent') {
                        $row[$featureCode] = isset($featureMetadata['completeness_percent'])
                            ? (float)$featureMetadata['completeness_percent']
                            : null;
                        continue;
                    }
                    $missingFeatures[] = $featureCode;
                    $row[$featureCode] = null;
                    continue;
                }
                $row[$featureCode] = $rawFeatures[$featureCode];
            }

            if (!empty($missingFeatures)) {
                throw new RuntimeException('FEATURE_CONTRACT_MISMATCH');
            }

            $leakageCandidates = ['excess_percent', 'excess_weight_kg', 'weight_excess_over_5_flag', 'weight_excess_over_10_flag', 'event_outcome_score', 'label_source_value', 'normalized_source_value'];
            foreach ($leakageCandidates as $featureCode) {
                if (array_key_exists($featureCode, $row)) {
                    throw new RuntimeException('FEATURE_CONTRACT_MISMATCH');
                }
            }

            $imputedValues = [];
            $categoricalUnknownValues = [];
            foreach ($trainedFeatureList as $featureCode) {
                $value = $row[$featureCode] ?? null;
                if ($value === null || $value === '') {
                    $imputedValues[] = [
                        'feature' => $featureCode,
                        'imputation' => in_array($featureCode, $numericFeatures, true) ? 'median' : 'UNKNOWN',
                    ];
                    if (in_array($featureCode, $categoricalFeatures, true)) {
                        $categoricalUnknownValues[] = $featureCode;
                    }
                }
            }

            $explain = $this->explainPrediction($modelRunId, $row);

            $probabilities = is_array($explain['class_probabilities'] ?? null) ? $explain['class_probabilities'] : [];
            $trainedClasses = is_array($summary['trained_classes'] ?? null) ? $summary['trained_classes'] : [];
            $filteredProbabilities = [];
            foreach ($trainedClasses as $classLabel) {
                if (array_key_exists($classLabel, $probabilities)) {
                    $filteredProbabilities[$classLabel] = (float)$probabilities[$classLabel];
                }
            }

            $probSum = 0.0;
            foreach ($filteredProbabilities as $value) {
                $probSum += (float)$value;
            }

            $notificationDetail = $this->fetchNotificationForPrediction($notificationId);
            if ($notificationDetail === null) {
                throw new RuntimeException('NOTIFICATION_NOT_FOUND');
            }

            $result = [
                'notification' => [
                    'notification_id' => (int)($notificationDetail['id'] ?? $notificationId),
                    'vessel_name' => (string)($notificationDetail['vessel_name'] ?? ''),
                    'registry_number' => (string)($notificationDetail['registry_number'] ?? ''),
                    'assessment_datetime' => (string)($featurePayload['assessment_datetime'] ?? ''),
                ],
                'prediction' => [
                    'algorithm' => (string)($summary['algorithm_name'] ?? $summary['algorithm'] ?? ''),
                    'algorithm_code' => (string)($summary['algorithm_code'] ?? $algorithmCode),
                    'predicted_label' => (string)($explain['predicted_label'] ?? ''),
                    'class_probabilities' => $filteredProbabilities,
                    'probability_sum' => $probSum,
                    'trained_classes' => $trainedClasses,
                    'missing_classes' => is_array($summary['missing_classes'] ?? null) ? $summary['missing_classes'] : [],
                    'model_scope' => (string)($summary['model_scope'] ?? ''),
                    'decision_path' => $algorithmCode === self::ALGO_DECISION_TREE && is_array($explain['decision_path'] ?? null) ? $explain['decision_path'] : [],
                    'node_conditions' => is_array($explain['node_conditions'] ?? null) ? $explain['node_conditions'] : [],
                    'final_leaf' => $explain['final_leaf'] ?? null,
                    'leaf_samples' => $explain['leaf_samples'] ?? null,
                    'leaf_class_distribution' => is_array($explain['leaf_class_distribution'] ?? null) ? $explain['leaf_class_distribution'] : [],
                    'leaf_class_probabilities' => is_array($explain['leaf_class_probabilities'] ?? null) ? $explain['leaf_class_probabilities'] : [],
                    'top_contributing_features' => is_array($explain['top_contributing_features'] ?? null) ? $explain['top_contributing_features'] : [],
                    'tree_count' => $explain['tree_count'] ?? null,
                    'vote_summary' => is_array($explain['vote_summary'] ?? null) ? $explain['vote_summary'] : [],
                    'explainability_text' => (string)($explain['explainability_text'] ?? ''),
                    'warnings' => is_array($explain['warnings'] ?? null) ? $explain['warnings'] : [],
                ],
                'contract_diagnostics' => [
                    'feature_extraction_timestamp' => gmdate('c'),
                    'raw_features' => $rawFeatures,
                    'model_expected_features' => $trainedFeatureList,
                    'missing_features' => $missingFeatures,
                    'extra_features' => array_values(array_diff(array_keys($rawFeatures), $trainedFeatureList)),
                    'imputed_values' => $imputedValues,
                    'categorical_unknown_values' => $categoricalUnknownValues,
                    'feature_builder_warnings' => is_array($featureMetadata['warnings'] ?? null) ? $featureMetadata['warnings'] : [],
                ],
                'model_scope_warning_message' => $this->modelScopeWarningMessage(
                    $trainedClasses,
                    is_array($summary['missing_classes'] ?? null) ? $summary['missing_classes'] : []
                ),
            ];

            $this->audit('MODEL_PREDICTION_COMPLETED', $modelRunId, [
                'model_run_id' => $modelRunId,
                'dataset_run_id' => (string)($summary['dataset_run_id'] ?? ''),
                'notification_id' => $notificationId,
                'user_id' => $userId,
                'result_status' => 'SUCCESS',
                'predicted_class' => (string)($result['prediction']['predicted_label'] ?? ''),
            ]);

            return $result;
        } catch (Throwable $exception) {
            $this->audit('MODEL_PREDICTION_FAILED', $modelRunId, [
                'model_run_id' => $modelRunId,
                'notification_id' => $notificationId,
                'user_id' => $userId,
                'result_status' => 'FAILED',
                'error_code' => $exception->getMessage(),
            ]);
            throw $exception;
        }
    }

    private function normalizeParameters(array $request, string $algorithmCode): array
    {
        $testSizeRaw = $request['test_size'] ?? 0.2;
        if (!is_numeric($testSizeRaw)) {
            throw new InvalidArgumentException('INVALID_TEST_SIZE');
        }
        $testSize = (float)$testSizeRaw;
        if ($testSize < 0.10 || $testSize > 0.40) {
            throw new InvalidArgumentException('INVALID_TEST_SIZE');
        }

        $criterion = strtolower(trim((string)($request['criterion'] ?? 'gini')));
        if (!in_array($criterion, ['gini', 'entropy', 'log_loss'], true)) {
            throw new InvalidArgumentException('INVALID_CRITERION');
        }

        $maxDepthRaw = $request['max_depth'] ?? null;
        $maxDepth = null;
        if (!($maxDepthRaw === null || $maxDepthRaw === '' || strtolower((string)$maxDepthRaw) === 'null')) {
            if (!is_numeric($maxDepthRaw)) {
                throw new InvalidArgumentException('INVALID_MAX_DEPTH');
            }
            $maxDepth = (int)$maxDepthRaw;
            if ($maxDepth < 1) {
                throw new InvalidArgumentException('INVALID_MAX_DEPTH');
            }
        }

        $minSamplesSplit = (int)($request['min_samples_split'] ?? 2);
        if ($minSamplesSplit < 2) {
            throw new InvalidArgumentException('INVALID_MIN_SAMPLES_SPLIT');
        }

        $minSamplesLeaf = (int)($request['min_samples_leaf'] ?? 1);
        if ($minSamplesLeaf < 1) {
            throw new InvalidArgumentException('INVALID_MIN_SAMPLES_LEAF');
        }

        $defaultClassWeight = $algorithmCode === self::ALGO_RANDOM_FOREST ? 'balanced' : 'none';
        $classWeight = strtolower(trim((string)($request['class_weight'] ?? $defaultClassWeight)));
        if (!in_array($classWeight, ['none', 'balanced', 'balanced_subsample'], true)) {
            throw new InvalidArgumentException('INVALID_CLASS_WEIGHT');
        }

        $randomStateRaw = $request['random_state'] ?? 42;
        if (!is_numeric($randomStateRaw)) {
            throw new InvalidArgumentException('INVALID_RANDOM_STATE');
        }
        $randomState = (int)$randomStateRaw;

        $baseParams = [
            'criterion' => $criterion,
            'max_depth' => $maxDepth,
            'min_samples_split' => $minSamplesSplit,
            'min_samples_leaf' => $minSamplesLeaf,
            'class_weight' => $classWeight,
            'test_size' => round($testSize, 4),
            'random_state' => $randomState,
        ];

        if ($algorithmCode === self::ALGO_RANDOM_FOREST) {
            $nEstimatorsRaw = $request['n_estimators'] ?? 100;
            if (!is_numeric($nEstimatorsRaw)) {
                throw new InvalidArgumentException('INVALID_N_ESTIMATORS');
            }
            $nEstimators = (int)$nEstimatorsRaw;
            if ($nEstimators < 10 || $nEstimators > 2000) {
                throw new InvalidArgumentException('INVALID_N_ESTIMATORS');
            }

            $maxFeaturesRaw = strtolower(trim((string)($request['max_features'] ?? 'sqrt')));
            if (!in_array($maxFeaturesRaw, ['sqrt', 'log2', 'none'], true)) {
                throw new InvalidArgumentException('INVALID_MAX_FEATURES');
            }

            $bootstrapRaw = strtolower(trim((string)($request['bootstrap'] ?? 'true')));
            if (!in_array($bootstrapRaw, ['true', 'false', '1', '0', 'yes', 'no'], true)) {
                throw new InvalidArgumentException('INVALID_BOOTSTRAP');
            }
            $bootstrap = in_array($bootstrapRaw, ['true', '1', 'yes'], true);

            return array_merge($baseParams, [
                'n_estimators' => $nEstimators,
                'max_features' => $maxFeaturesRaw,
                'bootstrap' => $bootstrap,
            ]);
        }

        return array_merge($baseParams, [
            'splitter' => 'best',
        ]);
    }

    private function validateDatasetForTraining(array $summary, string $datasetRunId): void
    {
        $status = (string)($summary['status'] ?? 'UNKNOWN');
        if (!in_array($status, ['READY'], true)) {
            throw new RuntimeException('DATASET_NOT_READY');
        }

        $rowsBuilt = (int)($summary['rows_built'] ?? 0);
        if ($rowsBuilt <= 0) {
            throw new RuntimeException('DATASET_ZERO_ROWS');
        }

        $classContract = $this->deriveClassContract($summary);

        if (!$classContract['can_train_model']) {
            throw new RuntimeException('DATASET_UNTRAINABLE');
        }

        $trainedClasses = $classContract['trained_classes'];
        if (count($trainedClasses) < 2) {
            throw new RuntimeException('CLASS_COUNT_LT_2');
        }

        $datasetPath = $this->datasetCsvPath($datasetRunId);
        if (!is_file($datasetPath)) {
            throw new RuntimeException('DATASET_FILE_NOT_FOUND');
        }

        $header = $this->readCsvHeader($datasetPath);
        if (!in_array('RISK_LEVEL', $header, true)) {
            throw new RuntimeException('LABEL_COLUMN_MISSING');
        }

        if (!in_array('notification_id', $header, true) || !in_array('vessel_master_id', $header, true) || !in_array('assessment_datetime', $header, true)) {
            throw new RuntimeException('DATASET_HEADER_INVALID');
        }
    }

    private function hasRunningModelForDataset(string $datasetRunId): bool
    {
        $sql = 'SELECT COUNT(*) AS c FROM ml_model_runs WHERE dataset_run_id = :dataset_run_id AND status = :status';
        $stmt = $this->database->prepare($sql);
        $stmt->execute([
            ':dataset_run_id' => $datasetRunId,
            ':status' => self::STATUS_RUNNING,
        ]);

        $count = (int)($stmt->fetch(PDO::FETCH_ASSOC)['c'] ?? 0);
        return $count > 0;
    }

    private function insertRunRecord(array $record): void
    {
        $sql = 'INSERT INTO ml_model_runs (id, model_run_id, dataset_run_id, algorithm, status, parameters_json, metrics_json, trained_classes_json, missing_classes_json, model_scope, artifact_path, error_message, created_by, created_at, completed_at)
                VALUES (:id, :model_run_id, :dataset_run_id, :algorithm, :status, :parameters_json, :metrics_json, :trained_classes_json, :missing_classes_json, :model_scope, :artifact_path, :error_message, :created_by, :created_at, :completed_at)';

        $stmt = $this->database->prepare($sql);
        $stmt->execute([
            ':id' => (int)$record['id'],
            ':model_run_id' => (string)$record['model_run_id'],
            ':dataset_run_id' => (string)$record['dataset_run_id'],
            ':algorithm' => (string)$record['algorithm'],
            ':status' => (string)$record['status'],
            ':parameters_json' => json_encode($record['parameters_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':metrics_json' => json_encode($record['metrics_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':trained_classes_json' => json_encode($record['trained_classes_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':missing_classes_json' => json_encode($record['missing_classes_json'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':model_scope' => (string)$record['model_scope'],
            ':artifact_path' => (string)$record['artifact_path'],
            ':error_message' => $record['error_message'],
            ':created_by' => (int)$record['created_by'],
            ':created_at' => (string)$record['created_at'],
            ':completed_at' => $record['completed_at'],
        ]);
    }

    private function updateRunRecord(string $modelRunId, array $fields): void
    {
        $map = [];
        $params = [':model_run_id' => $modelRunId];

        foreach ($fields as $key => $value) {
            $placeholder = ':' . $key;
            if (in_array($key, ['parameters_json', 'metrics_json', 'trained_classes_json', 'missing_classes_json'], true)) {
                $params[$placeholder] = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } else {
                $params[$placeholder] = $value;
            }
            $map[] = $key . ' = ' . $placeholder;
        }

        if (empty($map)) {
            return;
        }

        $sql = 'UPDATE ml_model_runs SET ' . implode(', ', $map) . ' WHERE model_run_id = :model_run_id';
        $stmt = $this->database->prepare($sql);
        $stmt->execute($params);
    }

    private function getRunRecord(string $modelRunId): ?array
    {
        $sql = 'SELECT * FROM ml_model_runs WHERE model_run_id = :model_run_id ORDER BY created_at DESC LIMIT 1';
        $stmt = $this->database->prepare($sql);
        $stmt->execute([':model_run_id' => $modelRunId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    private function syncRunState(string $modelRunId): void
    {
        $record = $this->getRunRecord($modelRunId);
        if ($record === null) {
            return;
        }

        if ((string)($record['status'] ?? '') !== self::STATUS_RUNNING) {
            return;
        }

        $manifest = $this->readRunManifestNoThrow($modelRunId);
        if ($manifest === null) {
            return;
        }

        $manifestStatus = (string)($manifest['status'] ?? self::STATUS_RUNNING);
        if (in_array($manifestStatus, [self::STATUS_READY, self::STATUS_READY_WITH_WARNING, self::STATUS_FAILED, self::STATUS_INVALID_DATASET, self::STATUS_INVALID_LABEL_DISTRIBUTION], true)) {
            $this->updateRunRecord($modelRunId, [
                'status' => $manifestStatus,
                'metrics_json' => (array)($manifest['metrics'] ?? []),
                'trained_classes_json' => (array)($manifest['trained_classes'] ?? []),
                'missing_classes_json' => (array)($manifest['missing_classes'] ?? []),
                'model_scope' => (string)($manifest['model_scope'] ?? 'no_labeled_classes'),
                'error_message' => (string)($manifest['error_message'] ?? null),
                'completed_at' => !empty($manifest['completed_at']) ? gmdate('Y-m-d H:i:s', strtotime((string)$manifest['completed_at'])) : gmdate('Y-m-d H:i:s'),
            ]);
        }
    }

    private function executePythonTrain(string $modelRunId, array $manifest, array $datasetSummary, string $algorithmCode): array
    {
        $runDir = $this->modelRunDir($modelRunId);
        $algorithmSpec = $this->algorithmSpec($algorithmCode);

        $inputPath = $runDir . DIRECTORY_SEPARATOR . 'python_train_input.json';
        $resultPath = $runDir . DIRECTORY_SEPARATOR . 'python_train_result.json';
        $progressPath = $this->runProgressPath($modelRunId);

        $input = [
            'model_run_id' => $modelRunId,
            'dataset_run_id' => (string)$manifest['dataset_run_id'],
            'algorithm' => $algorithmSpec['classifier_name'],
            'algorithm_code' => $algorithmCode,
            'algorithm_version' => 'scikit-learn',
            'parameters' => (array)($manifest['parameters'] ?? []),
            'dataset_csv_path' => (string)$manifest['dataset_file'],
            'dataset_manifest_path' => (string)$manifest['dataset_manifest_file'],
            'dataset_features_path' => (string)$manifest['dataset_features_file'],
            'dataset_label_path' => (string)$manifest['dataset_label_file'],
            'artifact_dir' => $runDir,
            'progress_path' => $progressPath,
            'result_path' => $resultPath,
            'dataset_checksum' => (string)($manifest['dataset_checksum'] ?? ''),
            'label_column' => 'RISK_LEVEL',
            'expected_classes' => ['LOW', 'MEDIUM', 'HIGH'],
            'trained_classes' => is_array($datasetSummary['trained_classes'] ?? null) ? $datasetSummary['trained_classes'] : [],
            'missing_classes' => is_array($datasetSummary['missing_classes'] ?? null) ? $datasetSummary['missing_classes'] : [],
            'model_scope' => (string)($datasetSummary['model_scope'] ?? 'no_labeled_classes'),
            'raw_selected_features' => is_array($datasetSummary['selected_feature_codes'] ?? null) ? $datasetSummary['selected_feature_codes'] : [],
            'feature_definitions' => $this->featureDefinitionsForTraining($datasetSummary),
            'metadata_fields' => ['notification_id', 'vessel_master_id', 'assessment_datetime', 'completeness_percent'],
            'leakage_features' => ['excess_percent', 'excess_weight_kg', 'weight_excess_over_5_flag', 'weight_excess_over_10_flag', 'event_outcome_score'],
            'label_source_like_features' => ['event_outcome_score', 'label_source_value', 'normalized_source_value'],
        ];

        $this->writeJson($inputPath, $input);

        $python = 'python';
        $script = PROJECT_PATH . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'python' . DIRECTORY_SEPARATOR . $algorithmSpec['python_script'];
        if (!is_file($script)) {
            throw new RuntimeException('PYTHON_TRAIN_SCRIPT_NOT_FOUND');
        }

        $command = escapeshellarg($python)
            . ' ' . escapeshellarg($script)
            . ' --mode train'
            . ' --input ' . escapeshellarg($inputPath)
            . ' --result ' . escapeshellarg($resultPath)
            . ' --progress ' . escapeshellarg($progressPath);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, PROJECT_PATH);
        if (!is_resource($process)) {
            throw new RuntimeException('PYTHON_PROCESS_START_FAILED');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            $message = trim((string)$stderr);
            if ($message === '') {
                $message = trim((string)$stdout);
            }
            throw new RuntimeException($message !== '' ? ('PYTHON_TRAIN_FAILED:' . $message) : 'PYTHON_TRAIN_FAILED');
        }

        if (!is_file($resultPath)) {
            throw new RuntimeException('PYTHON_RESULT_NOT_FOUND');
        }

        $result = $this->readJson($resultPath);
        if (!is_array($result)) {
            throw new RuntimeException('PYTHON_RESULT_INVALID');
        }

        return $result;
    }

    private function executePythonExplain(string $inputPath, string $outputPath, string $algorithmCode): void
    {
        $algorithmSpec = $this->algorithmSpec($algorithmCode);
        $python = 'python';
        $script = PROJECT_PATH . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'python' . DIRECTORY_SEPARATOR . $algorithmSpec['python_script'];
        if (!is_file($script)) {
            throw new RuntimeException('PYTHON_TRAIN_SCRIPT_NOT_FOUND');
        }

        $command = escapeshellarg($python)
            . ' ' . escapeshellarg($script)
            . ' --mode explain'
            . ' --input ' . escapeshellarg($inputPath)
            . ' --result ' . escapeshellarg($outputPath);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, PROJECT_PATH);
        if (!is_resource($process)) {
            throw new RuntimeException('PYTHON_EXPLAIN_START_FAILED');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            $message = trim((string)$stderr);
            if ($message === '') {
                $message = trim((string)$stdout);
            }
            throw new RuntimeException($message !== '' ? ('PYTHON_EXPLAIN_FAILED:' . $message) : 'PYTHON_EXPLAIN_FAILED');
        }

        if (!is_file($outputPath)) {
            throw new RuntimeException('PYTHON_EXPLAIN_OUTPUT_NOT_FOUND');
        }
    }

    private function launchBackgroundWorker(string $modelRunId, string $algorithmCode): void
    {
        $algorithmSpec = $this->algorithmSpec($algorithmCode);
        $phpBinary = $this->resolvePhpCliBinary();
        $worker = PROJECT_PATH . DIRECTORY_SEPARATOR . 'temp' . DIRECTORY_SEPARATOR . $algorithmSpec['worker_script'];
        $runDir = $this->modelRunDir($modelRunId);
        $launchLogPath = $runDir . DIRECTORY_SEPARATOR . 'worker_launch.log';
        $launchDiagnosticPath = $runDir . DIRECTORY_SEPARATOR . 'worker_launch_diagnostics.jsonl';
        $launchStartedAt = gmdate('c');

        if (!is_file($worker)) {
            $this->appendWorkerLaunchLog($launchDiagnosticPath, [
                'event' => 'WORKER_LAUNCH_REJECTED',
                'started_at' => $launchStartedAt,
                'model_run_id' => $modelRunId,
                'php_cli_path' => $phpBinary,
                'worker_script_path' => $worker,
                'working_directory' => PROJECT_PATH,
                'reason' => 'MODEL_WORKER_SCRIPT_NOT_FOUND',
            ]);
            throw new RuntimeException('MODEL_WORKER_SCRIPT_NOT_FOUND');
        }

        if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
            $command = 'start "" /B '
                . escapeshellarg($phpBinary)
                . ' ' . escapeshellarg($worker)
                . ' ' . escapeshellarg($modelRunId)
                . ' >> ' . escapeshellarg($launchLogPath) . ' 2>&1';
            $this->appendWorkerLaunchLog($launchDiagnosticPath, [
                'event' => 'WORKER_LAUNCH_ATTEMPTED',
                'started_at' => $launchStartedAt,
                'model_run_id' => $modelRunId,
                'php_cli_path' => $phpBinary,
                'worker_script_path' => $worker,
                'working_directory' => PROJECT_PATH,
                'launch_command' => $command,
                'popen_success' => null,
                'popen_error' => null,
                'pclose_return_value' => null,
            ]);
            $launchError = null;
            set_error_handler(static function (int $severity, string $message) use (&$launchError): bool {
                $launchError = $message;
                return true;
            });
            $process = popen($command, 'r');
            restore_error_handler();
            $closeStatus = $process === false ? null : pclose($process);
            $this->appendWorkerLaunchLog($launchDiagnosticPath, [
                'event' => 'WORKER_LAUNCH_RESULT',
                'started_at' => $launchStartedAt,
                'model_run_id' => $modelRunId,
                'php_cli_path' => $phpBinary,
                'worker_script_path' => $worker,
                'working_directory' => PROJECT_PATH,
                'launch_command' => $command,
                'popen_success' => $process !== false,
                'popen_error' => $launchError,
                'pclose_return_value' => $closeStatus,
            ]);
            return;
        }

        $command = 'nohup '
            . escapeshellarg($phpBinary)
            . ' ' . escapeshellarg($worker)
            . ' ' . escapeshellarg($modelRunId)
            . ' > /dev/null 2>&1 &';
        @exec($command);
    }

    private function resolvePhpCliBinary(?string $configuredPath = null, ?string $phpBindir = null, ?string $osFamily = null): string
    {
        $configured = trim((string)($configuredPath ?? getenv('URANS_PHP_CLI_PATH') ?: ''));
        $osFamily = $osFamily ?? PHP_OS_FAMILY;
        if ($configured !== '') {
            return $this->validatePhpCliBinary($configured);
        }

        $binaryName = stripos($osFamily, 'Windows') !== false ? 'php.exe' : 'php';
        return $this->validatePhpCliBinary(($phpBindir ?? PHP_BINDIR) . DIRECTORY_SEPARATOR . $binaryName);
    }

    private function validatePhpCliBinary(string $path): string
    {
        $basename = strtolower(basename($path));
        if ($basename !== 'php' && $basename !== 'php.exe') {
            throw new RuntimeException('PHP_CLI_BINARY_INVALID');
        }
        if (!is_file($path) || !is_executable($path)) {
            throw new RuntimeException('PHP_CLI_BINARY_INVALID');
        }

        return $path;
    }

    private function appendWorkerLaunchLog(string $launchLogPath, array $entry): void
    {
        $encoded = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded === false || @file_put_contents($launchLogPath, $encoded . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
            error_log('[ML_WORKER_LAUNCH] unable to write diagnostic log: ' . $launchLogPath);
        }
    }

    private function updateProgress(string $modelRunId, string $status, string $stage, int $percent, string $message): void
    {
        $payload = [
            'model_run_id' => $modelRunId,
            'status' => $status,
            'stage' => $stage,
            'stage_percent' => max(0, min(100, $percent)),
            'message' => $message,
            'updated_at' => gmdate('c'),
        ];

        $this->writeJson($this->runProgressPath($modelRunId), $payload);

        $manifest = $this->readRunManifestNoThrow($modelRunId);
        if ($manifest !== null) {
            $manifest['status'] = $status;
            $manifest['stage'] = $stage;
            $manifest['stage_percent'] = max(0, min(100, $percent));
            $this->writeJson($this->runManifestPath($modelRunId), $manifest);
        }
    }

    private function readCsvHeader(string $datasetPath): array
    {
        $handle = @fopen($datasetPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException('DATASET_FILE_READ_FAILED');
        }

        $header = fgetcsv($handle);
        fclose($handle);

        if (!is_array($header)) {
            throw new RuntimeException('DATASET_HEADER_READ_FAILED');
        }

        return $header;
    }

    private function ensureModelRunTable(): void
    {
        $sql = 'CREATE TABLE IF NOT EXISTS ml_model_runs (
            id BIGINT NOT NULL,
            model_run_id VARCHAR(64) NOT NULL,
            dataset_run_id VARCHAR(64) NOT NULL,
            algorithm VARCHAR(64) NOT NULL,
            status VARCHAR(64) NOT NULL,
            parameters_json LONGTEXT NULL,
            metrics_json LONGTEXT NULL,
            trained_classes_json LONGTEXT NULL,
            missing_classes_json LONGTEXT NULL,
            model_scope VARCHAR(128) NULL,
            artifact_path TEXT NULL,
            error_message TEXT NULL,
            created_by INT NULL,
            created_at DATETIME NULL,
            completed_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

        $this->database->exec($sql);
    }

    private function generateModelRunId(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = strtoupper(bin2hex(random_bytes(2)));
            $candidate = 'MR-' . gmdate('Ymd-His') . '-' . $suffix;

            if ($this->getRunRecord($candidate) === null) {
                return $candidate;
            }
        }

        throw new RuntimeException('MODEL_RUN_ID_GENERATION_FAILED');
    }

    private function assertValidModelRunId(string $modelRunId): void
    {
        if (!preg_match(self::RUN_ID_PATTERN, $modelRunId)) {
            throw new InvalidArgumentException('MODEL_RUN_ID_INVALID');
        }
    }

    private function readDatasetManifestNoThrow(string $datasetRunId): ?array
    {
        $partPath = $this->datasetDir($datasetRunId) . DIRECTORY_SEPARATOR . 'manifest.json.part';
        $finalPath = $this->datasetManifestPath($datasetRunId);

        if (is_file($partPath)) {
            try {
                return $this->readJson($partPath);
            } catch (Throwable $e) {
                return null;
            }
        }

        if (is_file($finalPath)) {
            try {
                return $this->readJson($finalPath);
            } catch (Throwable $e) {
                return null;
            }
        }

        return null;
    }

    private function readRunManifest(string $modelRunId): array
    {
        $manifest = $this->readRunManifestNoThrow($modelRunId);
        if ($manifest === null) {
            throw new RuntimeException('MODEL_RUN_MANIFEST_NOT_FOUND');
        }

        return $manifest;
    }

    private function readRunManifestNoThrow(string $modelRunId): ?array
    {
        $path = $this->runManifestPath($modelRunId);
        if (!is_file($path)) {
            return null;
        }

        try {
            return $this->readJson($path);
        } catch (Throwable $e) {
            return null;
        }
    }

    private function readRunProgressNoThrow(string $modelRunId): ?array
    {
        $path = $this->runProgressPath($modelRunId);
        if (!is_file($path)) {
            return null;
        }

        try {
            return $this->readJson($path);
        } catch (Throwable $e) {
            return null;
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

    private function ensureStorageDirectories(): void
    {
        $paths = [
            $this->mlBasePath(),
            $this->mlModelsPath(),
            $this->mlLogsPath(),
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

    private function datasetDir(string $datasetRunId): string
    {
        return $this->mlBasePath() . DIRECTORY_SEPARATOR . 'datasets' . DIRECTORY_SEPARATOR . $datasetRunId;
    }

    private function datasetCsvPath(string $datasetRunId): string
    {
        return $this->datasetDir($datasetRunId) . DIRECTORY_SEPARATOR . 'dataset.csv';
    }

    private function datasetManifestPath(string $datasetRunId): string
    {
        return $this->datasetDir($datasetRunId) . DIRECTORY_SEPARATOR . 'manifest.json';
    }

    private function datasetFeaturesPath(string $datasetRunId): string
    {
        return $this->datasetDir($datasetRunId) . DIRECTORY_SEPARATOR . 'features.json';
    }

    private function datasetLabelPath(string $datasetRunId): string
    {
        return $this->datasetDir($datasetRunId) . DIRECTORY_SEPARATOR . 'label.json';
    }

    private function modelRunDir(string $modelRunId): string
    {
        return $this->mlModelsPath() . DIRECTORY_SEPARATOR . $modelRunId;
    }

    private function runManifestPath(string $modelRunId): string
    {
        return $this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . 'run_manifest.json';
    }

    private function runProgressPath(string $modelRunId): string
    {
        return $this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . 'run_progress.json';
    }

    private function newNumericId(): int
    {
        return (int)floor(microtime(true) * 1000000);
    }

    private function audit(string $action, string $modelRunId, array $payload): void
    {
        if (!function_exists('audit_log')) {
            return;
        }

        $payload['model_run_id'] = $modelRunId;
        $description = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($description === false) {
            $description = 'model_run_id=' . $modelRunId;
        }

        if (!audit_log($action, 'ml_model_runs', null, $description)) {
            throw new RuntimeException('ML_AUDIT_WRITE_FAILED');
        }
    }

    private function markReviewCandidate(array &$rows): void
    {
        $bestIndex = null;
        $bestScore = null;

        foreach ($rows as $index => $row) {
            $metrics = is_array($row['metrics'] ?? null) ? $row['metrics'] : [];
            $accuracy = is_numeric($metrics['accuracy'] ?? null) ? (float)$metrics['accuracy'] : 0.0;
            $gap = is_numeric($metrics['overfitting_gap'] ?? null) ? (float)$metrics['overfitting_gap'] : 1.0;
            $depth = is_numeric($metrics['tree_depth'] ?? null) ? (float)$metrics['tree_depth'] : 999.0;

            $score = ($accuracy * 1000.0) - ($gap * 100.0) - ($depth * 0.25);
            if ($bestScore === null || $score > $bestScore) {
                $bestScore = $score;
                $bestIndex = $index;
            }
        }

        foreach ($rows as $index => &$row) {
            $row['is_review_candidate'] = ($bestIndex !== null && $index === $bestIndex);
        }
        unset($row);
    }

    private function readArtifactJson(string $modelRunId, string $fileName): array
    {
        $path = $this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . $fileName;
        if (!is_file($path)) {
            return [];
        }

        try {
            return $this->readJson($path);
        } catch (Throwable $e) {
            return [];
        }
    }

    private function readArtifactText(string $modelRunId, string $fileName, int $maxBytes): string
    {
        $path = $this->modelRunDir($modelRunId) . DIRECTORY_SEPARATOR . $fileName;
        if (!is_file($path)) {
            return '';
        }

        $content = @file_get_contents($path, false, null, 0, max(1, $maxBytes));
        if ($content === false) {
            return '';
        }

        return (string)$content;
    }

    private function modelScopeWarningMessage(array $trainedClasses, array $missingClasses): string
    {
        $trained = array_values(array_filter(array_map('strval', $trainedClasses), static fn(string $v): bool => $v !== ''));
        $missing = array_values(array_filter(array_map('strval', $missingClasses), static fn(string $v): bool => $v !== ''));

        if (!empty($missing)) {
            return 'โมเดลนี้ฝึกจากข้อมูล ' . implode(' และ ', $trained) . ' เท่านั้น เนื่องจากชุดข้อมูลไม่มีตัวอย่าง ' . implode(', ', $missing) . ' จึงเป็นการจำแนกแบบสองคลาสที่มีผลใช้งานเฉพาะขอบเขตข้อมูลนี้ ไม่ใช่โมเดล LOW/MEDIUM/HIGH แบบสมบูรณ์';
        }

        return '';
    }

    private function buildMetricsInterpretation(array $metrics): array
    {
        $accuracy = is_numeric($metrics['accuracy'] ?? null) ? (float)$metrics['accuracy'] : null;
        $baseline = is_numeric($metrics['baseline_accuracy'] ?? null) ? (float)$metrics['baseline_accuracy'] : null;
        $gap = is_numeric($metrics['overfitting_gap'] ?? null) ? (float)$metrics['overfitting_gap'] : null;
        $depth = is_numeric($metrics['tree_depth'] ?? null) ? (int)$metrics['tree_depth'] : null;

        $baselineText = 'insufficient_data';
        if ($accuracy !== null && $baseline !== null) {
            if ($accuracy > $baseline) {
                $baselineText = 'better_than_majority_baseline';
            } elseif (abs($accuracy - $baseline) < 0.000001) {
                $baselineText = 'equal_to_majority_baseline';
            } else {
                $baselineText = 'below_majority_baseline';
            }
        }

        $gapText = 'insufficient_data';
        if ($gap !== null) {
            if ($gap <= 0.05) {
                $gapText = 'low';
            } elseif ($gap <= 0.15) {
                $gapText = 'moderate';
            } else {
                $gapText = 'high';
            }
        }

        $depthText = 'insufficient_data';
        if ($depth !== null) {
            if ($depth <= 4) {
                $depthText = 'compact';
            } elseif ($depth <= 12) {
                $depthText = 'medium';
            } else {
                $depthText = 'complex';
            }
        }

        return [
            'baseline_comparison' => $baselineText,
            'overfitting_gap_level' => $gapText,
            'tree_complexity_level' => $depthText,
        ];
    }

    private function decodeEncodedFeatureName(string $encoded): array
    {
        $display = $encoded;
        $baseFeature = $encoded;
        $category = null;

        if (strpos($encoded, '__') !== false) {
            $parts = explode('__', $encoded, 2);
            $prefix = $parts[0] ?? '';
            $tail = $parts[1] ?? $encoded;

            if ($prefix === 'num') {
                $display = $tail;
                $baseFeature = $tail;

                return [
                    'display_name' => $display,
                    'base_feature' => $baseFeature,
                    'category' => null,
                ];
            }

            if (strpos($tail, '_') !== false) {
                $tailParts = explode('_', $tail);
                $baseFeature = (string)array_shift($tailParts);
                $category = implode('_', $tailParts);

                if ($baseFeature !== '' && $category !== '') {
                    $display = $baseFeature . ' = ' . $category;
                } else {
                    $display = $tail;
                }
            } else {
                $baseFeature = $tail;
                $display = $tail;
            }
        }

        return [
            'display_name' => $display,
            'base_feature' => $baseFeature,
            'category' => $category,
        ];
    }

    private function featureDefinitionsForTraining(array $datasetSummary): array
    {
        $codes = is_array($datasetSummary['selected_feature_codes'] ?? null) ? $datasetSummary['selected_feature_codes'] : [];
        if (empty($codes)) {
            return [];
        }

        $builder = new NotificationFeatureBuilder($this->database);
        $definitions = $builder->describeFeatures($codes);
        foreach ($definitions as &$definition) {
            $labelKey = (string)($definition['label_key'] ?? '');
            $code = (string)($definition['code'] ?? '');
            $translated = $labelKey !== '' ? t('admin', $labelKey) : '';
            $definition['display_name'] = ($translated !== '' && $translated !== $labelKey) ? $translated : $this->humanizeFeatureCode($code);
        }
        unset($definition);

        return $definitions;
    }

    private function featureCatalogMetadataByCode(): array
    {
        $metadata = [];
        $catalog = require CONFIG_PATH . '/ml_feature_groups.php';
        foreach ($catalog as $groupKey => $group) {
            foreach (($group['features'] ?? []) as $feature) {
                $code = (string)($feature['code'] ?? '');
                if ($code === '') {
                    continue;
                }
                $labelKey = (string)($feature['label_key'] ?? '');
                $translated = $labelKey !== '' ? t('admin', $labelKey) : '';
                $metadata[$code] = [
                    'display_name' => ($translated !== '' && $translated !== $labelKey) ? $translated : $this->humanizeFeatureCode($code),
                    'feature_group' => (string)$groupKey,
                ];
            }
        }

        return $metadata;
    }

    private function normalizeFeatureImportanceRows(array $featureImportance, array $metadata): array
    {
        $featureCatalog = $this->featureCatalogMetadataByCode();
        $trainedFeatures = is_array($metadata['trained_feature_list'] ?? null) ? array_values($metadata['trained_feature_list']) : [];

        $rows = [];
        foreach ($featureImportance as $row) {
            if (!is_array($row)) {
                continue;
            }

            if (isset($row['feature_code'])) {
                $featureCode = (string)$row['feature_code'];
                $catalog = $featureCatalog[$featureCode] ?? [];
                $displayName = (string)($row['feature_display_name'] ?? ($catalog['display_name'] ?? $featureCode));
                $rows[] = [
                    'rank' => (int)($row['rank'] ?? 0),
                    'training_feature_order' => (int)($row['training_feature_order'] ?? 0),
                    'feature_code' => $featureCode,
                    'feature_display_name' => $this->normalizeFeatureDisplayName($displayName, $featureCode),
                    'feature_group' => (string)($row['feature_group'] ?? ($catalog['feature_group'] ?? '')),
                    'raw_importance' => (float)($row['raw_importance'] ?? 0),
                    'normalized_percent' => (float)($row['normalized_percent'] ?? 0),
                ];
                continue;
            }

            $encoded = (string)($row['feature'] ?? '');
            if ($encoded === '') {
                continue;
            }
            $decoded = $this->decodeEncodedFeatureName($encoded);
            $featureCode = $this->baseFeatureFromEncodedName($encoded, $trainedFeatures) ?? (string)$decoded['base_feature'];
            $catalog = $featureCatalog[$featureCode] ?? [];
            $rows[] = [
                'rank' => 0,
                'training_feature_order' => array_search($featureCode, $trainedFeatures, true) === false ? 0 : ((int)array_search($featureCode, $trainedFeatures, true) + 1),
                'feature_code' => $featureCode,
                'feature_display_name' => $this->normalizeFeatureDisplayName((string)($catalog['display_name'] ?? $decoded['display_name']), $featureCode),
                'feature_group' => (string)($catalog['feature_group'] ?? ''),
                'raw_importance' => (float)($row['importance'] ?? 0),
                'normalized_percent' => 0.0,
            ];
        }

        if (empty($rows)) {
            return [];
        }

        $total = array_sum(array_map(static fn(array $row): float => (float)$row['raw_importance'], $rows));
        usort($rows, static function (array $a, array $b): int {
            $importanceCompare = ((float)$b['raw_importance']) <=> ((float)$a['raw_importance']);
            if ($importanceCompare !== 0) {
                return $importanceCompare;
            }
            return ((int)$a['training_feature_order']) <=> ((int)$b['training_feature_order']);
        });

        foreach ($rows as $index => &$row) {
            $row['rank'] = $index + 1;
            if ($total > 0 && (float)$row['normalized_percent'] <= 0) {
                $row['normalized_percent'] = ((float)$row['raw_importance'] / $total) * 100.0;
            }
        }
        unset($row);

        return $rows;
    }

    private function normalizeFeatureDisplayName(string $displayName, string $featureCode): string
    {
        if ($displayName === '' || str_starts_with($displayName, 'feature_')) {
            return $this->humanizeFeatureCode($featureCode);
        }

        return $displayName;
    }

    private function humanizeFeatureCode(string $featureCode): string
    {
        return ucwords(str_replace('_', ' ', $featureCode));
    }

    private function baseFeatureFromEncodedName(string $encoded, array $trainedFeatures): ?string
    {
        if (strpos($encoded, '__') === false) {
            return in_array($encoded, $trainedFeatures, true) ? $encoded : null;
        }

        [, $tail] = explode('__', $encoded, 2);
        foreach ($trainedFeatures as $feature) {
            $feature = (string)$feature;
            if ($tail === $feature || str_starts_with($tail, $feature . '_')) {
                return $feature;
            }
        }

        return null;
    }

    private function featureImportanceLeakageWarnings(array $metadata): array
    {
        $trained = is_array($metadata['trained_feature_list'] ?? null) ? array_map('strval', $metadata['trained_feature_list']) : [];
        $unsafe = ['excess_percent', 'excess_weight_kg', 'weight_excess_over_5_flag', 'weight_excess_over_10_flag'];
        $found = array_values(array_intersect($trained, $unsafe));
        if (empty($found)) {
            return [];
        }

        return ['LEAKAGE_UNSAFE_FEATURE_IN_TRAINED_LIST:' . implode('|', $found)];
    }

    private function fetchNotificationForPrediction(int $notificationId): ?array
    {
        $sql = 'SELECT
                    n.id,
                    COALESCE(NULLIF(n.vessel_name, ""), NULLIF(vm.vessel_name, ""), "") AS vessel_name,
                    COALESCE(NULLIF(n.registry_no, ""), NULLIF(vm.registry_id, ""), NULLIF(vm.license_no, ""), "") AS registry_number
                FROM notifications n
                LEFT JOIN vessel_master vm
                    ON vm.id = n.vessel_master_id
                WHERE n.id = :id
                LIMIT 1';

        $stmt = $this->database->prepare($sql);
        $stmt->bindValue(':id', $notificationId, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function deriveClassContract(array $summary): array
    {
        $expectedClasses = ['LOW', 'MEDIUM', 'HIGH'];

        $trainedClasses = [];
        if (is_array($summary['trained_classes'] ?? null) && !empty($summary['trained_classes'])) {
            foreach ($summary['trained_classes'] as $label) {
                $normalized = strtoupper(trim((string)$label));
                if (in_array($normalized, $expectedClasses, true) && !in_array($normalized, $trainedClasses, true)) {
                    $trainedClasses[] = $normalized;
                }
            }
        }

        if (empty($trainedClasses)) {
            $distribution = is_array($summary['label_distribution'] ?? null) ? $summary['label_distribution'] : [];
            foreach ($expectedClasses as $label) {
                if ((int)($distribution[$label] ?? 0) > 0) {
                    $trainedClasses[] = $label;
                }
            }
        }

        $missingClasses = [];
        if (is_array($summary['missing_classes'] ?? null) && !empty($summary['missing_classes'])) {
            foreach ($summary['missing_classes'] as $label) {
                $normalized = strtoupper(trim((string)$label));
                if (in_array($normalized, $expectedClasses, true) && !in_array($normalized, $missingClasses, true)) {
                    $missingClasses[] = $normalized;
                }
            }
        } else {
            foreach ($expectedClasses as $label) {
                if (!in_array($label, $trainedClasses, true)) {
                    $missingClasses[] = $label;
                }
            }
        }

        $modelScope = (string)($summary['model_scope'] ?? '');
        if ($modelScope === '') {
            if (count($trainedClasses) >= 3) {
                $modelScope = 'full_three_class_classification';
            } elseif (count($trainedClasses) === 2) {
                $modelScope = 'binary_effective_classification_not_full_three_class';
            } elseif (count($trainedClasses) === 1) {
                $modelScope = 'single_class_only_not_trainable';
            } else {
                $modelScope = 'no_labeled_classes';
            }
        }

        $canTrainModel = (bool)($summary['can_train_model'] ?? false);
        if (!$canTrainModel) {
            $canTrainModel = count($trainedClasses) >= 2;
        }

        return [
            'trained_classes' => $trainedClasses,
            'missing_classes' => $missingClasses,
            'model_scope' => $modelScope,
            'can_train_model' => $canTrainModel,
        ];
    }

    private function normalizeAlgorithmCode($algorithm): string
    {
        $raw = strtoupper(trim((string)$algorithm));
        if ($raw === '' || $raw === 'DECISIONTREE' || $raw === 'DECISION_TREE' || $raw === 'DECISION TREE' || $raw === 'DECISIONTREECLASSIFIER') {
            return self::ALGO_DECISION_TREE;
        }

        if ($raw === 'RANDOMFOREST' || $raw === 'RANDOM_FOREST' || $raw === 'RANDOM FOREST' || $raw === 'RANDOMFORESTCLASSIFIER') {
            return self::ALGO_RANDOM_FOREST;
        }

        throw new InvalidArgumentException('INVALID_ALGORITHM');
    }

    private function resolveAlgorithmCode(string $algorithmCode, string $algorithmName): string
    {
        if ($algorithmCode !== '') {
            try {
                return $this->normalizeAlgorithmCode($algorithmCode);
            } catch (Throwable $e) {
                // Fallback to algorithm name for legacy records.
            }
        }

        if ($algorithmName !== '') {
            return $this->normalizeAlgorithmCode($algorithmName);
        }

        return self::ALGO_DECISION_TREE;
    }

    private function algorithmSpec(string $algorithmCode): array
    {
        if ($algorithmCode === self::ALGO_RANDOM_FOREST) {
            return [
                'algorithm_code' => self::ALGO_RANDOM_FOREST,
                'algorithm_name' => 'Random Forest',
                'classifier_name' => 'RandomForestClassifier',
                'python_script' => 'random_forest_training.py',
                'worker_script' => 'run_random_forest_worker.php',
                'supports_tree_visualization' => false,
                'supports_decision_path' => false,
            ];
        }

        return [
            'algorithm_code' => self::ALGO_DECISION_TREE,
            'algorithm_name' => 'Decision Tree',
            'classifier_name' => 'DecisionTreeClassifier',
            'python_script' => 'decision_tree_training.py',
            'worker_script' => 'run_decision_tree_worker.php',
            'supports_tree_visualization' => true,
            'supports_decision_path' => true,
        ];
    }

    private function artifactMapForAlgorithm(string $algorithmCode): array
    {
        if ($algorithmCode === self::ALGO_RANDOM_FOREST) {
            return [
                'model' => 'model.joblib',
                'metadata' => 'metadata.json',
                'model_metadata' => 'model_metadata.json',
                'metrics' => 'metrics.json',
                'classification_report' => 'classification_report.json',
                'confusion_matrix' => 'confusion_matrix.json',
                'confusion_matrix_normalized' => 'confusion_matrix_normalized.json',
                'feature_importance_json' => 'feature_importance.json',
                'feature_importance_csv' => 'feature_importance.csv',
                'feature_importance_encoded_json' => 'feature_importance_encoded.json',
                'training_log' => 'training_log.txt',
                'python_versions' => 'python_versions.json',
                'requirements_versions' => 'requirements_versions.json',
                'checksums' => 'checksums.json',
            ];
        }

        return [
            'model' => 'model.joblib',
            'model_metadata' => 'model_metadata.json',
            'metrics' => 'metrics.json',
            'classification_report' => 'classification_report.json',
            'confusion_matrix' => 'confusion_matrix.json',
            'confusion_matrix_normalized' => 'confusion_matrix_normalized.json',
            'feature_importance_json' => 'feature_importance.json',
            'feature_importance_csv' => 'feature_importance.csv',
            'feature_importance_encoded_json' => 'feature_importance_encoded.json',
            'decision_tree_rules' => 'decision_tree_rules.txt',
            'decision_tree_image' => 'decision_tree.png',
            'decision_tree_image_svg' => 'decision_tree.svg',
            'decision_tree_image_simplified' => 'decision_tree_simplified.png',
            'training_log' => 'training_log.txt',
            'requirements_versions' => 'requirements_versions.json',
            'checksums' => 'checksums.json',
        ];
    }

    private function allowedArtifactsForAlgorithm(string $algorithmCode): array
    {
        return array_values(array_unique(array_values($this->artifactMapForAlgorithm($algorithmCode))));
    }
}
