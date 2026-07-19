<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

if (!is_post_request()) {
    redirect_to(url_for('/admin/users/index.php'));
}

if (!csrf_verify()) {
    set_flash_message(t('users', 'invalid_csrf'));
    redirect_to(url_for('/admin/users/index.php'));
}

$id = $_POST['id'] ?? '';

if ($id === '' || !is_numeric($id)) {
    set_flash_message(t('users', 'invalid_user_id'));
    redirect_to(url_for('/admin/users/index.php'));
}

$user = User::find_by_id((int) $id);

if (!$user) {
    set_flash_message(t('users', 'user_not_found'));
    redirect_to(url_for('/admin/users/index.php'));
}

if ((int) $user['id'] === (int) $session->get_user_id()) {
    set_flash_message(t('users', 'cannot_delete_self'));
    redirect_to(url_for('/admin/users/index.php'));
}

try {
    $user_id = (int) $id;
    $user_display_name = $user->full_name ?: $user->username;
    $result = User::delete($user_id);

    if ($result) {
        Audit::log('USER_DELETE', 'users', $user_id, 'User deleted');
        NotificationService::dispatch('USER_DELETE', [
            'actor_id' => $session->get_user_id(),
            'message'  => 'ลบผู้ใช้งาน: ' . $user_display_name
        ]);
        set_flash_message(t('users', 'user_deleted_success'));
    } else {
        set_flash_message(t('users', 'unable_delete_user'));
    }
} catch (PDOException $e) {
    if (strpos($e->getMessage(), 'foreign key') !== false || strpos($e->getMessage(), '23000') !== false) {
        set_flash_message(t('users', 'user_has_relations'));
    } else {
        set_flash_message(t('users', 'unable_delete_user'));
    }
} catch (Exception $e) {
    set_flash_message(t('users', 'unable_delete_user'));
}

redirect_to(url_for('/admin/users/index.php'));
