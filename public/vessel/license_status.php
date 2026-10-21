<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison']);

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
    $stmt_vessel = $database->prepare('SELECT id FROM vessel_master WHERE id = :id AND deleted_at IS NULL LIMIT 1 FOR UPDATE');
    $stmt_vessel->execute([':id' => $vessel_id]);
    $stmt_license = $database->prepare('SELECT id, vessel_id, license_no, is_active FROM vessel_licenses WHERE id = :license_id AND vessel_id = :vessel_id LIMIT 1 FOR UPDATE');
    $stmt_license->execute([':license_id' => $license_id, ':vessel_id' => $vessel_id]);
    $license = $stmt_license->fetch(PDO::FETCH_ASSOC);
    if (!$stmt_vessel->fetchColumn() || !$license) {
        $database->rollBack();
        http_response_code(404);
        echo h(t('vessel', 'license_status_update_failed'));
        exit;
    }
    $new_status = (int) $requested_status;
    $old_status = (int) $license['is_active'];
    if ($old_status !== $new_status) {
        $stmt_update = $database->prepare('UPDATE vessel_licenses SET is_active = :is_active, updated_at = NOW() WHERE id = :license_id AND vessel_id = :vessel_id');
        $stmt_update->execute([':is_active' => $new_status, ':license_id' => $license_id, ':vessel_id' => $vessel_id]);
        if ($stmt_update->rowCount() !== 1) { throw new RuntimeException('Unexpected license update count.'); }
        $description = json_encode(['vessel_id' => $vessel_id, 'license_id' => $license_id, 'license_no' => $license['license_no'], 'changes' => ['is_active' => ['old' => $old_status, 'new' => $new_status]]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!Audit::log('VESSEL_UPDATE', 'vessel_licenses', $license_id, $description)) {
            throw new RuntimeException('Unable to write license status audit.');
        }
    }
    VesselLicenseStatusService::syncForVessel($database, (int) $vessel_id, 'license_status_change');
    $database->commit();
    $_SESSION['success_message'] = t('vessel', 'license_status_updated');
    redirect_to(url_for('/vessel/view.php?id=' . $vessel_id));
} catch (Throwable $exception) {
    if ($database->inTransaction()) { $database->rollBack(); }
    error_log('Vessel license status update failed: ' . $exception->getMessage());
    http_response_code(500);
    echo h(t('vessel', 'license_status_update_failed'));
}