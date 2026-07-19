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

if (!isset($_FILES['profile_photo']) || $_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) {
    set_flash_message(t('profile', 'invalid_image_file'));
    redirect_to(url_for('/profile/index.php'));
}

$uploaded_file = $_FILES['profile_photo'];
$allowed_extensions = ['jpg', 'jpeg', 'png'];
$allowed_mime_types = ['image/jpeg', 'image/png'];
$max_file_size = 2 * 1024 * 1024;

$extension = strtolower(pathinfo($uploaded_file['name'], PATHINFO_EXTENSION));
$mime_type = $_FILES['profile_photo']['type'] ?? '';

if (!in_array($extension, $allowed_extensions, true)) {
    set_flash_message(t('profile', 'allowed_image_extensions'));
    redirect_to(url_for('/profile/index.php'));
}

if (!in_array($mime_type, $allowed_mime_types, true)) {
    set_flash_message(t('profile', 'allowed_image_mime'));
    redirect_to(url_for('/profile/index.php'));
}

if ((int) $uploaded_file['size'] > $max_file_size) {
    set_flash_message(t('profile', 'max_file_size'));
    redirect_to(url_for('/profile/index.php'));
}

$upload_dir = PUBLIC_PATH . '/uploads/profile';
if (!is_dir($upload_dir)) {
    if (!mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
        set_flash_message(t('profile', 'upload_dir_failed'));
        redirect_to(url_for('/profile/index.php'));
    }
}

$new_filename = 'user_' . $user_id . '_' . time() . '.' . $extension;
$target_path = $upload_dir . '/' . $new_filename;

if (!move_uploaded_file($uploaded_file['tmp_name'], $target_path)) {
    set_flash_message(t('profile', 'upload_photo_failed'));
    redirect_to(url_for('/profile/index.php'));
}

$previous_profile_image = trim($user['profile_image'] ?? '');
$previous_profile_path = '';

if ($previous_profile_image !== '' && $previous_profile_image !== 'default-user.svg') {
    $previous_profile_path = $upload_dir . '/' . $previous_profile_image;
}

try {
    $result = User::update($user_id, [
        'profile_image' => $new_filename,
    ]);

    if ($result) {
        audit_log(
            'PROFILE_PHOTO_UPDATE',
            'users',
            $session->get_user_id(),
            'User updated profile photo'
        );

        if ($previous_profile_path !== '' && file_exists($previous_profile_path)) {
            @unlink($previous_profile_path);
        }

        set_flash_message(t('profile', 'photo_uploaded_success'));
    } else {
        @unlink($target_path);
        set_flash_message(t('profile', 'save_photo_failed'));
    }
} catch (Exception $e) {
    @unlink($target_path);
    set_flash_message(sprintf(t('profile', 'photo_uploaded_error'), $e->getMessage()));
}

redirect_to(url_for('/profile/index.php'));
