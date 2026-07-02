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

$full_name = trim($_POST['full_name'] ?? '');
$email = trim($_POST['email'] ?? '');
$errors = [];

if (is_blank($full_name)) {
    $errors[] = 'Full Name is required.';
}

if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Email format is invalid.';
}

if ($email !== '' && !empty($errors) === false) {
    $existing_user = User::find_by_email_excluding_id($email, $user_id);
    if ($existing_user) {
        $errors[] = 'Email already exists.';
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
        set_flash_message('Your profile has been updated successfully.');
    } else {
        set_flash_message('Failed to update your profile.');
    }
} catch (Exception $e) {
    set_flash_message('Error updating profile: ' . $e->getMessage());
}

redirect_to(url_for('/profile/index.php'));
