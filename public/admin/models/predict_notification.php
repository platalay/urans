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
$notificationIdRaw = trim((string)($_POST['notification_id'] ?? ''));

if ($modelRunId === '' || $notificationIdRaw === '' || !ctype_digit($notificationIdRaw)) {
    ml_model_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => 'NOTIFICATION_NOT_FOUND',
    ], 422);
}

$notificationId = (int)$notificationIdRaw;
$database = Database::connect();
$service = new DecisionTreeTrainingService($database);

try {
    $result = $service->predictNotification($modelRunId, $notificationId, (int)($session->user_id ?? 0));

    ml_model_respond([
        'success' => true,
        'message' => 'MODEL_PREDICTION_RESULT',
        'data' => $result,
    ]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    $status = 422;

    if (in_array($code, ['NOTIFICATION_NOT_FOUND'], true)) {
        $status = 404;
    } elseif (in_array($code, ['MODEL_NOT_READY', 'MODEL_NOT_READY_FOR_EXPLAIN', 'ARTIFACT_MISSING'], true)) {
        $status = 409;
    }

    error_log('[ML_PREDICT_NOTIFICATION] ' . $code . ' | model_run_id=' . $modelRunId . ' | notification_id=' . $notificationIdRaw);

    ml_model_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], $status);
}
