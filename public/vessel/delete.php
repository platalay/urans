<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$database = Database::connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

$sql_check = "
    SELECT id
    FROM vessel_master
    WHERE id = :id
      AND deleted_at IS NULL
    LIMIT 1
";
$stmt_check = $database->prepare($sql_check);
$stmt_check->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_check->execute();
$row = $stmt_check->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

$sql_delete = "
    UPDATE vessel_master
    SET
        deleted_at = NOW(),
        data_status = 'INACTIVE',
        updated_at = NOW()
    WHERE id = :id
      AND deleted_at IS NULL
    LIMIT 1
";
$stmt_delete = $database->prepare($sql_delete);
$stmt_delete->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_delete->execute();

Audit::log('VESSEL_DELETE', 'vessel_master', $id, 'Vessel soft-deleted');

$_SESSION['success_message'] = t('vessel', 'deleted_success');
redirect_to(url_for('/vessel/vessel_master.php'));
