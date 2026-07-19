<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to(url_for('/vessel/import.php'));
}

if (!csrf_verify()) {
    $_SESSION['message'] = t('vessel', 'invalid_csrf');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/vessel/import.php'));
}

if (!isset($_FILES['vessel_file']) || $_FILES['vessel_file']['error'] !== UPLOAD_ERR_OK) {
    $_SESSION['message'] = t('vessel', 'invalid_csv_file');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/vessel/import.php'));
}

$file_name = $_FILES['vessel_file']['name'];
$file_tmp = $_FILES['vessel_file']['tmp_name'];
$extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

if ($extension !== 'csv') {
    $_SESSION['message'] = t('vessel', 'csv_only_allowed');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/vessel/import.php'));
}

if ($file_tmp === '' || !is_uploaded_file($file_tmp)) {
    $_SESSION['message'] = t('vessel', 'invalid_csv_file');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/vessel/import.php'));
}

$source_file_hash = hash_file('sha256', $file_tmp);

if ($source_file_hash === false) {
    error_log('Unable to calculate source_file_hash for vessel import.');
    $_SESSION['message'] = t('vessel', 'import_failed');
    $_SESSION['message_type'] = 'danger';
    redirect_to(url_for('/vessel/import.php'));
}

$database = Database::connect();

$sql_duplicate = "
    SELECT id, source_file_name, imported_at
    FROM etl_import_batches
    WHERE source_file_hash = ?
    LIMIT 1
";

$stmt_duplicate = $database->prepare($sql_duplicate);
$stmt_duplicate->execute([$source_file_hash]);

$existing_batch = $stmt_duplicate->fetch(PDO::FETCH_ASSOC);

if ($existing_batch) {
    $_SESSION['message'] = t('vessel', 'duplicate_file_message');
    $_SESSION['message_type'] = 'warning';
    $_SESSION['duplicate_batch_notice'] = [
        'id' => (int) ($existing_batch['id'] ?? 0),
        'source_file_name' => (string) ($existing_batch['source_file_name'] ?? ''),
        'imported_at' => (string) ($existing_batch['imported_at'] ?? '-')
    ];
    redirect_to(url_for('/vessel/import.php'));
}

try {
    $database->beginTransaction();

    $sql_batch = "
        INSERT INTO etl_import_batches (
            source_system,
            source_country_id,
            data_type,
            source_year,
            source_file_name,
            source_file_hash,
            status,
            started_at,
            created_at
        ) VALUES (
            :source_system,
            :source_country_id,
            :data_type,
            :source_year,
            :source_file_name,
            :source_file_hash,
            :status,
            NOW(),
            NOW()
        )
    ";

    $stmt_batch = $database->prepare($sql_batch);
    $stmt_batch->execute([
        ':source_system' => 'MYANMAR_REGISTRY',
        ':source_country_id' => 2,
        ':data_type' => 'VESSEL_REGISTRY',
        ':source_year' => date('Y'),
        ':source_file_name' => $file_name,
        ':source_file_hash' => $source_file_hash,
        ':status' => 'PENDING'
    ]);

    $batch_id = $database->lastInsertId();

    $handle = fopen($file_tmp, 'r');

    if (!$handle) {
        throw new RuntimeException(t('vessel', 'csv_open_failed'));
    }

    fgetcsv($handle);

    $row_no = 0;
    $success_rows = 0;
    $failed_rows = 0;

    $sql_snapshot = "
        INSERT INTO vessel_snapshot (
            batch_id,
            source_country_id,
            row_no,
            license_no,
            vessel_name,
            owner_name,
            vessel_type,
            flag_country,
            registry_id,
            length_m,
            width_m,
            gross_tonnage_gt,
            raw_payload_json,
            row_status,
            error_message,
            created_at
        ) VALUES (
            :batch_id,
            :source_country_id,
            :row_no,
            :license_no,
            :vessel_name,
            :owner_name,
            :vessel_type,
            :flag_country,
            :registry_id,
            :length_m,
            :width_m,
            :gross_tonnage_gt,
            :raw_payload_json,
            :row_status,
            :error_message,
            NOW()
        )
    ";

    $stmt_snapshot = $database->prepare($sql_snapshot);

    while (($row = fgetcsv($handle, 10000, ',')) !== false) {
        $row_no++;

        $vessel_name = trim($row[1] ?? '');
        $owner_name = trim($row[2] ?? '');
        $license_no = trim($row[3] ?? '');
        $flag_country = trim($row[4] ?? '');
        $vessel_type = trim($row[5] ?? '');
        $registry_id = trim($row[6] ?? '');
        $length_m = trim($row[7] ?? '');
        $width_m = trim($row[8] ?? '');
        $gross_tonnage_gt = trim($row[9] ?? '');

        $vessel_name = mb_convert_encoding($vessel_name, 'UTF-8', 'auto');
        $owner_name = mb_convert_encoding($owner_name, 'UTF-8', 'auto');
        $flag_country = mb_convert_encoding($flag_country, 'UTF-8', 'auto');
        $vessel_type = mb_convert_encoding($vessel_type, 'UTF-8', 'auto');

        $row_status = 'OK';
        $error_message = null;

        if ($license_no === '' || $vessel_name === '') {
            $row_status = 'ERROR';
            $error_message = 'license_no หรือ vessel_name ว่าง';
            $failed_rows++;
        } else {
            $success_rows++;
        }

        $raw_payload = [
            'csv_id' => trim($row[0] ?? ''),
            'vessel_name' => $vessel_name,
            'owner_name' => $owner_name,
            'license_no' => $license_no,
            'flag_country' => $flag_country,
            'vessel_type' => $vessel_type,
            'registry_id' => $registry_id,
            'length_m' => $length_m,
            'width_m' => $width_m,
            'gross_tonnage_gt' => $gross_tonnage_gt
        ];

        $raw_payload_json = json_encode($raw_payload, JSON_UNESCAPED_UNICODE);

        $stmt_snapshot->execute([
            ':batch_id' => $batch_id,
            ':source_country_id' => 2,
            ':row_no' => $row_no,
            ':license_no' => $license_no,
            ':vessel_name' => $vessel_name,
            ':owner_name' => $owner_name,
            ':vessel_type' => $vessel_type,
            ':flag_country' => $flag_country,
            ':registry_id' => $registry_id,
            ':length_m' => ($length_m !== '') ? $length_m : null,
            ':width_m' => ($width_m !== '') ? $width_m : null,
            ':gross_tonnage_gt' => ($gross_tonnage_gt !== '') ? $gross_tonnage_gt : null,
            ':raw_payload_json' => $raw_payload_json,
            ':row_status' => $row_status,
            ':error_message' => $error_message
        ]);
    }

    fclose($handle);

    $sql_dqf = "
        UPDATE vessel_snapshot
        SET
            row_status = 'ERROR',
            error_message = CASE
                WHEN license_no IS NULL OR license_no = '' THEN 'DQF-001: license_no ว่าง'
                WHEN vessel_name IS NULL OR vessel_name = '' THEN 'DQF-002: vessel_name ว่าง'
                WHEN length_m IS NULL OR length_m <= 0 THEN 'DQF-003: length_m ไม่ถูกต้อง'
                WHEN width_m IS NULL OR width_m <= 0 THEN 'DQF-004: width_m ไม่ถูกต้อง'
                WHEN length_m < width_m THEN 'DQF-006: length_m น้อยกว่า width_m'
                ELSE error_message
            END
        WHERE batch_id = :batch_id
        AND (
            license_no IS NULL OR license_no = ''
            OR vessel_name IS NULL OR vessel_name = ''
            OR length_m IS NULL OR length_m <= 0
            OR width_m IS NULL OR width_m <= 0
            OR length_m < width_m
        )
    ";

    $stmt_dqf = $database->prepare($sql_dqf);
    $stmt_dqf->execute([
        ':batch_id' => $batch_id
    ]);

    $sql_dqf_warning = "
        UPDATE vessel_snapshot
        SET
            row_status = 'WARNING',
            error_message = 'DQF-W001: gross_tonnage_gt ไม่มีข้อมูล'
        WHERE batch_id = :batch_id
        AND row_status = 'OK'
        AND (
            gross_tonnage_gt IS NULL
            OR gross_tonnage_gt <= 0
        )
    ";

    $stmt_dqf_warning = $database->prepare($sql_dqf_warning);
    $stmt_dqf_warning->execute([
        ':batch_id' => $batch_id
    ]);

    $sql_count = "
        SELECT
            COUNT(*) AS total_rows,
            SUM(row_status = 'OK') AS success_rows,
            SUM(row_status = 'WARNING') AS warning_rows,
            SUM(row_status = 'ERROR') AS error_rows
        FROM vessel_snapshot
        WHERE batch_id = :batch_id
    ";

    $stmt_count = $database->prepare($sql_count);
    $stmt_count->execute([
        ':batch_id' => $batch_id
    ]);

    $count_result = $stmt_count->fetch();

    $row_no = (int) $count_result['total_rows'];
    $success_rows = (int) $count_result['success_rows'];
    $failed_rows = (int) $count_result['error_rows'];
    $warning_rows = (int) $count_result['warning_rows'];
    $batch_status = ($failed_rows > 0) ? 'PARTIAL' : 'SUCCESS';

    $sql_update_batch = "
        UPDATE etl_import_batches
        SET
            status = :status,
            finished_at = NOW(),
            total_rows = :total_rows,
            success_rows = :success_rows,
            error_rows = :error_rows,
            warning_rows = :warning_rows
        WHERE id = :id
    ";

    $stmt_update_batch = $database->prepare($sql_update_batch);
    $stmt_update_batch->execute([
        ':status' => $batch_status,
        ':total_rows' => $row_no,
        ':success_rows' => $success_rows,
        ':error_rows' => $failed_rows,
        ':warning_rows' => $warning_rows,
        ':id' => $batch_id
    ]);

    $database->commit();

    $_SESSION['message'] = t('vessel', 'upload_success');
    $_SESSION['message_type'] = 'success';
    redirect_to(url_for('/vessel/batches/index.php'));

} catch (Throwable $e) {
    if (isset($handle) && is_resource($handle)) {
        fclose($handle);
    }

    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }

    $is_duplicate_exception = $e instanceof PDOException
        && ((string) $e->getCode() === '23000'
            || stripos($e->getMessage(), 'uq_source_file_hash') !== false);

    if ($is_duplicate_exception) {
        $stmt_duplicate = $database->prepare($sql_duplicate);
        $stmt_duplicate->execute([$source_file_hash]);
        $existing_batch = $stmt_duplicate->fetch(PDO::FETCH_ASSOC);

        $_SESSION['message'] = t('vessel', 'duplicate_file_message');
        $_SESSION['message_type'] = 'warning';

        if ($existing_batch) {
            $_SESSION['duplicate_batch_notice'] = [
                'id' => (int) ($existing_batch['id'] ?? 0),
                'source_file_name' => (string) ($existing_batch['source_file_name'] ?? ''),
                'imported_at' => (string) ($existing_batch['imported_at'] ?? '-')
            ];
        }

        redirect_to(url_for('/vessel/import.php'));
    }

    error_log($e->getMessage());

    $known_messages = [
        t('vessel', 'csv_open_failed'),
    ];

    $_SESSION['message'] = in_array($e->getMessage(), $known_messages, true)
        ? $e->getMessage()
        : t('vessel', 'import_failed');
    $_SESSION['message_type'] = 'danger';
    redirect_to(url_for('/vessel/import.php'));
}