<?php

declare(strict_types=1);

class MLModelRegistryService
{
    private PDO $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
        $this->ensureMlModelsColumns();
    }

    public function listModelRegistryRows(int $limit = 200): array
    {
        $limit = max(1, min(500, $limit));
        $activeRunId = $this->getActiveModelRunId();

        $sql = 'SELECT * FROM ml_model_runs WHERE status IN (:ready, :ready_warning) ORDER BY created_at DESC, id DESC LIMIT ' . (int)$limit;
        $stmt = $this->database->prepare($sql);
        $stmt->execute([
            ':ready' => 'READY',
            ':ready_warning' => 'READY_WITH_WARNING',
        ]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $results = [];

        foreach ($rows as $row) {
            $modelRunId = (string)($row['model_run_id'] ?? '');
            if ($modelRunId === '') {
                continue;
            }

            $metrics = json_decode((string)($row['metrics_json'] ?? '{}'), true);
            if (!is_array($metrics)) {
                $metrics = [];
            }

            $trainedClasses = json_decode((string)($row['trained_classes_json'] ?? '[]'), true);
            if (!is_array($trainedClasses)) {
                $trainedClasses = [];
            }

            $missingClasses = json_decode((string)($row['missing_classes_json'] ?? '[]'), true);
            if (!is_array($missingClasses)) {
                $missingClasses = [];
            }

            $artifactPath = (string)($row['artifact_path'] ?? '');
            $modelPath = $artifactPath !== '' ? ($artifactPath . DIRECTORY_SEPARATOR . 'model.joblib') : '';
            $modelExists = $modelPath !== '' && is_file($modelPath);
            $modelSizeBytes = $modelExists ? (int)filesize($modelPath) : null;

            $modelMetadata = $this->readArtifactJson($artifactPath, 'model_metadata.json');
            if (empty($modelMetadata)) {
                $modelMetadata = $this->readArtifactJson($artifactPath, 'metadata.json');
            }

            $algorithm = (string)($row['algorithm'] ?? '');
            $algorithmCode = $this->normalizeAlgorithmCode((string)($modelMetadata['algorithm_code'] ?? ''), $algorithm);

            if ($algorithmCode === 'ARTIFICIAL_NEURAL_NETWORK') {
                continue;
            }

            $warnings = (array)($modelMetadata['warnings'] ?? []);
            $canActivate = $this->canActivate($row, $modelMetadata, $modelExists);

            $results[] = [
                'model_run_id' => $modelRunId,
                'model_code' => (string)($row['model_run_id'] ?? ''),
                'model_name' => $algorithmCode === 'RANDOM_FOREST' ? 'Random Forest Risk Model' : 'Decision Tree Risk Model',
                'algorithm' => $algorithm,
                'algorithm_code' => $algorithmCode,
                'version' => $this->deriveVersion($row, $modelMetadata),
                'feature_count' => (int)($modelMetadata['encoded_feature_count'] ?? 0),
                'training_status' => (string)($row['status'] ?? ''),
                'accuracy' => $metrics['accuracy'] ?? null,
                'f1_score' => $metrics['macro_f1'] ?? null,
                'is_active' => ($activeRunId !== null && hash_equals($activeRunId, $modelRunId)) ? 1 : 0,
                'artifact_model_exists' => $modelExists,
                'model_size_bytes' => $modelSizeBytes,
                'trained_classes' => $trainedClasses,
                'missing_classes' => $missingClasses,
                'warnings' => $warnings,
                'can_activate' => $canActivate,
                'dataset_run_id' => (string)($row['dataset_run_id'] ?? ''),
                'artifact_path' => $artifactPath,
                'metrics' => $metrics,
            ];
        }

        return $results;
    }

    public function getActiveModelSummary(): ?array
    {
        $sql = 'SELECT * FROM ml_models WHERE is_active = 1 ORDER BY COALESCE(activated_at, trained_at, created_at) DESC, id DESC LIMIT 1';
        $row = $this->database->query($sql)->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $trained = json_decode((string)($row['trained_classes_json'] ?? '[]'), true);
        if (!is_array($trained)) {
            $trained = [];
        }

        $warnings = json_decode((string)($row['warnings_json'] ?? '[]'), true);
        if (!is_array($warnings)) {
            $warnings = [];
        }

        return [
            'model_run_id' => (string)($row['model_run_id'] ?? ''),
            'algorithm' => (string)($row['algorithm'] ?? ''),
            'algorithm_code' => (string)($row['algorithm_code'] ?? ''),
            'version' => (string)($row['version'] ?? ''),
            'activated_at' => (string)($row['activated_at'] ?? ''),
            'activated_by' => (int)($row['activated_by'] ?? 0),
            'trained_classes' => $trained,
            'warnings' => $warnings,
            'model_scope' => (string)($row['model_scope'] ?? ''),
        ];
    }

    public function activateModelRun(string $modelRunId, int $userId): array
    {
        if (!preg_match('/\AMR-\d{8}-\d{6}-[A-F0-9]{4,8}\z/', $modelRunId)) {
            throw new InvalidArgumentException('MODEL_RUN_ID_INVALID');
        }

        $this->audit('MODEL_ACTIVATION_REQUESTED', $modelRunId, [
            'model_run_id' => $modelRunId,
            'requested_by' => $userId,
        ]);

        $run = $this->getRunRecord($modelRunId);
        if ($run === null) {
            throw new RuntimeException('MODEL_RUN_NOT_FOUND');
        }

        $status = (string)($run['status'] ?? '');
        if (!in_array($status, ['READY', 'READY_WITH_WARNING'], true)) {
            throw new RuntimeException('MODEL_NOT_READY_FOR_ACTIVATION');
        }

        $artifactPath = (string)($run['artifact_path'] ?? '');
        $modelPath = $artifactPath . DIRECTORY_SEPARATOR . 'model.joblib';
        if (!is_file($modelPath)) {
            throw new RuntimeException('MODEL_ARTIFACT_MISSING');
        }

        $metadata = $this->readArtifactJson($artifactPath, 'model_metadata.json');
        if (empty($metadata)) {
            $metadata = $this->readArtifactJson($artifactPath, 'metadata.json');
        }

        if (empty($metadata)) {
            throw new RuntimeException('MODEL_METADATA_MISSING');
        }

        $checksums = $this->readArtifactJson($artifactPath, 'checksums.json');
        if (empty($checksums) || !isset($checksums['model.joblib'])) {
            throw new RuntimeException('MODEL_CHECKSUM_MISSING');
        }

        $actualChecksum = hash_file('sha256', $modelPath);
        if ($actualChecksum === false || !hash_equals((string)$checksums['model.joblib'], (string)$actualChecksum)) {
            throw new RuntimeException('MODEL_CHECKSUM_MISMATCH');
        }

        $trainedClasses = json_decode((string)($run['trained_classes_json'] ?? '[]'), true);
        if (!is_array($trainedClasses)) {
            $trainedClasses = [];
        }

        if (count($trainedClasses) < 2) {
            throw new RuntimeException('MODEL_CLASS_CONTRACT_INVALID');
        }

        $manifestPath = $artifactPath . DIRECTORY_SEPARATOR . 'run_manifest.json';
        $manifest = is_file($manifestPath) ? (json_decode((string)file_get_contents($manifestPath), true) ?: []) : [];
        $trainingContract = is_array($manifest['training_contract'] ?? null) ? $manifest['training_contract'] : [];
        if (array_key_exists('can_train_model', $trainingContract) && $trainingContract['can_train_model'] !== true) {
            throw new RuntimeException('MODEL_CONTRACT_INVALID');
        }

        $metrics = json_decode((string)($run['metrics_json'] ?? '{}'), true);
        if (!is_array($metrics)) {
            $metrics = [];
        }

        $algorithm = (string)($run['algorithm'] ?? '');
        $algorithmCode = $this->normalizeAlgorithmCode((string)($metadata['algorithm_code'] ?? ''), $algorithm);
        $missingClasses = json_decode((string)($run['missing_classes_json'] ?? '[]'), true);
        if (!is_array($missingClasses)) {
            $missingClasses = [];
        }

        $warnings = (array)($metadata['warnings'] ?? []);
        $version = $this->deriveVersion($run, $metadata);
        $previousActive = $this->getActiveModelSummary();

        try {
            $this->database->beginTransaction();

            $deactivateSql = 'UPDATE ml_models SET is_active = 0, model_status = :inactive_status, deactivated_at = NOW() WHERE is_active = 1';
            $deactivateStmt = $this->database->prepare($deactivateSql);
            $deactivateStmt->execute([':inactive_status' => 'INACTIVE']);

            $existing = $this->getModelRowByRunId($modelRunId);

            $payload = [
                ':model_code' => $this->deriveModelCode($algorithmCode, $modelRunId),
                ':model_name' => $algorithmCode === 'RANDOM_FOREST' ? 'Random Forest Risk Model' : 'Decision Tree Risk Model',
                ':algorithm' => $algorithm,
                ':algorithm_code' => $algorithmCode,
                ':version' => $version,
                ':feature_count' => (int)($metadata['encoded_feature_count'] ?? 0),
                ':output_classes' => 'LOW,MEDIUM,HIGH',
                ':model_status' => 'ACTIVE',
                ':training_status' => $status,
                ':training_dataset' => (string)($run['dataset_run_id'] ?? ''),
                ':accuracy' => isset($metrics['accuracy']) ? round(((float)$metrics['accuracy']) * 100, 2) : null,
                ':precision_score' => isset($metrics['macro_precision']) ? round(((float)$metrics['macro_precision']) * 100, 2) : null,
                ':recall_score' => isset($metrics['macro_recall']) ? round(((float)$metrics['macro_recall']) * 100, 2) : null,
                ':f1_score' => isset($metrics['macro_f1']) ? round(((float)$metrics['macro_f1']) * 100, 2) : null,
                ':model_file' => 'model.joblib',
                ':is_active' => 1,
                ':trained_at' => $this->safeDateTime((string)($run['completed_at'] ?? '')),
                ':model_run_id' => $modelRunId,
                ':dataset_run_id' => (string)($run['dataset_run_id'] ?? ''),
                ':artifact_path' => $artifactPath,
                ':trained_classes_json' => json_encode($trainedClasses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':missing_classes_json' => json_encode($missingClasses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':warnings_json' => json_encode($warnings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':metrics_json' => json_encode($metrics, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':contract_json' => json_encode($trainingContract, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':model_scope' => (string)($run['model_scope'] ?? ''),
                ':activated_by' => $userId,
                ':previous_active_model_run_id' => (string)($previousActive['model_run_id'] ?? ''),
            ];

            if ($existing === null) {
                $insertSql = 'INSERT INTO ml_models (
                    model_code, model_name, algorithm, algorithm_code, version, feature_count, output_classes,
                    model_status, training_status, training_dataset, accuracy, precision_score, recall_score, f1_score,
                    model_file, is_active, trained_at, created_at, model_run_id, dataset_run_id, artifact_path,
                    trained_classes_json, missing_classes_json, warnings_json, metrics_json, contract_json,
                    model_scope, activated_by, activated_at, previous_active_model_run_id
                ) VALUES (
                    :model_code, :model_name, :algorithm, :algorithm_code, :version, :feature_count, :output_classes,
                    :model_status, :training_status, :training_dataset, :accuracy, :precision_score, :recall_score, :f1_score,
                    :model_file, :is_active, :trained_at, NOW(), :model_run_id, :dataset_run_id, :artifact_path,
                    :trained_classes_json, :missing_classes_json, :warnings_json, :metrics_json, :contract_json,
                    :model_scope, :activated_by, NOW(), :previous_active_model_run_id
                )';

                $stmt = $this->database->prepare($insertSql);
                $stmt->execute($payload);
            } else {
                $payload[':id'] = (int)$existing['id'];
                $updateSql = 'UPDATE ml_models SET
                    model_code = :model_code,
                    model_name = :model_name,
                    algorithm = :algorithm,
                    algorithm_code = :algorithm_code,
                    version = :version,
                    feature_count = :feature_count,
                    output_classes = :output_classes,
                    model_status = :model_status,
                    training_status = :training_status,
                    training_dataset = :training_dataset,
                    accuracy = :accuracy,
                    precision_score = :precision_score,
                    recall_score = :recall_score,
                    f1_score = :f1_score,
                    model_file = :model_file,
                    is_active = :is_active,
                    trained_at = :trained_at,
                    model_run_id = :model_run_id,
                    dataset_run_id = :dataset_run_id,
                    artifact_path = :artifact_path,
                    trained_classes_json = :trained_classes_json,
                    missing_classes_json = :missing_classes_json,
                    warnings_json = :warnings_json,
                    metrics_json = :metrics_json,
                    contract_json = :contract_json,
                    model_scope = :model_scope,
                    activated_by = :activated_by,
                    activated_at = NOW(),
                    previous_active_model_run_id = :previous_active_model_run_id,
                    deactivated_at = NULL
                WHERE id = :id';

                $stmt = $this->database->prepare($updateSql);
                $stmt->execute($payload);
            }

            $this->database->commit();
        } catch (Throwable $e) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            $this->audit('MODEL_ACTIVATION_FAILED', $modelRunId, [
                'model_run_id' => $modelRunId,
                'requested_by' => $userId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        if (!empty($previousActive['model_run_id'])) {
            $this->audit('MODEL_DEACTIVATED', (string)$previousActive['model_run_id'], [
                'previous_active_model_run_id' => (string)$previousActive['model_run_id'],
                'deactivated_by' => $userId,
                'activated_model_run_id' => $modelRunId,
            ]);
        }

        $this->audit('MODEL_ACTIVATED', $modelRunId, [
            'model_run_id' => $modelRunId,
            'algorithm' => $algorithm,
            'algorithm_code' => $algorithmCode,
            'version' => $version,
            'activated_by' => $userId,
            'dataset_run_id' => (string)($run['dataset_run_id'] ?? ''),
            'trained_classes' => $trainedClasses,
            'missing_classes' => $missingClasses,
            'warnings' => $warnings,
            'previous_active_model_run_id' => (string)($previousActive['model_run_id'] ?? ''),
        ]);

        return [
            'model_run_id' => $modelRunId,
            'algorithm' => $algorithm,
            'algorithm_code' => $algorithmCode,
            'version' => $version,
            'trained_classes' => $trainedClasses,
            'missing_classes' => $missingClasses,
            'warnings' => $warnings,
            'previous_active_model_run_id' => (string)($previousActive['model_run_id'] ?? ''),
        ];
    }

    private function canActivate(array $run, array $metadata, bool $modelExists): bool
    {
        $status = (string)($run['status'] ?? '');
        if (!in_array($status, ['READY', 'READY_WITH_WARNING'], true)) {
            return false;
        }

        if (!$modelExists) {
            return false;
        }

        $trainedClasses = json_decode((string)($run['trained_classes_json'] ?? '[]'), true);
        if (!is_array($trainedClasses) || count($trainedClasses) < 2) {
            return false;
        }

        $checksums = $this->readArtifactJson((string)($run['artifact_path'] ?? ''), 'checksums.json');
        if (empty($checksums['model.joblib'])) {
            return false;
        }

        return true;
    }

    private function deriveVersion(array $run, array $metadata): string
    {
        $createdAt = (string)($run['created_at'] ?? '');
        $version = 'v1';
        if ($createdAt !== '') {
            $ts = strtotime($createdAt);
            if ($ts !== false) {
                $version = 'v' . gmdate('YmdHis', $ts);
            }
        }

        if (!empty($metadata['algorithm_version'])) {
            return $version . '-sk' . preg_replace('/[^0-9\.]/', '', (string)$metadata['algorithm_version']);
        }

        return $version;
    }

    private function deriveModelCode(string $algorithmCode, string $modelRunId): string
    {
        $prefix = $algorithmCode === 'RANDOM_FOREST' ? 'RF' : 'DT';
        return $prefix . '-' . substr(str_replace('MR-', '', $modelRunId), 0, 24);
    }

    private function safeDateTime(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }

        return gmdate('Y-m-d H:i:s', $ts);
    }

    private function getRunRecord(string $modelRunId): ?array
    {
        $sql = 'SELECT * FROM ml_model_runs WHERE model_run_id = :model_run_id ORDER BY id DESC LIMIT 1';
        $stmt = $this->database->prepare($sql);
        $stmt->execute([':model_run_id' => $modelRunId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function getModelRowByRunId(string $modelRunId): ?array
    {
        $sql = 'SELECT * FROM ml_models WHERE model_run_id = :model_run_id ORDER BY id DESC LIMIT 1';
        $stmt = $this->database->prepare($sql);
        $stmt->execute([':model_run_id' => $modelRunId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    private function getActiveModelRunId(): ?string
    {
        $sql = 'SELECT model_run_id FROM ml_models WHERE is_active = 1 ORDER BY COALESCE(activated_at, trained_at, created_at) DESC, id DESC LIMIT 1';
        $row = $this->database->query($sql)->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $modelRunId = trim((string)($row['model_run_id'] ?? ''));
        return $modelRunId !== '' ? $modelRunId : null;
    }

    private function readArtifactJson(string $artifactPath, string $fileName): array
    {
        if ($artifactPath === '') {
            return [];
        }

        $path = $artifactPath . DIRECTORY_SEPARATOR . $fileName;
        if (!is_file($path)) {
            return [];
        }

        $decoded = json_decode((string)file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function normalizeAlgorithmCode(string $algorithmCode, string $algorithmName): string
    {
        $code = strtoupper(trim($algorithmCode));
        if ($code === 'DECISION_TREE' || $code === 'RANDOM_FOREST') {
            return $code;
        }

        $name = strtoupper(trim($algorithmName));
        if ($name === 'DECISIONTREECLASSIFIER' || $name === 'DECISION TREE') {
            return 'DECISION_TREE';
        }

        if ($name === 'RANDOMFORESTCLASSIFIER' || $name === 'RANDOM FOREST') {
            return 'RANDOM_FOREST';
        }

        if ($name === 'ARTIFICIAL NEURAL NETWORK') {
            return 'ARTIFICIAL_NEURAL_NETWORK';
        }

        return 'DECISION_TREE';
    }

    private function ensureMlModelsColumns(): void
    {
        $columns = $this->database->query('SHOW COLUMNS FROM ml_models')->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $existing = [];
        foreach ($columns as $col) {
            $field = (string)($col['Field'] ?? '');
            if ($field !== '') {
                $existing[$field] = true;
            }
        }

        $addIfMissing = [
            'algorithm_code' => 'ALTER TABLE ml_models ADD COLUMN algorithm_code VARCHAR(64) NULL',
            'model_run_id' => 'ALTER TABLE ml_models ADD COLUMN model_run_id VARCHAR(64) NULL',
            'dataset_run_id' => 'ALTER TABLE ml_models ADD COLUMN dataset_run_id VARCHAR(64) NULL',
            'artifact_path' => 'ALTER TABLE ml_models ADD COLUMN artifact_path TEXT NULL',
            'trained_classes_json' => 'ALTER TABLE ml_models ADD COLUMN trained_classes_json LONGTEXT NULL',
            'missing_classes_json' => 'ALTER TABLE ml_models ADD COLUMN missing_classes_json LONGTEXT NULL',
            'warnings_json' => 'ALTER TABLE ml_models ADD COLUMN warnings_json LONGTEXT NULL',
            'metrics_json' => 'ALTER TABLE ml_models ADD COLUMN metrics_json LONGTEXT NULL',
            'contract_json' => 'ALTER TABLE ml_models ADD COLUMN contract_json LONGTEXT NULL',
            'model_scope' => 'ALTER TABLE ml_models ADD COLUMN model_scope VARCHAR(128) NULL',
            'activated_by' => 'ALTER TABLE ml_models ADD COLUMN activated_by INT NULL',
            'activated_at' => 'ALTER TABLE ml_models ADD COLUMN activated_at DATETIME NULL',
            'deactivated_at' => 'ALTER TABLE ml_models ADD COLUMN deactivated_at DATETIME NULL',
            'previous_active_model_run_id' => 'ALTER TABLE ml_models ADD COLUMN previous_active_model_run_id VARCHAR(64) NULL',
        ];

        foreach ($addIfMissing as $name => $sql) {
            if (!isset($existing[$name])) {
                $this->database->exec($sql);
            }
        }
    }

    private function audit(string $action, string $recordId, array $payload): void
    {
        if (!function_exists('audit_log')) {
            return;
        }

        $payload['model_run_id'] = $recordId;
        $description = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($description === false) {
            $description = 'model_run_id=' . $recordId;
        }

        if (!audit_log($action, 'ml_models', null, $description)) {
            throw new RuntimeException('ML_AUDIT_WRITE_FAILED');
        }
    }
}
