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

$full_name = trim($_POST['full_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$errors = [];

if (is_blank($full_name)) {
    $errors[] = t('profile', 'full_name_required');
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = t('profile', 'invalid_email');
}

if ($email !== '' && !empty($errors) === false) {
    $existing_user = User::find_by_email_excluding_id($email, $user_id);
    if ($existing_user) {
        $errors[] = t('profile', 'email_exists');
    }
}

if (!empty($errors)) {
    set_flash_message(implode(' ', $errors));
    redirect_to(url_for('/profile/index.php'));
}

$args = [
    'full_name' => $full_name,
    'email' => $email,
];

try {
    $result = User::update($user_id, $args);

    if ($result) {
        audit_log(
            'PROFILE_UPDATE',
            'users',
            $session->get_user_id(),
            'User updated profile'
        );
        set_flash_message(t('profile', 'profile_updated_success'));
    } else {
        set_flash_message(t('profile', 'profile_updated_failed'));
    }
} catch (Exception $e) {
    set_flash_message(sprintf(t('profile', 'profile_updated_error'), $e->getMessage()));
}

redirect_to(url_for('/profile/index.php'));
