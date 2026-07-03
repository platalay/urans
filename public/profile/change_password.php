<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

if (!is_post_request()) {
    redirect_to(url_for('/profile/index.php'));
}

if (!csrf_verify()) {
    set_flash_message('Invalid CSRF token.');
    redirect_to(url_for('/profile/index.php'));
}

$user_id = (int) $session->get_user_id();
$user = User::find_by_id($user_id);

if (!$user) {
    set_flash_message('Unable to find your profile.');
    redirect_to(url_for('/profile/index.php'));
}

$current_password = $_POST['current_password'] ?? '';
$new_password = $_POST['new_password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';
$errors = [];

if (is_blank($current_password)) {
    $errors[] = 'Current password is required.';
}

if (is_blank($new_password)) {
    $errors[] = 'New password is required.';
}

if (is_blank($confirm_password)) {
    $errors[] = 'Confirm password is required.';
}

if ($new_password !== '' && $confirm_password !== '' && $new_password !== $confirm_password) {
    $errors[] = 'New password and confirm password do not match.';
}

if ($new_password !== '' && strlen($new_password) < 8) {
    $errors[] = 'New password must be at least 8 characters.';
}

if ($current_password !== '' && !password_verify($current_password, $user['password_hash'] ?? '')) {
    $errors[] = 'Current password is incorrect.';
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
            'message'  => $display_name . ' เปลี่ยนรหัสผ่านของตนเอง'
        ]);

        set_flash_message('Password changed successfully.');
    } else {
        set_flash_message('Failed to change password.');
    }
} catch (Exception $e) {
    set_flash_message('Error changing password: ' . $e->getMessage());
}

redirect_to(url_for('/profile/index.php'));
