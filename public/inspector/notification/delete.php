<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$database = Database::connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

$id = $_POST['id'] ?? null;

if (!$id) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

try {

    $database->beginTransaction();

    /* Delete CC */
    $sql_cc = "
        DELETE FROM notification_cc
        WHERE notification_id = :notification_id
    ";

    $stmt_cc = $database->prepare($sql_cc);

    $stmt_cc->execute([
        ':notification_id' => $id
    ]);

    /* Delete Species */
    $sql_species = "
        DELETE FROM notification_species
        WHERE notification_id = :notification_id
    ";

    $stmt_species = $database->prepare($sql_species);

    $stmt_species->execute([
        ':notification_id' => $id
    ]);

    /* Delete Notification */
    $sql_notification = "
        DELETE FROM notifications
        WHERE id = :id
        LIMIT 1
    ";

    $stmt_notification = $database->prepare($sql_notification);

    $stmt_notification->execute([
        ':id' => $id
    ]);

    $database->commit();

    audit_log(
        'NOTIFICATION_DELETE',
        'notifications',
        $id,
        'Notification deleted'
    );

} catch (Exception $e) {

    if ($database->inTransaction()) {
        $database->rollBack();
    }
}

redirect_to(url_for('/inspector/notification/index.php'));