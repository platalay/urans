<?php
define('ROOT_PATH', dirname(__DIR__, 3));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(VesselAttachmentService::uploadRoles());
if (!is_post_request()) { http_response_code(405); header('Allow: POST'); exit; }
if (!csrf_verify()) { http_response_code(403); echo h(t('vessel','invalid_csrf')); exit; }
$vesselId = filter_var($_POST['vessel_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$licenseInput = $_POST['license_id'] ?? '';
$licenseId = $licenseInput === '' ? null : filter_var($licenseInput,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$type = $_POST['document_type'] ?? '';
$description = $_POST['description'] ?? '';
if (!$vesselId || $licenseId === false || !is_string($type) || !is_string($description) || !isset($_FILES['documents'])) { http_response_code(422); echo h(t('vessel','attachment_invalid_file')); exit; }
try {
    $service = new VesselAttachmentService(Database::connect());
    $result = $service->upload($vesselId,$licenseId,$type,VesselAttachmentService::files($_FILES['documents']),trim($description),(int)$session->get_user_id(),(string)$session->role,$_SERVER['REMOTE_ADDR'] ?? null);
    $messages = [];
    $focusId = null;
    if ($result['ids']) { $messages[] = t('vessel','attachment_uploaded'); }
    foreach ($result['duplicates'] as $duplicate) {
        if ((int)$duplicate['is_active'] === 1) {
            $key = 'attachment_duplicate_active_notice';
        } elseif (VesselAttachmentService::canDeactivate((string)$session->role,(int)$session->get_user_id(),$duplicate)) {
            $key = 'attachment_duplicate_inactive_notice';
        } else {
            $key = 'attachment_duplicate_inactive_readonly_notice';
        }
        $messages[] = sprintf(t('vessel',$key),$duplicate['original_file_name'],$duplicate['id'],$duplicate['duplicate_count']);
        if ((int)$duplicate['is_active'] !== 1 && $focusId === null) { $focusId = (int)$duplicate['id']; }
    }
    if ($messages) { $_SESSION['success_message'] = implode(' ',array_unique($messages)); }
    redirect_to(url_for('/vessel/view.php?id=' . $vesselId . ($focusId ? '#attachment-' . $focusId : '#vessel-documents')));
} catch (DomainException $exception) {
    http_response_code($exception->getMessage() === 'attachment_denied' ? 403 : 422);
    echo h(t('vessel',$exception->getMessage()));
} catch (Throwable $exception) {
    error_log('[VESSEL_ATTACHMENT_UPLOAD] ' . $exception->getMessage());
    http_response_code(503);
    echo h(t('vessel','attachment_upload_failed'));
}