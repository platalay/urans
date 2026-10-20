<?php
define('ROOT_PATH', dirname(__DIR__, 3));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(VesselAttachmentService::uploadRoles());
if (!is_post_request()) { http_response_code(405); header('Allow: POST'); exit; }
if (!csrf_verify()) { http_response_code(403); echo h(t('vessel','invalid_csrf')); exit; }
$id = filter_var($_POST['attachment_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$vesselId = filter_var($_POST['vessel_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
if (!$id || !$vesselId) { http_response_code(422); exit; }
try {
    $service = new VesselAttachmentService(Database::connect());
    $changed = $service->reactivate($id,$vesselId,(int)$session->get_user_id(),(string)$session->role);
    $_SESSION['success_message'] = t('vessel',$changed ? 'attachment_reactivated' : 'attachment_active');
    redirect_to(url_for('/vessel/view.php?id=' . $vesselId . '#attachment-' . $id));
} catch (DomainException $exception) {
    $status = $exception->getMessage() === 'attachment_denied' ? 403 : ($exception->getMessage() === 'attachment_duplicate_active' ? 409 : 404);
    http_response_code($status);
    echo h(t('vessel',$exception->getMessage()));
} catch (Throwable $exception) {
    error_log('[VESSEL_ATTACHMENT_REACTIVATE] ' . $exception->getMessage());
    http_response_code(503);
    echo h(t('vessel','attachment_reactivate_failed'));
}