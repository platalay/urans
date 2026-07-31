<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);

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

    $sql = "
        DELETE FROM notification_port
        WHERE id = :id
        LIMIT 1
    ";

    $stmt = $database->prepare($sql);
    $stmt->bindValue(':id', $id);
    $stmt->execute();

} catch (Exception $e) {
    // Handle error if needed
}

redirect_to(url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)));
