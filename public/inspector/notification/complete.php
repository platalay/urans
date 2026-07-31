<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$database = Database::connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    $_SESSION['error'] = t('notification', 'invalid_request');
    redirect_to(url_for('/inspector/notification/index.php'));
}

$id = (int) ($_POST['id'] ?? 0);

if ($id <= 0) {
    $_SESSION['error'] = t('notification', 'invalid_notification_id');
    redirect_to(url_for('/inspector/notification/index.php'));
}

try {
    $database->beginTransaction();

    $sql_check = "
        SELECT
            n.id,
            n.notification_status,
            n.vessel_name,
            n.registry_no,
            EXISTS (
                SELECT 1
                FROM notification_preliminary_weight pw
                WHERE pw.notification_id = n.id
            ) AS has_weight,
            EXISTS (
                SELECT 1
                FROM notification_port np
                WHERE np.notification_id = n.id
            ) AS has_port
        FROM notifications n
        WHERE n.id = :id
        LIMIT 1
    ";

    $stmt_check = $database->prepare($sql_check);
    $stmt_check->execute([':id' => $id]);

    $notification = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$notification) {
        $database->rollBack();
        $_SESSION['error'] = t('notification', 'notification_not_found');
        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    $status = strtoupper((string) ($notification['notification_status'] ?? 'ACTIVE'));

    if ($status === 'COMPLETED') {
        $database->rollBack();
        $_SESSION['error'] = t('notification', 'already_completed');
        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    if ($status === 'CANCELLED') {
        $database->rollBack();
        $_SESSION['error'] = t('notification', 'cannot_complete_cancelled');
        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    if ($status !== 'ACTIVE') {
        $database->rollBack();
        $_SESSION['error'] = t('notification', 'cannot_complete_non_active');
        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    $has_weight = (int) ($notification['has_weight'] ?? 0) === 1;
    $has_port = (int) ($notification['has_port'] ?? 0) === 1;

    if (!$has_weight || !$has_port) {
        $database->rollBack();
        $_SESSION['error'] = t('notification', 'cannot_complete_missing_data');
        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    $sql_complete = "
        UPDATE notifications
        SET
            notification_status = 'COMPLETED',
            completed_at = NOW(),
            completed_by = :completed_by,
            updated_at = NOW()
        WHERE id = :id
          AND UPPER(COALESCE(notification_status, 'ACTIVE')) = 'ACTIVE'
        LIMIT 1
    ";

    $stmt_complete = $database->prepare($sql_complete);
    $stmt_complete->execute([
        ':id' => $id,
        ':completed_by' => (int) $session->get_user_id(),
    ]);

    if ($stmt_complete->rowCount() !== 1) {
        $database->rollBack();
        $_SESSION['error'] = t('notification', 'complete_failed_state_changed');
        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    $database->commit();

    $notification_label = (string) $id;

    if (!empty($notification['vessel_name'])) {
        $notification_label = (string) $notification['vessel_name'];
    } elseif (!empty($notification['registry_no'])) {
        $notification_label = (string) $notification['registry_no'];
    }

    audit_log(
        'NOTIFICATION_COMPLETED',
        'notifications',
        $id,
        'Notification completed: ' . $notification_label
    );

    NotificationService::dispatch('NOTIFICATION_COMPLETED', [
        'actor_id' => $session->get_user_id(),
        'message'  => sprintf(
            t('notification', 'notification_completed_message'),
            $notification_label
        )
    ]);

    $_SESSION['success'] = t('notification', 'notification_completed_successfully');
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }

    error_log('Notification complete error: ' . $exception->getMessage());
    $_SESSION['error'] = sprintf(t('notification', 'complete_failed'), $exception->getMessage());
}

redirect_to(url_for('/inspector/notification/index.php'));
