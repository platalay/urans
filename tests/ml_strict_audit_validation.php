<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/private/config/config.php';
if (APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('ML strict regression requires local development.');
}

$sourceRoot = dirname(__DIR__);
define('PRIVATE_PATH', $sourceRoot . '/private');
define('CONFIG_PATH', $sourceRoot . '/private/config');
define('DATABASE_PATH', $sourceRoot . '/private/database');
date_default_timezone_set('Asia/Bangkok');
require_once $sourceRoot . '/private/helpers/functions.php';
require_once $sourceRoot . '/private/helpers/language.php';
require_once $sourceRoot . '/private/helpers/audit_helper.php';
require_once DATABASE_PATH . '/ActiveRecord.php';
require_once $sourceRoot . '/private/models/Auditlog.php';
spl_autoload_register(static function (string $class) use ($sourceRoot): void {
    if (preg_match('/\A\w+\z/', $class)) {
        $path = $sourceRoot . '/private/classes/' . $class . '.php';
        if (is_file($path)) { require_once $path; }
    }
});

function strict_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

function strict_connection(string $name): PDO
{
    strict_assert((bool)preg_match('/\Aurans_test_ml_strict_[a-f0-9]{12}\z/', $name), 'Unsafe test database name.');
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $mode = (string)$db->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $modes = array_filter(explode(',', $mode));
    if (!in_array('STRICT_TRANS_TABLES', $modes, true)) { $modes[] = 'STRICT_TRANS_TABLES'; }
    $db->exec('SET SESSION sql_mode = ' . $db->quote(implode(',', $modes)));
    $db->exec("SET time_zone = '+07:00'");
    strict_assert($db->query('SELECT DATABASE()')->fetchColumn() === $name, 'Database is not isolated.');
    return $db;
}

function strict_set_paths(string $name): void
{
    define('PROJECT_PATH', sys_get_temp_dir() . DIRECTORY_SEPARATOR . $name);
    define('STORAGE_PATH', PROJECT_PATH . DIRECTORY_SEPARATOR . 'storage');
}

if (($argv[1] ?? '') === '--worker') {
    $name = (string)getenv('URANS_ML_STRICT_TEST_DB');
    strict_set_paths($name);
    $db = strict_connection($name);
    ActiveRecord::set_database($db);
    $runId = (string)($argv[2] ?? '');
    strict_assert((bool)preg_match('/\AMR-\d{8}-\d{6}-[A-F0-9]{4,8}\z/', $runId), 'Invalid worker run ID.');
    $service = new DecisionTreeTrainingService($db);
    $service->runModelWorker($runId);
    $marker = STORAGE_PATH . '/ml/models/' . $runId . '/strict_worker_done.json';
    strict_assert(file_put_contents($marker, json_encode([
        'mode' => $db->query('SELECT @@SESSION.sql_mode')->fetchColumn(),
    ], JSON_THROW_ON_ERROR)) !== false, 'Worker marker write failed.');
    exit(0);
}

class StrictSyntheticFeatures extends NotificationFeatureBuilder
{
    public function build(int $notificationId, array $selectedFeatures): array
    {
        return [
            'notification_id' => $notificationId, 'vessel_master_id' => null,
            'assessment_datetime' => '2026-01-01 12:00:00',
            'features' => ['activity_type' => 'TRANSSHIPMENT', 'cc_count' => $notificationId % 3],
            'metadata' => ['warnings' => []],
        ];
    }
}

class StrictSyntheticLabels extends RuleBasedRiskLabelBuilder
{
    public function build(int $notificationId, ?array $labelRules = null, ?string $missingWeightPolicy = null, ?string $ambiguousWeightPolicy = null): array
    {
        return [
            'label_value' => ['LOW', 'MEDIUM', 'HIGH'][$notificationId % 3],
            'raw_label_source_value' => [4, 7, 12][$notificationId % 3],
            'normalized_source_value' => [4, 7, 12][$notificationId % 3],
            'matched_rule' => 'SYNTHETIC', 'source_bucket' => 'CONTROL_WEIGHT',
            'label_source_found' => true, 'rule_reasons' => [],
        ];
    }
}

function strict_check_audit(PDO $db, string $action, string $table, string $key, string $runId): void
{
    $stmt = $db->prepare('SELECT record_id, description FROM audit_logs WHERE action = ? AND target_table = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$action, $table]);
    $row = $stmt->fetch();
    strict_assert(is_array($row) && $row['record_id'] === null, $action . ': record_id must be SQL NULL, not 0.');
    $payload = json_decode($row['description'], true, 512, JSON_THROW_ON_ERROR);
    strict_assert(($payload[$key] ?? null) === $runId, $action . ': complete run reference lost.');
}

$name = 'urans_test_ml_strict_' . bin2hex(random_bytes(6));
strict_set_paths($name);
$admin = new PDO('mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$globalBefore = $admin->query('SELECT @@GLOBAL.sql_mode')->fetchColumn();
$sessionBefore = $admin->query('SELECT @@SESSION.sql_mode')->fetchColumn();
$oldTestDb = getenv('URANS_ML_STRICT_TEST_DB');
$oldBytecode = getenv('PYTHONDONTWRITEBYTECODE');
$oldMpl = getenv('MPLCONFIGDIR');
$created = false;
$workers = [];
try {
    $admin->exec('CREATE DATABASE `' . $name . '`');
    $created = true;
    $db = strict_connection($name);
    ActiveRecord::set_database($db);
    foreach (['audit_logs', 'notifications', 'vessel_master', 'ml_model_runs', 'ml_models'] as $table) {
        $db->exec('CREATE TABLE `' . $table . '` LIKE `' . DB_NAME . '`.`' . $table . '`');
    }
    $recordColumn = $db->query("SHOW COLUMNS FROM audit_logs LIKE 'record_id'")->fetch();
    strict_assert(str_starts_with($recordColumn['Type'], 'int') && $recordColumn['Null'] === 'YES', 'Expected nullable INT audit reference.');
    try {
        audit_log('STRICT_REPRODUCTION', 'ml_dataset_runs', 'DS-20261130-062532-83D9', '{}');
        throw new RuntimeException('Original bug was not reproduced under strict mode.');
    } catch (PDOException $exception) {
        strict_assert(($exception->errorInfo[1] ?? null) === 1366, 'Expected MySQL error 1366.');
        echo "PASS: original string-to-INT audit insert reproduces 1366\n";
    }

    mkdir(PROJECT_PATH . '/private/python', 0775, true);
    mkdir(PROJECT_PATH . '/private/config', 0775, true);
    mkdir(PROJECT_PATH . '/temp', 0775, true);
    foreach (['ml_label_definitions.php', 'ml_rule_definitions.php'] as $config) {
        strict_assert(copy(CONFIG_PATH . '/' . $config, PROJECT_PATH . '/private/config/' . $config), 'Definition fixture copy failed.');
    }
    putenv('URANS_ML_STRICT_TEST_DB=' . $name);
    putenv('PYTHONDONTWRITEBYTECODE=1');
    putenv('MPLCONFIGDIR=' . PROJECT_PATH . '/mpl-cache');
    foreach (['decision_tree', 'random_forest'] as $algorithm) {
        strict_assert(copy($sourceRoot . '/private/python/' . $algorithm . '_training.py',
            PROJECT_PATH . '/private/python/' . $algorithm . '_training.py'), 'Python fixture copy failed.');
        $wrapper = "<?php\n\$argv = [__FILE__, '--worker', \$argv[1] ?? ''];\nrequire " . var_export(__FILE__, true) . ";\n";
        strict_assert(file_put_contents(PROJECT_PATH . '/temp/run_' . $algorithm . '_worker.php', $wrapper) !== false, 'Worker fixture write failed.');
    }

    (new MLDefinitionRegistryBootstrap($db))->seedCurrentBaseline();
    $insert = $db->prepare('INSERT INTO notifications (vessel_name, notification_date, notification_time, activity_type) VALUES (?, ?, ?, ?)');
    for ($i = 0; $i < 90; $i++) {
        $insert->execute(['Synthetic vessel ' . $i, '2026-01-01', '12:00:00', 'TRANSSHIPMENT']);
    }
    $datasets = new MLDatasetPackageService($db, new StrictSyntheticFeatures($db), new StrictSyntheticLabels($db));
    $criteria = [
        'date_from' => '2026-01-01', 'date_to' => '2026-01-01',
        'selected_feature_codes' => ['activity_type', 'cc_count'],
        'activity_types' => ['TRANSSHIPMENT'],
    ];
    $createdRun = $datasets->createRun($criteria, 0);
    $datasetId = $createdRun['summary']['dataset_run_id'];
    strict_check_audit($db, 'ML_DATASET_PREPARE_START', 'ml_dataset_runs', 'dataset_run_id', $datasetId);
    $datasets->processDay($datasetId, '2026-01-01');
    $prepared = $datasets->finalizeRun($datasetId);
    strict_assert($prepared['summary']['status'] === 'READY' && $prepared['summary']['rows_built'] === 90, 'Prepare Dataset failed.');
    strict_check_audit($db, 'ML_DATASET_PREPARE_COMPLETE', 'ml_dataset_runs', 'dataset_run_id', $datasetId);
    echo "PASS: Prepare Dataset READY, 90 synthetic rows, full audit reference\n";

    $training = new DecisionTreeTrainingService($db, $datasets);
    foreach (['DECISION_TREE', 'RANDOM_FOREST'] as $algorithm) {
        $service = $algorithm === 'RANDOM_FOREST' ? new RandomForestTrainingService($db, $datasets) : $training;
        $started = $service->createAndStart(['dataset_run_id' => $datasetId, 'algorithm' => $algorithm, 'n_estimators' => 10], 0);
        $modelId = $started['summary']['model_run_id'];
        $workers[] = $modelId;
        strict_check_audit($db, 'MODEL_TRAIN_STARTED', 'ml_model_runs', 'model_run_id', $modelId);
        $marker = STORAGE_PATH . '/ml/models/' . $modelId . '/strict_worker_done.json';
        $deadline = time() + 120;
        while (!is_file($marker) && time() < $deadline) { usleep(200000); }
        strict_assert(is_file($marker), 'Worker timeout: ' . $modelId);
        $worker = json_decode((string)file_get_contents($marker), true, 512, JSON_THROW_ON_ERROR);
        strict_assert(in_array('STRICT_TRANS_TABLES', explode(',', $worker['mode']), true), 'Worker is not in strict mode.');
        $summary = $service->getModelRunStatus($modelId)['summary'];
        strict_assert(in_array($summary['status'], ['READY', 'READY_WITH_WARNING'], true), $algorithm . ' failed: ' . json_encode($summary));
        strict_assert($summary['dataset_run_id'] === $datasetId, 'Model dataset reference lost.');
        strict_check_audit($db, 'MODEL_TRAIN_COMPLETED', 'ml_model_runs', 'model_run_id', $modelId);
        $completedPayload = json_decode((string)$db->query("SELECT description FROM audit_logs WHERE action = 'MODEL_TRAIN_COMPLETED' ORDER BY id DESC LIMIT 1")->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
        strict_assert($completedPayload['dataset_run_id'] === $datasetId && $completedPayload['algorithm_code'] === $algorithm, 'Training audit context lost.');
        $explain = $service->explainPrediction($modelId, ['activity_type' => 'TRANSSHIPMENT', 'cc_count' => 1]);
        strict_assert(($explain['success'] ?? false) === true, 'Prediction failed.');
        $registry = new MLModelRegistryService($db);
        $registry->activateModelRun($modelId, 0);
        strict_check_audit($db, 'MODEL_ACTIVATION_REQUESTED', 'ml_models', 'model_run_id', $modelId);
        strict_check_audit($db, 'MODEL_ACTIVATED', 'ml_models', 'model_run_id', $modelId);
        $stored = $db->query('SELECT model_run_id, dataset_run_id FROM ml_models WHERE is_active = 1')->fetch();
        strict_assert($stored['model_run_id'] === $modelId && $stored['dataset_run_id'] === $datasetId, 'Registry references changed.');
        if (count($workers) === 2) {
            strict_check_audit($db, 'MODEL_DEACTIVATED', 'ml_models', 'model_run_id', $workers[0]);
        }
        echo 'PASS: ' . $algorithm . " worker STRICT_TRANS_TABLES, train, explain, activation and run references\n";
    }

    // Cover audit events whose payloads do not necessarily include the current run ID.
    $audit = new ReflectionMethod(MLDatasetPackageService::class, 'audit');
    $audit->invoke($datasets, 'ML_DATASET_PREPARE_FAIL', $datasetId, ['error' => 'SYNTHETIC_FAILURE']);
    strict_check_audit($db, 'ML_DATASET_PREPARE_FAIL', 'ml_dataset_runs', 'dataset_run_id', $datasetId);
    $audit = new ReflectionMethod(DecisionTreeTrainingService::class, 'audit');
    foreach (['MODEL_TRAIN_FAILED', 'MODEL_ARTIFACT_DOWNLOADED', 'MODEL_RESULT_VIEWED', 'MODEL_PREDICTION_REQUESTED', 'MODEL_PREDICTION_COMPLETED', 'MODEL_PREDICTION_FAILED'] as $action) {
        $audit->invoke($training, $action, $workers[1], ['dataset_run_id' => $datasetId]);
        strict_check_audit($db, $action, 'ml_model_runs', 'model_run_id', $workers[1]);
    }
    (new ReflectionMethod(MLModelRegistryService::class, 'audit'))->invoke($registry, 'MODEL_ACTIVATION_FAILED', $workers[1], ['error' => 'SYNTHETIC_FAILURE']);
    strict_check_audit($db, 'MODEL_ACTIVATION_FAILED', 'ml_models', 'model_run_id', $workers[1]);
    strict_assert((int)$db->query('SELECT COUNT(*) FROM audit_logs WHERE record_id = 0 OR record_id IS NOT NULL')->fetchColumn() === 0, 'ML audit coerced reference to a number.');
    echo "PASS: all ML audit event paths retain string references, no numeric 0\n";
    strict_assert(audit_log('NUMERIC_REFERENCE_REGRESSION', 'notifications', 42, 'Synthetic numeric reference'), 'Numeric audit failed.');
    strict_assert((int)$db->query("SELECT record_id FROM audit_logs WHERE action = 'NUMERIC_REFERENCE_REGRESSION'")->fetchColumn() === 42, 'Numeric audit references changed.');
    echo "PASS: existing numeric audit reference behavior unchanged\n";
    strict_assert($admin->query('SELECT @@GLOBAL.sql_mode')->fetchColumn() === $globalBefore, 'Global SQL mode changed.');
    strict_assert($admin->query('SELECT @@SESSION.sql_mode')->fetchColumn() === $sessionBefore, 'Other session SQL mode changed.');
    echo 'PASS: global and independent session SQL modes unchanged; test mode=' . $db->query('SELECT @@SESSION.sql_mode')->fetchColumn() . PHP_EOL;
} finally {
    $allWorkersDone = true;
    foreach ($workers as $modelId) {
        if (!is_file(STORAGE_PATH . '/ml/models/' . $modelId . '/strict_worker_done.json')) { $allWorkersDone = false; }
    }
    if ($allWorkersDone) {
        if ($created) { $admin->exec('DROP DATABASE `' . $name . '`'); }
        if (is_dir(PROJECT_PATH)) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PROJECT_PATH, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                strict_assert(!$file->isLink(), 'Refusing to clean a symlink.');
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir(PROJECT_PATH);
        }
        echo "CLEANUP: isolated database and synthetic storage removed\n";
    } else {
        throw new RuntimeException('Incomplete worker: test database/storage retained for safe investigation: ' . $name);
    }
    foreach (['URANS_ML_STRICT_TEST_DB' => $oldTestDb, 'PYTHONDONTWRITEBYTECODE' => $oldBytecode, 'MPLCONFIGDIR' => $oldMpl] as $key => $value) {
        putenv($value === false ? $key : $key . '=' . $value);
    }
}
