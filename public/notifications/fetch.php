<?php require_once('../../private/initialize.php'); ?>

<?php

require_login();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$user_id =  $session->get_user_id() ?? null;

if (!$user_id) {
    echo json_encode([
        'success' => false,
        'message' => t('common', 'unauthorized')
    ]);
    exit;
}

$count = NotificationService::unread_count($user_id);
$items = NotificationService::latest($user_id, 5);

echo json_encode([
    'success' => true,
    'count' => $count,
    'items' => $items
]);
exit;