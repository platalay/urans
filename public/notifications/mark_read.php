<?php require_once('../../private/initialize.php'); ?>

<?php

require_login();

header('Content-Type: application/json; charset=utf-8');

$user_id = $session->get_user_id();
$system_notification_id = $_POST['id'] ?? null;

if (!$system_notification_id) {
    echo json_encode([
        'success' => false,
        'message' => t('topbar', 'missing_notification_id')
    ]);
    exit;
}

$result = NotificationService::mark_as_read($system_notification_id, $user_id);

echo json_encode([
    'success' => $result
]);
exit;