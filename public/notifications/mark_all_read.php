<?php
require_once dirname(__DIR__, 2) . '/private/initialize.php';

require_login();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false]);
    exit;
}

if (!csrf_verify($_POST['csrf_token'] ?? '')) {
    http_response_code(419);
    echo json_encode(['success' => false]);
    exit;
}

global $database;

$user_id = (int)$session->get_user_id();

$sql = "
    UPDATE system_notification_reads
    SET
        is_read = 1,
        read_at = NOW()
    WHERE user_id = ?
      AND is_read = 0
";

$stmt = $database->prepare($sql);
$stmt->execute([$user_id]);

echo json_encode([
    'success' => true,
    'updated' => $stmt->rowCount()
]);
