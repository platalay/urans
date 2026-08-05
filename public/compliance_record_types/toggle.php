<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

$current_role = (string)($session->role ?? '');
if (!CompliancePermissionService::canManageTypes($current_role)) {
    set_flash_message(t('compliance', 'no_permission'));
    redirect_to(url_for('/index.php'));
}

if (!is_post_request()) {
    set_flash_message(t('compliance', 'invalid_request'));
    redirect_to(url_for('/compliance_record_types/index.php'));
}

if (!csrf_verify()) {
    set_flash_message(t('compliance', 'invalid_request'));
    redirect_to(url_for('/compliance_record_types/index.php'));
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$action = strtolower(trim((string)($_POST['action'] ?? '')));

if ($id === false || $id === null || $id <= 0 || !in_array($action, ['enable', 'disable'], true)) {
    set_flash_message(t('compliance', 'invalid_request'));
    redirect_to(url_for('/compliance_record_types/index.php'));
}

try {
    $stmt = $database->prepare('SELECT * FROM ref_compliance_record_types WHERE id = :id LIMIT 1');
    $stmt->bindValue(':id', (int)$id, PDO::PARAM_INT);
    $stmt->execute();
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        set_flash_message(t('compliance', 'record_not_found'));
        redirect_to(url_for('/compliance_record_types/index.php'));
    }

    $target_status = $action === 'enable' ? 1 : 0;

    if ((int)$row['is_active'] !== $target_status) {
        $stmt_update = $database->prepare(
            'UPDATE ref_compliance_record_types
             SET is_active = :is_active,
                 updated_by = :updated_by,
                 updated_at = NOW()
             WHERE id = :id'
        );
        $stmt_update->bindValue(':is_active', $target_status, PDO::PARAM_INT);
        $stmt_update->bindValue(':updated_by', (int)($session->get_user_id() ?? 0), PDO::PARAM_INT);
        $stmt_update->bindValue(':id', (int)$id, PDO::PARAM_INT);
        $stmt_update->execute();
    }

    $stmt_after = $database->prepare('SELECT * FROM ref_compliance_record_types WHERE id = :id LIMIT 1');
    $stmt_after->bindValue(':id', (int)$id, PDO::PARAM_INT);
    $stmt_after->execute();
    $after = $stmt_after->fetch(PDO::FETCH_ASSOC) ?: [];

    $audit_action = $target_status === 1 ? 'COMPLIANCE_TYPE_ENABLE' : 'COMPLIANCE_TYPE_DISABLE';
    $audit_label = $target_status === 1 ? t('compliance', 'audit_enable') : t('compliance', 'audit_disable');

    try {
        Audit::log(
            $audit_action,
            'ref_compliance_record_types',
            (int)$id,
            $audit_label
            . ' | before=' . json_encode($row, JSON_UNESCAPED_UNICODE)
            . ' | after=' . json_encode($after, JSON_UNESCAPED_UNICODE)
        );
    } catch (Throwable $audit_exception) {
        error_log('[COMPLIANCE_TYPE_TOGGLE_AUDIT] ' . $audit_exception->getMessage());
    }

    set_flash_message($target_status === 1 ? t('compliance', 'enable_success') : t('compliance', 'disable_success'));
    redirect_to(url_for('/compliance_record_types/index.php'));
} catch (Throwable $exception) {
    error_log('[COMPLIANCE_TYPE_TOGGLE] ' . $exception->getMessage());
    set_flash_message(t('compliance', 'invalid_request'));
    redirect_to(url_for('/compliance_record_types/index.php'));
}
