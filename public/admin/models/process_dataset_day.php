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
$processDate = trim((string)($_POST['process_date'] ?? ''));

if ($runId === '' || $processDate === '') {
    ml_run_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => 'INPUT_REQUIRED',
    ], 422);
}

$database = Database::connect();
$service = new MLDatasetPackageService($database);

try {
    $result = $service->processDay($runId, $processDate);

    ml_run_respond([
        'success' => true,
        'message' => t('admin', 'prepare_success'),
        'data' => $result,
    ]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    $statusCode = 422;

    if (in_array($code, ['RUN_NOT_FOUND'], true)) {
        $statusCode = 404;
    } elseif (in_array($code, ['DAY_FILE_CREATE_FAILED', 'DAY_HEADER_WRITE_FAILED', 'DAY_ROW_WRITE_FAILED', 'DAY_FILE_FINALIZE_FAILED', 'DAY_EXCLUSION_FILE_CREATE_FAILED', 'DAY_EXCLUSION_HEADER_WRITE_FAILED', 'DAY_EXCLUSION_ROW_WRITE_FAILED', 'DAY_EXCLUSION_FILE_FINALIZE_FAILED'], true)) {
        $statusCode = 500;
    }

    error_log('[ML_PROCESS_DATASET_DAY] ' . $code . ' | run_id=' . $runId . ' | process_date=' . $processDate);

    ml_run_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], $statusCode);
}
