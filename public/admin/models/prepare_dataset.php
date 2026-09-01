<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

function ml_prepare_dataset_respond(array $payload, int $statusCode = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function ml_feature_selection_required_message(): string
{
    return current_lang() === 'en'
        ? 'Please select at least one feature.'
        : 'กรุณาเลือกคุณลักษณะอย่างน้อย 1 รายการ';
}

if (!is_post_request()) {
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
    ], 405);
}

if (!csrf_verify()) {
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
    ], 419);
}

if (!isset($session) || !$session->is_logged_in() || !in_array((string)($session->role ?? ''), ['admin', 'superuser'], true)) {
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
    ], 401);
}

$database = Database::connect();
$featureCatalog = require CONFIG_PATH . '/ml_feature_groups.php';
$featureBuilder = new NotificationFeatureBuilder($database);
$datasetService = new MLDatasetPreparationService($database);

$datasetSource = trim((string)($_POST['dataset_source'] ?? 'notification_records'));
$dateFrom = trim((string)($_POST['from_date'] ?? ''));
$dateTo = trim((string)($_POST['to_date'] ?? ''));
$minimumCompleteness = (float)($_POST['minimum_completeness'] ?? 0);
$missingPolicy = strtoupper(trim((string)($_POST['missing_data_policy'] ?? 'KEEP_NULL')));
$previewLimit = (int)($_POST['preview_limit'] ?? 20);
$countryIds = $_POST['country_ids'] ?? [];
$activityTypes = $_POST['activity_types'] ?? [];
$selectedGroups = $_POST['selected_feature_groups'] ?? [];
$hasSelectedFeatureCodes = array_key_exists('selected_feature_codes', $_POST);
$selectedFeatureCodes = $hasSelectedFeatureCodes ? $_POST['selected_feature_codes'] : null;

$allowedDatasetSources = ['notification_records', 'inspection_history', 'combined_dataset'];
$allowedMissingPolicies = ['KEEP_NULL', 'DROP_INCOMPLETE_ROW', 'ZERO_FOR_COUNT_FLAG'];

if (!in_array($datasetSource, $allowedDatasetSources, true)) {
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error' => t('admin', 'prepare_failed'),
    ], 422);
}

if ($dateFrom === '' || $dateTo === '') {
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error' => t('admin', 'prepare_failed'),
    ], 422);
}

$dateFromObject = DateTime::createFromFormat('Y-m-d', $dateFrom);
$dateToObject = DateTime::createFromFormat('Y-m-d', $dateTo);
if (!$dateFromObject || $dateFromObject->format('Y-m-d') !== $dateFrom || !$dateToObject || $dateToObject->format('Y-m-d') !== $dateTo) {
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error' => t('admin', 'prepare_failed'),
    ], 422);
}

if ($dateFrom > $dateTo) {
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error' => t('admin', 'prepare_failed'),
    ], 422);
}

if (!is_array($countryIds)) {
    $countryIds = [];
}
if (!is_array($activityTypes)) {
    $activityTypes = [];
}
if (!is_array($selectedGroups)) {
    $selectedGroups = [];
}

$normalizedGroups = [];
foreach ($selectedGroups as $groupKey) {
    if (!is_scalar($groupKey)) {
        continue;
    }

    $groupKey = strtolower(trim((string)$groupKey));
    if ($groupKey !== '' && isset($featureCatalog[$groupKey])) {
        $normalizedGroups[] = $groupKey;
    }
}
$normalizedGroups = array_values(array_unique($normalizedGroups));

if (!$hasSelectedFeatureCodes && empty($normalizedGroups)) {
    $message = ml_feature_selection_required_message();
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => $message,
        'error' => $message,
    ], 422);
}

try {
    $criteria = [
        'dataset_source' => $datasetSource,
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'country_ids' => $countryIds,
        'activity_types' => $activityTypes,
        'selected_feature_groups' => $normalizedGroups,
        'minimum_completeness' => $minimumCompleteness,
        'missing_policy' => in_array($missingPolicy, $allowedMissingPolicies, true) ? $missingPolicy : 'KEEP_NULL',
        'preview_limit' => max(1, min(20, $previewLimit)),
    ];
    if ($hasSelectedFeatureCodes) {
        $criteria['selected_feature_codes'] = $selectedFeatureCodes;
    }

    $result = $datasetService->prepare($criteria);

    if (empty($result['summary']['total_notifications'])) {
        ml_prepare_dataset_respond([
            'success' => true,
            'message' => t('admin', 'no_notifications_found'),
            'data' => $result,
        ]);
    }

    ml_prepare_dataset_respond([
        'success' => true,
        'message' => t('admin', 'prepare_success'),
        'data' => $result,
    ]);
} catch (Throwable $exception) {
    if ($exception instanceof InvalidArgumentException && in_array($exception->getMessage(), [
        'ML_FEATURE_SELECTION_REQUIRED',
        'ML_FEATURE_SELECTION_INVALID',
        'ML_FEATURE_CODE_UNKNOWN',
        'ML_FEATURE_CODE_UNAVAILABLE',
    ], true)) {
        $message = ml_feature_selection_required_message();
        ml_prepare_dataset_respond([
            'success' => false,
            'message' => $message,
            'error' => $message,
            'error_code' => $exception->getMessage(),
        ], 422);
    }

    error_log('[ML_PREPARE_DATASET] ' . $exception->getMessage());
    ml_prepare_dataset_respond([
        'success' => false,
        'message' => t('admin', 'prepare_failed'),
        'error' => t('admin', 'prepare_failed'),
    ], 500);
}
