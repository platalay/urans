<?php
require_once dirname(__DIR__, 2) . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

if (!$session->is_logged_in() || (int)$session->get_user_id() <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (!csrf_verify($_POST['csrf_token'] ?? '')) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'CSRF validation failed']);
    exit;
}

$user_id = (int)$session->get_user_id();
$updated_count = NotificationService::mark_all_as_read($user_id);

echo json_encode([
    'success' => true,
    'updated_count' => (int)$updated_count
]);
