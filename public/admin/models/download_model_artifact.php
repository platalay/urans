<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

if (!isset($session) || !$session->is_logged_in() || !in_array((string)($session->role ?? ''), ['admin', 'superuser'], true)) {
    http_response_code(401);
    exit;
}

$modelRunId = trim((string)($_GET['model_run_id'] ?? ''));
$fileName = trim((string)($_GET['file'] ?? ''));

if ($modelRunId === '' || $fileName === '') {
    http_response_code(422);
    exit;
}

$database = Database::connect();
$service = new DecisionTreeTrainingService($database);

try {
    $resolved = $service->downloadArtifactPath($modelRunId, $fileName);

    $downloadFileName = $modelRunId . '-' . $resolved['file_name'];
    $mime = 'application/octet-stream';

    if (str_ends_with($resolved['file_name'], '.csv')) {
        $mime = 'text/csv; charset=utf-8';
    } elseif (str_ends_with($resolved['file_name'], '.json')) {
        $mime = 'application/json; charset=utf-8';
    } elseif (str_ends_with($resolved['file_name'], '.txt')) {
        $mime = 'text/plain; charset=utf-8';
    } elseif (str_ends_with($resolved['file_name'], '.png')) {
        $mime = 'image/png';
    } elseif (str_ends_with($resolved['file_name'], '.svg')) {
        $mime = 'image/svg+xml';
    }

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $downloadFileName . '"');
    header('Content-Length: ' . (string)filesize($resolved['file_path']));
    header('X-Content-Type-Options: nosniff');

    readfile($resolved['file_path']);
    exit;
} catch (Throwable $exception) {
    error_log('[ML_DOWNLOAD_MODEL_ARTIFACT] ' . $exception->getMessage() . ' | model_run_id=' . $modelRunId);
    http_response_code(404);
    exit;
}
