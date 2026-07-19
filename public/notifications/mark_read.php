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
$system_notification_id = (int)($_POST['system_notification_id'] ?? 0);

if ($system_notification_id <= 0) {
    http_response_code(422);
    echo json_encode(['success' => false]);
    exit;
}

$sql = "
    UPDATE system_notification_reads
    SET
        is_read = 1,
        read_at = NOW()
    WHERE system_notification_id = ?
      AND user_id = ?
";

$stmt = $database->prepare($sql);
$stmt->execute([$system_notification_id, $user_id]);

if ($stmt->rowCount() === 0) {
    $check_sql = "
        SELECT id
        FROM system_notification_reads
        WHERE system_notification_id = ?
          AND user_id = ?
          AND is_read = 1
        LIMIT 1
    ";

    $check = $database->prepare($check_sql);
    $check->execute([$system_notification_id, $user_id]);

    if (!$check->fetchColumn()) {
        http_response_code(404);
        echo json_encode(['success' => false]);
        exit;
    }
}

echo json_encode(['success' => true]);
