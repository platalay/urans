<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['liaison']);

if (!is_post_request()) {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
if (!csrf_verify()) {
    http_response_code(403);
    echo h(t('vessel', 'invalid_csrf'));
    exit;
}

$vessel_id = filter_var($_POST['vessel_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$license_id = filter_var($_POST['license_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$requested_status = $_POST['is_active'] ?? null;
if (!$vessel_id || !$license_id || !in_array($requested_status, ['0', '1'], true)) {
    http_response_code(422);
    echo h(t('vessel', 'license_status_update_failed'));
    exit;
}

$database = Database::connect();
try {
    $database->beginTransaction();
    VesselLicenseStatusService::setLicenseManualDeactivation(
        $database, (int) $vessel_id, (int) $license_id, $requested_status === '0'
    );
    $database->commit();
    $_SESSION['success_message'] = t('vessel', 'license_status_updated');
    redirect_to(url_for('/vessel/view.php?id=' . $vessel_id));
} catch (OutOfBoundsException $exception) {
    if ($database->inTransaction()) { $database->rollBack(); }
    http_response_code(404);
    echo h(t('vessel', 'license_status_update_failed'));
} catch (Throwable $exception) {
    if ($database->inTransaction()) { $database->rollBack(); }
    error_log('Vessel license status update failed: ' . $exception->getMessage());
    http_response_code(500);
    echo h(t('vessel', 'license_status_update_failed'));
}