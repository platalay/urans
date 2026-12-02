<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);
require_operational_records_write_access();

$database = Database::connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    redirect_to(url_for('/inspector/notification_port/index.php'));
}

$id = $_POST['id'] ?? null;
$notification_id = $_POST['notification_id'] ?? null;

if (!$id || !$notification_id) {
    redirect_to(url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)));
}

$sql_guard = "
    SELECT notification_status
    FROM notifications
    WHERE id = :id
    LIMIT 1
";

$stmt_guard = $database->prepare($sql_guard);
$stmt_guard->bindValue(':id', $notification_id, PDO::PARAM_INT);
$stmt_guard->execute();

$notification_status = strtoupper((string) ($stmt_guard->fetchColumn() ?? 'ACTIVE'));

if ($notification_status === 'COMPLETED') {
    $_SESSION['error'] = t('notification_port', 'cannot_modify_completed_notification');
    redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $notification_id)));
}

try {

    $notification_label = (string) $notification_id;

    $sql_notification = "
        SELECT vessel_name, registry_no
        FROM notifications
        WHERE id = :id
        LIMIT 1
    ";
    $stmt_notification = $database->prepare($sql_notification);
    $stmt_notification->bindValue(':id', $notification_id, PDO::PARAM_INT);
    $stmt_notification->execute();
    $notification = $stmt_notification->fetch(PDO::FETCH_ASSOC);

    if (!empty($notification['vessel_name'])) {
        $notification_label = (string) $notification['vessel_name'];
    } elseif (!empty($notification['registry_no'])) {
        $notification_label = (string) $notification['registry_no'];
    }

    $sql = "
        DELETE FROM notification_port
        WHERE id = :id
        LIMIT 1
    ";

    $stmt = $database->prepare($sql);
    $stmt->bindValue(':id', $id);
    $stmt->execute();

    if ($stmt->rowCount() > 0) {
        Audit::log('NOTIFICATION_PORT_DELETE', 'notification_port', (int) $id, 'Notification port deleted');

        NotificationService::dispatch('NOTIFICATION_UPDATE', [
            'actor_id' => $session->get_user_id(),
            'message'  => sprintf(
                t('notification', 'notification_updated_message'),
                $notification_label
            )
        ]);
    }

} catch (Exception $e) {
    // Handle error if needed
}

redirect_to(url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)));
