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

$database = Database::connect();
$service = new MLDatasetPackageService($database);

$criteria = [
    'dataset_source' => $_POST['dataset_source'] ?? 'notification_records',
    'date_from' => $_POST['from_date'] ?? '',
    'date_to' => $_POST['to_date'] ?? '',
    'country_ids' => $_POST['country_ids'] ?? [],
    'activity_types' => $_POST['activity_types'] ?? [],
    'selected_feature_groups' => $_POST['selected_feature_groups'] ?? [],
    'minimum_completeness' => $_POST['minimum_completeness'] ?? 0,
    'missing_policy' => $_POST['missing_data_policy'] ?? 'KEEP_NULL',
    'preview_limit' => $_POST['preview_limit'] ?? 20,
    'label_definition_ref' => $_POST['label_definition_ref'] ?? null,
    'label_rule_codes' => $_POST['label_rule_codes'] ?? null,
    'missing_weight_policy' => $_POST['missing_weight_policy'] ?? null,
    'ambiguous_weight_policy' => $_POST['ambiguous_weight_policy'] ?? null,
];

if (array_key_exists('selected_feature_codes', $_POST)) {
    $criteria['selected_feature_codes'] = $_POST['selected_feature_codes'];
}

try {
    $result = $service->createRun($criteria, (int)($session->user_id ?? 0));

    ml_run_respond([
        'success' => true,
        'message' => t('admin', 'prepare_success'),
        'data' => $result,
    ]);
} catch (Throwable $exception) {
    $code = $exception->getMessage();
    $statusCode = 422;

    if (in_array($code, ['ML_STORAGE_NOT_WRITABLE', 'ML_STORAGE_CREATE_FAILED'], true)) {
        $statusCode = 500;
    }

    error_log('[ML_CREATE_DATASET_RUN] ' . $code);

    ml_run_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error_code' => $code,
    ], $statusCode);
}
