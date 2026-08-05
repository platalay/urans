<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

function ml_activate_respond(array $payload, int $statusCode = 200): void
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
    ml_activate_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 405);
}

if (!csrf_verify()) {
    ml_activate_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 419);
}

if (!isset($session) || !$session->is_logged_in() || !in_array((string)($session->role ?? ''), ['admin', 'superuser'], true)) {
    ml_activate_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 401);
}

$modelRunId = trim((string)($_POST['model_run_id'] ?? ''));
if ($modelRunId === '') {
    ml_activate_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => 'MODEL_RUN_ID_REQUIRED',
    ], 422);
}

try {
    $database = Database::connect();
    $service = new MLModelRegistryService($database);
    $result = $service->activateModelRun($modelRunId, (int)($session->user_id ?? 0));

    ml_activate_respond([
        'success' => true,
        'message' => 'MODEL_ACTIVATED',
        'data' => $result,
    ], 200);
} catch (Throwable $exception) {
    $code = (string)$exception->getMessage();
    $statusCode = 422;

    if (in_array($code, ['MODEL_RUN_NOT_FOUND'], true)) {
        $statusCode = 404;
    }

    if (in_array($code, ['MODEL_ARTIFACT_MISSING', 'MODEL_METADATA_MISSING', 'MODEL_CHECKSUM_MISSING', 'MODEL_CHECKSUM_MISMATCH'], true)) {
        $statusCode = 409;
    }

    error_log('[ML_ACTIVATE_MODEL] ' . $code . ' | model_run_id=' . $modelRunId);

    ml_activate_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], $statusCode);
}
