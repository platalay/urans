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
$action = $_POST['action'] ?? null;
$scope = $_POST['scope'] ?? null;
$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!in_array($action, ['deactivate', 'reactivate'], true)
    || !in_array($scope, ['single', 'all'], true)
    || ($scope === 'single' && !$id)
    || ($_POST['confirmed'] ?? null) !== '1') {
    http_response_code(422);
    echo h(t('vessel', 'manual_status_failed'));
    exit;
}
try {
    $result = VesselLicenseStatusService::setManualDeactivation(
        Database::connect(), $action === 'deactivate', $scope === 'single' ? (int) $id : null
    );
    $_SESSION['success_message'] = sprintf(t('vessel', 'manual_status_updated'), $result['updated']);
    redirect_to(url_for('/vessel/vessel_master.php'));
} catch (OutOfBoundsException $exception) {
    http_response_code(404);
    echo h(t('vessel', 'manual_status_failed'));
} catch (Throwable $exception) {
    error_log('Vessel manual status update failed: ' . $exception->getMessage());
    http_response_code(500);
    echo h(t('vessel', 'manual_status_failed'));
}
