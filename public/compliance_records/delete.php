<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

if (!is_post_request() || !csrf_verify()) {
    set_flash_message(t('compliance', 'invalid_request'));
    redirect_to(url_for('/compliance_records/index.php'));
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$delete_reason = trim((string)($_POST['delete_reason'] ?? ''));
$confirm_action = trim((string)($_POST['confirm_action'] ?? '0'));

if ($id === false || $id === null || $id <= 0 || $confirm_action !== '1' || $delete_reason === '') {
    set_flash_message($delete_reason === '' ? t('compliance', 'reason_required') : t('compliance', 'invalid_request'));
    redirect_to(url_for('/compliance_records/index.php'));
}

$database = Database::connect();
$raw_row = ComplianceRecordService::fetchRawRecordById($database, (int)$id);
if ($raw_row === null) {
    set_flash_message(t('compliance', 'record_not_found'));
    redirect_to(url_for('/compliance_records/index.php'));
}

$current_role = (string)($session->role ?? '');
$current_user_id = (int)($session->get_user_id() ?? 0);
if (!CompliancePermissionService::canDeleteRecord($current_role)) {
    set_flash_message(t('compliance', 'no_permission'));
    redirect_to(url_for('/compliance_records/view.php?id=' . urlencode((string)$id)));
}

try {
    $database->beginTransaction();
    $before = $raw_row;
    ComplianceRecordService::updateRecordStatus($database, (int)$id, 'DELETED', $current_user_id, $_SERVER['REMOTE_ADDR'] ?? null);
    $after = ComplianceRecordService::fetchRawRecordById($database, (int)$id) ?: [];

    $audit_ok = Audit::log(
        'COMPLIANCE_DELETE',
        'vessel_compliance_records',
        (int)$id,
        ComplianceRecordService::buildAuditDescription(t('compliance', 'audit_record_delete'), $before, $after, $delete_reason)
    );

    if (!$audit_ok) {
        throw new RuntimeException('Audit log failed for COMPLIANCE_DELETE');
    }

    $database->commit();
    set_flash_message(t('compliance', 'delete_success'));
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    error_log('[COMPLIANCE_DELETE] ' . $exception->getMessage());
    set_flash_message(t('compliance', 'update_failed'));
}

redirect_to(url_for('/compliance_records/index.php'));