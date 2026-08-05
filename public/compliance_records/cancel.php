<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

if (!is_post_request() || !csrf_verify()) {
    set_flash_message(t('compliance', 'invalid_request'));
    redirect_to(url_for('/compliance_records/index.php'));
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$cancel_reason = trim((string)($_POST['cancel_reason'] ?? ''));
$confirm_action = trim((string)($_POST['confirm_action'] ?? '0'));

if ($id === false || $id === null || $id <= 0 || $confirm_action !== '1' || $cancel_reason === '') {
    set_flash_message($cancel_reason === '' ? t('compliance', 'reason_required') : t('compliance', 'invalid_request'));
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
if (!CompliancePermissionService::canCancelRecord($current_role, $raw_row, $current_user_id)) {
    set_flash_message((int)($raw_row['created_by'] ?? 0) !== $current_user_id && !CompliancePermissionService::canManageAll($current_role) ? t('compliance', 'not_record_owner') : t('compliance', 'record_locked'));
    redirect_to(url_for('/compliance_records/view.php?id=' . urlencode((string)$id)));
}

try {
    $database->beginTransaction();
    $before = $raw_row;
    ComplianceRecordService::updateRecordStatus($database, (int)$id, 'CANCELLED', $current_user_id, $_SERVER['REMOTE_ADDR'] ?? null);
    $after = ComplianceRecordService::fetchRawRecordById($database, (int)$id) ?: [];

    $audit_ok = Audit::log(
        'COMPLIANCE_CANCEL',
        'vessel_compliance_records',
        (int)$id,
        ComplianceRecordService::buildAuditDescription(t('compliance', 'audit_record_cancel'), $before, $after, $cancel_reason)
    );

    if (!$audit_ok) {
        throw new RuntimeException('Audit log failed for COMPLIANCE_CANCEL');
    }

    if ((int)($before['created_by'] ?? 0) > 0 && (int)($before['created_by'] ?? 0) !== $current_user_id) {
        $record_owner_id = (int)($before['created_by'] ?? 0);
        $notify_ok = NotificationService::dispatch('COMPLIANCE_CANCELLED', [
            'actor_id' => $current_user_id,
            'recipient_user_id' => $record_owner_id,
            'message' => sprintf(t('compliance', 'notification_compliance_cancelled_message'), (string)($before['title'] ?? ('#' . $id))),
        ]);

        if (!$notify_ok) {
            error_log('[COMPLIANCE_CANCEL_NOTIFY] Notification dispatch failed for COMPLIANCE_CANCELLED | record_id=' . $id);
        }
    }

    $database->commit();
    set_flash_message(t('compliance', 'cancel_success'));
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    error_log('[COMPLIANCE_CANCEL] ' . $exception->getMessage());
    set_flash_message(t('compliance', 'update_failed'));
}

redirect_to(url_for('/compliance_records/view.php?id=' . urlencode((string)$id)));