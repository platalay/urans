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
$datasetRunId = trim((string)($_POST['dataset_run_id'] ?? ''));

$database = Database::connect();
$service = new DecisionTreeTrainingService($database);

try {
    if ($modelRunId !== '') {
        $result = $service->getModelRunStatus($modelRunId);
    } else {
        $latest = $service->getLatestModelRunStatus($datasetRunId !== '' ? $datasetRunId : null, (int)($session->user_id ?? 0));
        if ($latest === null) {
            ml_model_respond([
                'success' => true,
                'message' => 'NO_RUN',
                'data' => null,
            ]);
        }
        $result = $latest;
    }

    ml_model_respond([
        'success' => true,
        'message' => 'MODEL_RUN_STATUS',
        'data' => $result,
    ]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    $statusCode = in_array($code, ['MODEL_RUN_NOT_FOUND'], true) ? 404 : 422;

    error_log('[ML_MODEL_RUN_STATUS] ' . $code . ' | model_run_id=' . $modelRunId . ' | dataset_run_id=' . $datasetRunId);

    ml_model_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], $statusCode);
}
