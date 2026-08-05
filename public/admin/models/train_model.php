<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

function ml_model_respond(array $payload, int $statusCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!is_post_request()) {
    ml_model_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 405);
}

if (!csrf_verify()) {
    ml_model_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 419);
}

if (!isset($session) || !$session->is_logged_in() || !in_array((string)($session->role ?? ''), ['admin', 'superuser'], true)) {
    ml_model_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 401);
}

$datasetRunId = trim((string)($_POST['dataset_run_id'] ?? ''));
if ($datasetRunId === '') {
    ml_model_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => 'DATASET_RUN_ID_REQUIRED',
    ], 422);
}

$request = [
    'dataset_run_id' => $datasetRunId,
    'algorithm' => $_POST['algorithm'] ?? 'DECISION_TREE',
    'criterion' => $_POST['criterion'] ?? 'gini',
    'max_depth' => $_POST['max_depth'] ?? null,
    'min_samples_split' => $_POST['min_samples_split'] ?? 2,
    'min_samples_leaf' => $_POST['min_samples_leaf'] ?? 1,
    'test_size' => $_POST['test_size'] ?? 0.2,
    'class_weight' => $_POST['class_weight'] ?? 'none',
    'n_estimators' => $_POST['n_estimators'] ?? 100,
    'max_features' => $_POST['max_features'] ?? 'sqrt',
    'bootstrap' => $_POST['bootstrap'] ?? 'true',
    'random_state' => $_POST['random_state'] ?? 42,
];

$database = Database::connect();
$service = new DecisionTreeTrainingService($database);

try {
    $result = $service->createAndStart($request, (int)($session->user_id ?? 0));

    ml_model_respond([
        'success' => true,
        'message' => 'MODEL_RUN_CREATED',
        'data' => $result,
    ]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    $statusCode = 422;

    if (in_array($code, ['MODEL_WORKER_SCRIPT_NOT_FOUND', 'ML_STORAGE_NOT_WRITABLE', 'ML_STORAGE_CREATE_FAILED', 'PYTHON_TRAIN_SCRIPT_NOT_FOUND'], true)) {
        $statusCode = 500;
    }

    if (in_array($code, ['RUN_ALREADY_IN_PROGRESS_FOR_DATASET'], true)) {
        $statusCode = 409;
    }

    error_log('[ML_TRAIN_MODEL] ' . $code . ' | dataset_run_id=' . $datasetRunId);

    ml_model_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], $statusCode);
}
