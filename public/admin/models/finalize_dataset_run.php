<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

function ml_run_respond(array $payload, int $statusCode = 200): void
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
    ml_run_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 405);
}

if (!csrf_verify()) {
    ml_run_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 419);
}

if (!isset($session) || !$session->is_logged_in() || !in_array((string)($session->role ?? ''), ['admin', 'superuser'], true)) {
    ml_run_respond(['success' => false, 'message' => t('admin', 'prepare_failed')], 401);
}

$runId = trim((string)($_POST['dataset_run_id'] ?? ''));
if ($runId === '') {
    ml_run_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => 'INPUT_REQUIRED',
    ], 422);
}

$database = Database::connect();
$service = new MLDatasetPackageService($database);

try {
    $result = $service->finalizeRun($runId);

    ml_run_respond([
        'success' => true,
        'message' => t('admin', 'prepare_success'),
        'data' => $result,
    ]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    $statusCode = in_array($code, ['RUN_NOT_FOUND'], true) ? 404 : 422;

    if (in_array($code, ['DATASET_PART_CREATE_FAILED', 'DATASET_PART_WRITE_FAILED', 'EXCLUSION_PART_CREATE_FAILED', 'EXCLUSION_PART_HEADER_WRITE_FAILED', 'EXCLUSION_DAY_FILE_OPEN_FAILED', 'EXCLUSION_PART_WRITE_FAILED', 'FINALIZE_RENAME_FAILED'], true)) {
        $statusCode = 500;
    }

    error_log('[ML_FINALIZE_DATASET_RUN] ' . $code . ' | run_id=' . $runId);

    ml_run_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], $statusCode);
}
