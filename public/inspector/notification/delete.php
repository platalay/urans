<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$database = Database::connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    $_SESSION['error'] = t('notification', 'invalid_request');
    redirect_to(url_for('/inspector/notification/index.php'));
}

$id = $_POST['id'] ?? null;
$id = (int) $id;

if ($id <= 0) {
    $_SESSION['error'] = t('notification', 'invalid_notification_id');
    redirect_to(url_for('/inspector/notification/index.php'));
}

$operation = strtolower(trim((string) ($_POST['operation'] ?? 'delete')));

if ($operation !== 'delete' && $operation !== 'cancel') {
    $_SESSION['error'] = t('notification', 'invalid_request');
    redirect_to(url_for('/inspector/notification/index.php'));
}

try {

    $database->beginTransaction();

    /* Check Notification Exists */
    $sql_check = "
        SELECT *
        FROM notifications
        WHERE id = :id
        LIMIT 1
    ";

    $stmt_check = $database->prepare($sql_check);
    $stmt_check->execute([
        ':id' => $id
    ]);

    $notification = $stmt_check->fetch(PDO::FETCH_ASSOC);

    if (!$notification) {
        $database->rollBack();
        $_SESSION['error'] = t('notification', 'notification_not_found');
        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    $current_status = strtoupper((string) ($notification['notification_status'] ?? 'ACTIVE'));

    if ($current_status !== 'ACTIVE') {
        $database->rollBack();

        if ($current_status === 'COMPLETED') {
            $_SESSION['error'] = t('notification', 'cannot_modify_completed_notification');
        } else {
            $_SESSION['error'] = t('notification', 'cannot_modify_cancelled_notification');
        }

        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    $notification_label = (string) $id;

    if (!empty($notification['vessel_name'])) {
        $notification_label = $notification['vessel_name'];
    } elseif (!empty($notification['license_number'])) {
        $notification_label = $notification['license_number'];
    } elseif (!empty($notification['vessel_license_no'])) {
        $notification_label = $notification['vessel_license_no'];
    }

    /* Check Preliminary Weight */
    $sql_weight = "
        SELECT COUNT(*) 
        FROM notification_preliminary_weight
        WHERE notification_id = ?
    ";

    $stmt_weight = $database->prepare($sql_weight);
    $stmt_weight->execute([$id]);

    $weight_count = (int)$stmt_weight->fetchColumn();



    /* Check Notification Port */
    $sql_port = "
        SELECT COUNT(*)
        FROM notification_port
        WHERE notification_id = ?
    ";

    $stmt_port = $database->prepare($sql_port);
    $stmt_port->execute([$id]);

    $port_count = (int)$stmt_port->fetchColumn();


    if ($weight_count > 0 || $port_count > 0) {
        $database->rollBack();

        if ($weight_count > 0 && $port_count > 0) {
            $_SESSION['error'] = t('notification', 'cannot_delete_weight_and_port_exist');
        } elseif ($weight_count > 0) {
            $_SESSION['error'] = t('notification', 'cannot_delete_weight_exists');
        } else {
            $_SESSION['error'] = t('notification', 'cannot_delete_port_exists');
        }

        redirect_to(url_for('/inspector/notification/index.php'));
        exit;
    }

    if ($operation === 'cancel') {
        /* Soft delete (cancel) Notification */
        $sql_notification = "
            UPDATE notifications
            SET
                notification_status = 'CANCELLED',
                cancelled_at = NOW(),
                cancelled_by = :cancelled_by,
                cancellation_reason = NULL,
                updated_at = NOW()
            WHERE id = :id
              AND (notification_status IS NULL OR UPPER(notification_status) <> 'CANCELLED')
            LIMIT 1
        ";

        $stmt_notification = $database->prepare($sql_notification);
        $stmt_notification->execute([
            ':id' => $id,
            ':cancelled_by' => (int) $session->get_user_id(),
        ]);

        if ($stmt_notification->rowCount() !== 1) {
            $database->rollBack();
            $_SESSION['error'] = t('notification', 'cancel_failed_notification_not_cancelled');
            redirect_to(url_for('/inspector/notification/index.php'));
            exit;
        }

        $database->commit();

        audit_log(
            'NOTIFICATION_CANCELLED',
            'notifications',
            $id,
            'Notification cancelled: ' . $notification_label
        );

        NotificationService::dispatch('NOTIFICATION_CANCELLED', [
            'actor_id' => $session->get_user_id(),
            'message'  => sprintf(
                t('notification', 'notification_cancelled_message'),
                $notification_label
            )
        ]);

        $_SESSION['success'] = t('notification', 'notification_cancelled_successfully');
    } else {
        /* Hard delete (legacy workflow) */
        $sql_delete_cc = "
            DELETE FROM notification_cc
            WHERE notification_id = :id
        ";

        $stmt_delete_cc = $database->prepare($sql_delete_cc);
        $stmt_delete_cc->execute([':id' => $id]);

        $sql_delete_species = "
            DELETE FROM notification_species
            WHERE notification_id = :id
        ";

        $stmt_delete_species = $database->prepare($sql_delete_species);
        $stmt_delete_species->execute([':id' => $id]);

        $sql_delete_notification = "
            DELETE FROM notifications
            WHERE id = :id
            LIMIT 1
        ";

        $stmt_delete_notification = $database->prepare($sql_delete_notification);
        $stmt_delete_notification->execute([':id' => $id]);

        if ($stmt_delete_notification->rowCount() !== 1) {
            $database->rollBack();
            $_SESSION['error'] = t('notification', 'delete_failed_notification_not_deleted');
            redirect_to(url_for('/inspector/notification/index.php'));
            exit;
        }

        $database->commit();

        audit_log(
            'NOTIFICATION_DELETED',
            'notifications',
            $id,
            'Notification deleted: ' . $notification_label
        );

        NotificationService::dispatch('NOTIFICATION_DELETED', [
            'actor_id' => $session->get_user_id(),
            'message'  => sprintf(
                t('notification', 'notification_deleted_message'),
                $notification_label
            )
        ]);

        $_SESSION['success'] = t('notification', 'notification_deleted_successfully');
    }

} catch (Exception $e) {

    if ($database->inTransaction()) {
        $database->rollBack();
    }

    if ($operation === 'cancel') {
        error_log('Notification cancel error: ' . $e->getMessage());
        $_SESSION['error'] = sprintf(t('notification', 'cancel_failed'), $e->getMessage());
    } else {
        error_log('Notification delete error: ' . $e->getMessage());
        $_SESSION['error'] = sprintf(t('notification', 'delete_failed'), $e->getMessage());
    }
}

redirect_to(url_for('/inspector/notification/index.php'));