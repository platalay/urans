<?php

require_once('../../private/initialize.php');

require_login();
require_roles(['superuser', 'admin']);

if (!is_post_request()) {
    redirect_to(url_for('/pps/import.php'));
}

if (!csrf_verify()) {
    $_SESSION['message'] = t('pps', 'invalid_csrf');
    redirect_to(url_for('/pps/import.php'));
}

if (
    !isset($_FILES['pps_file']) ||
    !is_array($_FILES['pps_file'])
) {
    $_SESSION['message'] = t('pps', 'file_required_message');
    redirect_to(url_for('/pps/import.php'));
}

$file = $_FILES['pps_file'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    $_SESSION['message'] = t('pps', 'upload_failed');
    redirect_to(url_for('/pps/import.php'));
}

$original_filename = basename($file['name']);
$tmp_name = $file['tmp_name'];
$file_size = (int) $file['size'];

$extension = strtolower(pathinfo($original_filename, PATHINFO_EXTENSION));

$allowed_extensions = ['xlsx'];

if (!in_array($extension, $allowed_extensions, true)) {
    $_SESSION['message'] = t('pps', 'invalid_file_message');
    redirect_to(url_for('/pps/import.php'));
}

$max_file_size = 20 * 1024 * 1024;

if ($file_size <= 0 || $file_size > $max_file_size) {
    $_SESSION['message'] = t('pps', 'file_too_large');
    redirect_to(url_for('/pps/import.php'));
}

if (!is_uploaded_file($tmp_name)) {
    $_SESSION['message'] = t('pps', 'invalid_upload');
    redirect_to(url_for('/pps/import.php'));
}

$file_hash = hash_file('sha256', $tmp_name);

if ($file_hash === false) {
    $_SESSION['message'] = t('pps', 'file_hash_failed');
    redirect_to(url_for('/pps/import.php'));
}

global $database;

$sql = "SELECT id, status
        FROM pps_import_batches
        WHERE file_hash = ?
          AND status IN ('PENDING', 'PROCESSING', 'COMPLETED')
        ORDER BY id DESC
        LIMIT 1";

$stmt = $database->prepare($sql);
$stmt->execute([$file_hash]);

$existing_batch = $stmt->fetch(PDO::FETCH_ASSOC);

if ($existing_batch) {
    $_SESSION['message'] = t('pps', 'duplicate_file');

    redirect_to(
        url_for('/pps/batches/view.php?id=' . (int) $existing_batch['id'])
    );
}

$upload_directory = PRIVATE_PATH . '/uploads/pps';

if (!is_dir($upload_directory)) {
    if (!mkdir($upload_directory, 0775, true)) {
        $_SESSION['message'] = t('pps', 'upload_directory_failed');
        redirect_to(url_for('/pps/import.php'));
    }
}

$stored_filename =
    'pps_' .
    date('Ymd_His') .
    '_' .
    bin2hex(random_bytes(4)) .
    '.' .
    $extension;

$destination = $upload_directory . '/' . $stored_filename;

if (!move_uploaded_file($tmp_name, $destination)) {
    $_SESSION['message'] = t('pps', 'save_file_failed');
    redirect_to(url_for('/pps/import.php'));
}

try {
    $sql = "INSERT INTO pps_import_batches (
                original_filename,
                stored_filename,
                file_hash,
                status,
                uploaded_by,
                created_at
            ) VALUES (
                ?,
                ?,
                ?,
                'PENDING',
                ?,
                NOW()
            )";

    $stmt = $database->prepare($sql);

    $stmt->execute([
        $original_filename,
        $stored_filename,
        $file_hash,
        $session->get_user_id()
    ]);

    $batch_id = (int) $database->lastInsertId();

    Audit::log(
        'PPS_IMPORT_CREATE',
        'pps_import_batches',
        $batch_id,
        'PPS import batch created: ' . $original_filename
    );

    $_SESSION['message'] = t('pps', 'upload_success');

    redirect_to(
        url_for('/pps/batches/view.php?id=' . $batch_id)
    );

} catch (Throwable $e) {

    if (is_file($destination)) {
        unlink($destination);
    }

    error_log($e->getMessage());

    $_SESSION['message'] = t('pps', 'batch_create_failed');

    redirect_to(url_for('/pps/import.php'));
}