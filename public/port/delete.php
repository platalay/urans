<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);

$database = Database::connect();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
    redirect_to(url_for('/port/index.php'));
}

$id = $_POST['id'] ?? '';

if (empty($id)) {
    redirect_to(url_for('/port/index.php'));
}

/* Check exists */

$sql_check = "
    SELECT id
    FROM ref_port
    WHERE id = :id
    LIMIT 1
";

$stmt_check = $database->prepare($sql_check);

$stmt_check->bindValue(':id', $id);

$stmt_check->execute();

$port = $stmt_check->fetch();

if (!$port) {

    redirect_to(url_for('/port/index.php'));

}

/* Hard Delete */

$sql_delete = "
    DELETE FROM ref_port
    WHERE id = :id
    LIMIT 1
";

$stmt_delete = $database->prepare($sql_delete);

$stmt_delete->bindValue(':id', $id);

$stmt_delete->execute();

$_SESSION['success_message'] =
    'ลบข้อมูลท่าเทียบเรือเรียบร้อยแล้ว';

redirect_to(url_for('/port/index.php'));