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

$sql = "
    DELETE FROM notification_preliminary_weight
    WHERE id = :id
    LIMIT 1
";

$stmt = $database->prepare($sql);

$stmt->bindValue(':id', $id);

$stmt->execute();

redirect_to(
    url_for('/inspector/preliminary_weight/index.php')
);