<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

function ml_label_audit_respond(array $payload, int $statusCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!is_post_request()) {
    ml_label_audit_respond(['success' => false, 'error_code' => 'METHOD_NOT_ALLOWED'], 405);
}
if (!csrf_verify()) {
    ml_label_audit_respond(['success' => false, 'error_code' => 'CSRF_INVALID'], 419);
}
if (!isset($session) || !$session->is_logged_in() || !in_array((string)($session->role ?? ''), ['admin', 'superuser'], true)) {
    ml_label_audit_respond(['success' => false, 'error_code' => 'UNAUTHORIZED'], 401);
}

$runId = trim((string)($_POST['dataset_run_id'] ?? ''));
if ($runId === '') {
    ml_label_audit_respond(['success' => false, 'error_code' => 'DATASET_RUN_ID_REQUIRED'], 422);
}

$label = $_POST['label'] ?? null;
$page = filter_var($_POST['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1;
$pageSize = filter_var($_POST['page_size'] ?? 25, FILTER_VALIDATE_INT) ?: 25;
$notificationId = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);

try {
    $service = new MLDatasetPackageService(Database::connect());
    $data = $service->readLabelAudit($runId, is_scalar($label) ? (string)$label : null, $page, $pageSize, $notificationId ?: null);
    ml_label_audit_respond(['success' => true, 'data' => $data]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    $statusCode = in_array($code, ['RUN_NOT_FOUND'], true) ? 404 : 422;
    error_log('[ML_LABEL_AUDIT] ' . $code . ' | run_id=' . $runId);
    ml_label_audit_respond(['success' => false, 'error_code' => $code], $statusCode);
}
