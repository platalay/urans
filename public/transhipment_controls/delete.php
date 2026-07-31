<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$database = Database::connect();

if (!is_post_request()) {
    $_SESSION['error'] = t('transhipment_controls', 'method_not_allowed');
    redirect_to(url_for('/transhipment_controls/index.php'));
}

if (!csrf_verify()) {
    $_SESSION['error'] = t('transhipment_controls', 'invalid_csrf');
    redirect_to(url_for('/transhipment_controls/index.php'));
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    redirect_to(url_for('/transhipment_controls/index.php'));
}

$stmt_exists = $database->prepare('SELECT id FROM transhipment_controls WHERE id = :id LIMIT 1');
$stmt_exists->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_exists->execute();
if (!$stmt_exists->fetch(PDO::FETCH_ASSOC)) {
    $_SESSION['error'] = t('transhipment_controls', 'record_not_found');
    redirect_to(url_for('/transhipment_controls/index.php'));
}

try {
    $database->beginTransaction();

    $stmt_delete_importers = $database->prepare(
        'DELETE FROM transhipment_control_importers WHERE transhipment_control_id = :id'
    );
    $stmt_delete_importers->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_delete_importers->execute();

    $stmt_delete_inspectors = $database->prepare(
        'DELETE FROM transhipment_control_inspectors WHERE transhipment_control_id = :id'
    );
    $stmt_delete_inspectors->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_delete_inspectors->execute();

    $stmt_delete_control = $database->prepare(
        'DELETE FROM transhipment_controls WHERE id = :id LIMIT 1'
    );
    $stmt_delete_control->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_delete_control->execute();

    audit_log(
        'TRANSHIPMENT_CONTROL_DELETE',
        'transhipment_controls',
        $id,
        'Deleted transhipment control id=' . $id
    );

    $database->commit();

    $_SESSION['message'] = t('transhipment_controls', 'delete_success');
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }

    error_log('[TRANSHIPMENT_CONTROL_DELETE] ' . $exception->getMessage());
    $_SESSION['error'] = t('transhipment_controls', 'error_delete_failed');
}

redirect_to(url_for('/transhipment_controls/index.php'));
