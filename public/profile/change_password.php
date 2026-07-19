<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

if (!is_post_request()) {
    redirect_to(url_for('/profile/index.php'));
}

if (!csrf_verify()) {
    set_flash_message(t('profile', 'invalid_csrf'));
    redirect_to(url_for('/profile/index.php'));
}

$user_id = (int) $session->get_user_id();
$user = User::find_by_id($user_id);

if (!$user) {
    set_flash_message(t('profile', 'profile_not_found'));
    redirect_to(url_for('/profile/index.php'));
}

$current_password = $_POST['current_password'] ?? '';
$new_password = $_POST['new_password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';
$errors = [];

if (is_blank($current_password)) {
    $errors[] = t('profile', 'current_password_required');
}

if (is_blank($new_password)) {
    $errors[] = t('profile', 'new_password_required');
}

if (is_blank($confirm_password)) {
    $errors[] = t('profile', 'confirm_password_required');
}

if ($new_password !== '' && $confirm_password !== '' && $new_password !== $confirm_password) {
    $errors[] = t('profile', 'password_mismatch');
}

if ($new_password !== '' && strlen($new_password) < 8) {
    $errors[] = t('profile', 'password_min_length');
}

if ($current_password !== '' && !password_verify($current_password, $user['password_hash'] ?? '')) {
    $errors[] = t('profile', 'current_password_incorrect');
}

if (!empty($errors)) {
    set_flash_message(implode(' ', $errors));
    redirect_to(url_for('/profile/index.php'));
}

$new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);

try {
    $result = User::update($user_id, [
        'password_hash' => $new_password_hash,
    ]);

    if ($result) {
        audit_log(
            'PASSWORD_CHANGE',
            'users',
            $session->get_user_id(),
            'User changed password'
        );
        $display_name = $session->full_name ?: $session->username;
        NotificationService::dispatch('PASSWORD_CHANGE', [
            'actor_id' => $session->get_user_id(),
            'message'  => sprintf(t('profile', 'notification_password_change'), $display_name)
        ]);

        set_flash_message(t('profile', 'password_changed_success'));
    } else {
        set_flash_message(t('profile', 'password_changed_failed'));
    }
} catch (Exception $e) {
    set_flash_message(sprintf(t('profile', 'password_changed_error'), $e->getMessage()));
}

redirect_to(url_for('/profile/index.php'));
