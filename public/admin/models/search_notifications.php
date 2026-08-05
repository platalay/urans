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

$criteria = [
    'notification_id' => $_POST['notification_id'] ?? '',
    'vessel_name' => $_POST['vessel_name'] ?? '',
    'registry_number' => $_POST['registry_number'] ?? '',
    'notification_date' => $_POST['notification_date'] ?? '',
];

$limit = (int)($_POST['limit'] ?? 20);

$database = Database::connect();
$service = new DecisionTreeTrainingService($database);

try {
    $rows = $service->searchNotifications($criteria, $limit);

    ml_model_respond([
        'success' => true,
        'message' => 'NOTIFICATION_SEARCH_RESULT',
        'data' => [
            'rows' => $rows,
        ],
    ]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    error_log('[ML_SEARCH_NOTIFICATIONS] ' . $code);

    ml_model_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], 422);
}
