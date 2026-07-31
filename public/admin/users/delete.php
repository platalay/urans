<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

header('Content-Type: application/json; charset=utf-8');

function users_status_respond(array $payload, int $status_code = 200): void
{
    http_response_code($status_code);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if (!is_post_request()) {
    users_status_respond([
        'success' => false,
        'message' => t('users', 'invalid_request'),
    ], 405);
}

if (!csrf_verify()) {
    users_status_respond([
        'success' => false,
        'message' => t('users', 'invalid_csrf'),
    ], 419);
}

$id = $_POST['id'] ?? '';
$action = strtolower(trim((string) ($_POST['action'] ?? 'deactivate')));

if ($id === '' || !is_numeric($id)) {
    users_status_respond([
        'success' => false,
        'message' => t('users', 'invalid_user_id'),
    ], 422);
}

if ($action !== 'deactivate' && $action !== 'reactivate') {
    users_status_respond([
        'success' => false,
        'message' => t('users', 'invalid_request'),
    ], 422);
}

$user = User::find_by_id((int) $id);

if (!$user) {
    users_status_respond([
        'success' => false,
        'message' => t('users', 'user_not_found'),
    ], 404);
}

if ((int) $user['id'] === (int) $session->get_user_id()) {
    users_status_respond([
        'success' => false,
        'message' => t('users', 'cannot_deactivate_self'),
    ], 422);
}

try {
    $user_id = (int) $id;
    $user_display_name = trim((string) ($user['full_name'] ?? '')) !== ''
        ? (string) $user['full_name']
        : (string) ($user['username'] ?? '');

    $target_status = $action === 'deactivate' ? 0 : 1;

    $result = User::update($user_id, [
        'is_active' => $target_status,
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    if ($result) {
        $event_code = $action === 'deactivate' ? 'USER_DEACTIVATED' : 'USER_REACTIVATED';
        $message = $action === 'deactivate'
            ? t('users', 'user_deactivated_success')
            : t('users', 'user_reactivated_success');

        Audit::log($event_code, 'users', $user_id, $action . ' user account');
        NotificationService::dispatch($event_code, [
            'actor_id' => $session->get_user_id(),
            'message'  => ($action === 'deactivate' ? 'ปิดใช้งานผู้ใช้งาน: ' : 'เปิดใช้งานผู้ใช้งาน: ') . $user_display_name
        ]);

        users_status_respond([
            'success' => true,
            'message' => $message,
        ]);
    } else {
        users_status_respond([
            'success' => false,
            'message' => t('users', 'unable_change_status'),
        ], 500);
    }
} catch (PDOException $e) {
    users_status_respond([
        'success' => false,
        'message' => t('users', 'unable_change_status'),
    ], 500);
} catch (Exception $e) {
    users_status_respond([
        'success' => false,
        'message' => t('users', 'unable_change_status'),
    ], 500);
}
