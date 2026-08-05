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

$modelRunId = trim((string)($_POST['model_run_id'] ?? ''));
if ($modelRunId === '') {
    ml_model_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => 'MODEL_RUN_ID_REQUIRED',
    ], 422);
}

$rowInput = $_POST['row'] ?? '{}';
if (is_array($rowInput)) {
    $row = $rowInput;
} else {
    $decoded = json_decode((string)$rowInput, true);
    $row = is_array($decoded) ? $decoded : [];
}

$database = Database::connect();
$service = new DecisionTreeTrainingService($database);

try {
    $result = $service->explainPrediction($modelRunId, $row);

    ml_model_respond([
        'success' => true,
        'message' => 'MODEL_EXPLAIN_SUCCESS',
        'data' => $result,
    ]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    $statusCode = 422;

    if (in_array($code, ['MODEL_RUN_NOT_FOUND', 'MODEL_ARTIFACT_MISSING'], true)) {
        $statusCode = 404;
    }

    error_log('[ML_EXPLAIN_PREDICTION] ' . $code . ' | model_run_id=' . $modelRunId);

    ml_model_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], $statusCode);
}
