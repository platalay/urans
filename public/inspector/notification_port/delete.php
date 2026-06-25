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
