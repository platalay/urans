<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$database = Database::connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    redirect_to(
        url_for('/inspector/preliminary_weight/index.php')
    );
}

$id = $_POST['id'] ?? '';

if (empty($id)) {
    redirect_to(
        url_for('/inspector/preliminary_weight/index.php')
    );
}

$sql_guard = "
    SELECT
        npw.notification_id,
        n.notification_status
    FROM notification_preliminary_weight npw
    INNER JOIN notifications n
        ON n.id = npw.notification_id
    WHERE npw.id = :id
    LIMIT 1
";

$stmt_guard = $database->prepare($sql_guard);
$stmt_guard->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_guard->execute();

$guard_row = $stmt_guard->fetch(PDO::FETCH_ASSOC);

if (!$guard_row) {
    redirect_to(url_for('/inspector/preliminary_weight/index.php'));
}

$notification_status = strtoupper((string) ($guard_row['notification_status'] ?? 'ACTIVE'));

if ($notification_status === 'COMPLETED') {
    $_SESSION['error'] = t('preliminary_weight', 'cannot_modify_completed_notification');
    redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $guard_row['notification_id'])));
}

try {
    $database->beginTransaction();

    $sql_delete_importers = "
        DELETE FROM notification_preliminary_weight_importers
        WHERE notification_preliminary_weight_id = :id
    ";

    $stmt_delete_importers = $database->prepare($sql_delete_importers);
    $stmt_delete_importers->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_delete_importers->execute();

    $sql_delete_assessors = "
        DELETE FROM notification_preliminary_weight_assessors
        WHERE notification_preliminary_weight_id = :id
    ";

    $stmt_delete_assessors = $database->prepare($sql_delete_assessors);
    $stmt_delete_assessors->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_delete_assessors->execute();

    $sql_delete_weight = "
        DELETE FROM notification_preliminary_weight
        WHERE id = :id
        LIMIT 1
    ";

    $stmt_delete_weight = $database->prepare($sql_delete_weight);
    $stmt_delete_weight->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_delete_weight->execute();

    $database->commit();

    if ($stmt_delete_weight->rowCount() > 0) {
        Audit::log(
            'PRELIMINARY_WEIGHT_DELETE',
            'notification_preliminary_weight',
            (int) $id,
            'Preliminary weight deleted for notification: ' . (string) ($guard_row['notification_id'] ?? '')
        );
    }
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
}

redirect_to(
    url_for('/inspector/preliminary_weight/index.php')
);