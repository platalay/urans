<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';
require_once PRIVATE_PATH . '/classes/SimpleXLSX.php';
use Shuchkin\SimpleXLSX;

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

function vessel_normalize_header($value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value);
    $value = preg_replace('/\s+/u', '_', $value);

    return strtolower((string) $value);
}

function vessel_cell_value(array $row, array $header_map, string $header): string
{
    if (!isset($header_map[$header])) {
        return '';
    }

    $value = $row[$header_map[$header]] ?? '';

    return trim((string) $value);
}

function vessel_import_reject(
    string $message,
    string $reason,
    string $message_type = 'warning',
    ?array $duplicate_batch_notice = null
): void {
    global $session;
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $message_type;

    if ($duplicate_batch_notice !== null) {
        $_SESSION['duplicate_batch_notice'] = $duplicate_batch_notice;
    }

    Audit::log(
        'VESSEL_IMPORT_REJECTED',
        'etl_import_batches',
        null,
        $reason
    );

    NotificationService::dispatch('VESSEL_IMPORT_REJECTED', [
        'actor_id' => $session->get_user_id(),
        'title'    => t('vessel', 'import_rejected_title'),
        'message' => sprintf(
            t('vessel', 'import_rejected_notification'),
            $reason
        ),
        'link_url' => url_for('/vessel/batches/index.php')
    ]);



    redirect_to(url_for('/vessel/import.php'));
}

function vessel_merge_batch_to_master(PDO $database, int $batch_id): array
{
    $change_condition = "
        TRIM(COALESCE(src.vessel_name, '')) <> TRIM(COALESCE(vm.vessel_name, ''))
        OR TRIM(COALESCE(src.owner_name, '')) <> TRIM(COALESCE(vm.owner_name, ''))
        OR TRIM(COALESCE(src.vessel_type, '')) <> TRIM(COALESCE(vm.vessel_type, ''))
        OR TRIM(COALESCE(src.flag_country, '')) <> TRIM(COALESCE(vm.flag_country, ''))
        OR TRIM(COALESCE(src.registry_id, '')) <> TRIM(COALESCE(vm.registry_id, ''))
        OR NOT (src.length_m <=> vm.length_m)
        OR NOT (src.width_m <=> vm.width_m)
        OR NOT (src.gross_tonnage_gt <=> vm.gross_tonnage_gt)
    ";

    $merge_source_subquery = "
        SELECT
            vs.license_no,
            vs.vessel_name,
            vs.owner_name,
            vs.vessel_type,
            vs.flag_country,
            vs.registry_id,
            vs.length_m,
            vs.width_m,
            vs.gross_tonnage_gt,
            vs.batch_id
        FROM vessel_snapshot vs
        INNER JOIN (
            SELECT
                license_no,
                MAX(row_no) AS latest_row_no
            FROM vessel_snapshot
                        WHERE batch_id = :batch_id_latest
              AND row_status IN ('OK', 'WARNING')
              AND license_no IS NOT NULL
              AND license_no <> ''
            GROUP BY license_no
        ) latest
            ON latest.license_no = vs.license_no
           AND latest.latest_row_no = vs.row_no
                WHERE vs.batch_id = :batch_id_filter
          AND vs.row_status IN ('OK', 'WARNING')
          AND vs.license_no IS NOT NULL
          AND vs.license_no <> ''
    ";

    $sql_source_count = "
        SELECT COUNT(*)
        FROM vessel_snapshot
        WHERE batch_id = :batch_id
          AND row_status IN ('OK', 'WARNING')
          AND license_no IS NOT NULL
          AND license_no <> ''
    ";
    $stmt_source_count = $database->prepare($sql_source_count);
    $stmt_source_count->execute([':batch_id' => $batch_id]);
    $source_rows = (int) $stmt_source_count->fetchColumn();

    $sql_merge_counts = "
        SELECT
            COUNT(*) AS latest_rows,
            SUM(vm.id IS NULL) AS inserted_rows,
            SUM(vm.id IS NOT NULL AND ({$change_condition})) AS updated_rows,
            SUM(vm.id IS NOT NULL AND NOT ({$change_condition})) AS unchanged_rows
        FROM (
            {$merge_source_subquery}
        ) src
        LEFT JOIN vessel_master vm
            ON vm.license_no = src.license_no
    ";
    $stmt_merge_counts = $database->prepare($sql_merge_counts);
    $stmt_merge_counts->execute([
        ':batch_id_latest' => $batch_id,
        ':batch_id_filter' => $batch_id,
    ]);
    $merge_counts = $stmt_merge_counts->fetch(PDO::FETCH_ASSOC) ?: [];

    $latest_rows = (int) ($merge_counts['latest_rows'] ?? 0);
    $inserted_rows = (int) ($merge_counts['inserted_rows'] ?? 0);
    $updated_rows = (int) ($merge_counts['updated_rows'] ?? 0);
    $unchanged_rows = (int) ($merge_counts['unchanged_rows'] ?? 0);
    $skipped_rows = max(0, $source_rows - $latest_rows);

    $sql_update_master = "
        UPDATE vessel_master vm
        INNER JOIN (
            {$merge_source_subquery}
        ) src
            ON src.license_no = vm.license_no
        SET
            vm.vessel_name = src.vessel_name,
            vm.owner_name = src.owner_name,
            vm.vessel_type = src.vessel_type,
            vm.flag_country = src.flag_country,
            vm.registry_id = src.registry_id,
            vm.length_m = src.length_m,
            vm.width_m = src.width_m,
            vm.gross_tonnage_gt = src.gross_tonnage_gt,
            vm.last_seen_batch_id = src.batch_id,
            vm.last_seen_at = NOW(),
            vm.updated_at = NOW()
        WHERE
            TRIM(COALESCE(src.vessel_name, ''))
                <> TRIM(COALESCE(vm.vessel_name, ''))
            OR TRIM(COALESCE(src.owner_name, ''))
                <> TRIM(COALESCE(vm.owner_name, ''))
            OR TRIM(COALESCE(src.vessel_type, ''))
                <> TRIM(COALESCE(vm.vessel_type, ''))
            OR TRIM(COALESCE(src.flag_country, ''))
                <> TRIM(COALESCE(vm.flag_country, ''))
            OR TRIM(COALESCE(src.registry_id, ''))
                <> TRIM(COALESCE(vm.registry_id, ''))
            OR NOT (src.length_m <=> vm.length_m)
            OR NOT (src.width_m <=> vm.width_m)
            OR NOT (src.gross_tonnage_gt <=> vm.gross_tonnage_gt)
    ";

    $stmt_update_master = $database->prepare($sql_update_master);
    $stmt_update_master->execute([
        ':batch_id_latest' => $batch_id,
        ':batch_id_filter' => $batch_id,
    ]);

    $sql_insert_master = "
        INSERT INTO vessel_master (
            license_no,
            vessel_name,
            owner_name,
            vessel_type,
            flag_country,
            registry_id,
            length_m,
            width_m,
            gross_tonnage_gt,
            source_system,
            data_status,
            first_seen_batch_id,
            last_seen_batch_id,
            last_seen_at,
            created_at,
            updated_at
        )
        SELECT
            src.license_no,
            src.vessel_name,
            src.owner_name,
            src.vessel_type,
            src.flag_country,
            src.registry_id,
            src.length_m,
            src.width_m,
            src.gross_tonnage_gt,
            'MYANMAR_REGISTRY',
            'ACTIVE',
            src.batch_id,
            src.batch_id,
            NOW(),
            NOW(),
            NOW()
        FROM (
            {$merge_source_subquery}
        ) src
        LEFT JOIN vessel_master vm
            ON vm.license_no = src.license_no
        WHERE vm.id IS NULL
    ";

    $stmt_insert_master = $database->prepare($sql_insert_master);
    $stmt_insert_master->execute([
        ':batch_id_latest' => $batch_id,
        ':batch_id_filter' => $batch_id,
    ]);

    $sql_delete_dqf_flags = "
        DELETE vdf
        FROM vessel_dqf_flag vdf
        INNER JOIN vessel_master vm
            ON vm.id = vdf.vessel_id
        INNER JOIN vessel_snapshot vs
            ON vs.license_no = vm.license_no
        WHERE vs.batch_id = :batch_id
          AND vs.row_status IN ('WARNING', 'ERROR')
    ";
    $stmt_delete_dqf_flags = $database->prepare($sql_delete_dqf_flags);
    $stmt_delete_dqf_flags->execute([':batch_id' => $batch_id]);

    $sql_insert_dqf_flags = "
        INSERT INTO vessel_dqf_flag (
            vessel_id,
            based_on_version_id,
            dqf_code,
            severity,
            score,
            evidence_json,
            detected_at,
            detected_by,
            is_active,
            created_at,
            updated_at
        )
        SELECT
            vm.id AS vessel_id,
            NULL AS based_on_version_id,
            SUBSTRING_INDEX(vs.error_message, ':', 1) AS dqf_code,
            CASE
                WHEN vs.row_status = 'ERROR' THEN 'HIGH'
                WHEN vs.row_status = 'WARNING' THEN 'WARN'
                ELSE 'INFO'
            END AS severity,
            CASE
                WHEN vs.row_status = 'ERROR' THEN 100
                WHEN vs.row_status = 'WARNING' THEN 50
                ELSE 0
            END AS score,
            JSON_OBJECT(
                'batch_id', vs.batch_id,
                'snapshot_id', vs.id,
                'row_no', vs.row_no,
                'license_no', vs.license_no,
                'vessel_name', vs.vessel_name,
                'row_status', vs.row_status,
                'message', vs.error_message
            ) AS evidence_json,
            NOW() AS detected_at,
            'SYSTEM' AS detected_by,
            1 AS is_active,
            NOW() AS created_at,
            NOW() AS updated_at
        FROM vessel_snapshot vs
        INNER JOIN vessel_master vm
            ON vm.license_no = vs.license_no
        WHERE vs.batch_id = :batch_id
          AND vs.row_status IN ('WARNING', 'ERROR')
          AND vs.error_message IS NOT NULL
          AND vs.error_message <> ''
    ";
    $stmt_insert_dqf_flags = $database->prepare($sql_insert_dqf_flags);
    $stmt_insert_dqf_flags->execute([':batch_id' => $batch_id]);

    return [
        'inserted_rows' => $inserted_rows,
        'updated_rows' => $updated_rows,
        'unchanged_rows' => $unchanged_rows,
        'skipped_rows' => $skipped_rows,
    ];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to(url_for('/vessel/import.php'));
}

if (!csrf_verify()) {
    vessel_import_reject(
        t('vessel', 'invalid_csrf'),
        'Rejected vessel import: invalid CSRF token.'
    );
}

if (!isset($_FILES['vessel_file']) || $_FILES['vessel_file']['error'] !== UPLOAD_ERR_OK) {
    vessel_import_reject(
        t('vessel', 'invalid_xlsx_file'),
        'Rejected vessel import: upload failed or missing file.'
    );
}

$file_name = $_FILES['vessel_file']['name'];
$file_tmp = $_FILES['vessel_file']['tmp_name'];
$extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

if ($extension !== 'xlsx') {
    vessel_import_reject(
        t('vessel', 'xlsx_only_allowed'),
        'Rejected vessel import: invalid extension for file ' . $file_name
    );
}

if ($file_tmp === '' || !is_uploaded_file($file_tmp)) {
    vessel_import_reject(
        t('vessel', 'invalid_xlsx_file'),
        'Rejected vessel import: temporary file not available for ' . $file_name
    );
}

$source_file_hash = hash_file('sha256', $file_tmp);

if ($source_file_hash === false) {
    error_log('Unable to calculate source_file_hash for vessel import.');
    vessel_import_reject(
        t('vessel', 'import_failed'),
        'Rejected vessel import: unable to calculate SHA-256 hash for ' . $file_name,
        'danger'
    );
}

error_log(sprintf(
    '[VESSEL_IMPORT_HASH] file_name=%s tmp_name=%s sha256=%s',
    $file_name,
    $file_tmp,
    $source_file_hash
));

$database = Database::connect();

$sql_duplicate = "
    SELECT id, source_file_name, imported_at
    FROM etl_import_batches
    WHERE source_file_hash = :source_file_hash
      AND data_type = 'VESSEL_REGISTRY'
      AND status IN ('SUCCESS', 'PARTIAL')
    ORDER BY id DESC
    LIMIT 1
";

$stmt_duplicate = $database->prepare($sql_duplicate);
$stmt_duplicate->execute([
    ':source_file_hash' => $source_file_hash,
]);

$existing_batch = $stmt_duplicate->fetch(PDO::FETCH_ASSOC);

if ($existing_batch) {
    error_log(sprintf(
        '[VESSEL_IMPORT_DUPLICATE] file_name=%s tmp_name=%s sha256=%s matched_batch_id=%d',
        $file_name,
        $file_tmp,
        $source_file_hash,
        (int) ($existing_batch['id'] ?? 0)
    ));

    vessel_import_reject(
        t('vessel', 'duplicate_file_message'),
        'Rejected vessel import: duplicate SHA-256 hash for file ' . $file_name,
        'warning',
        [
            'id' => (int) ($existing_batch['id'] ?? 0),
            'source_file_name' => (string) ($existing_batch['source_file_name'] ?? ''),
            'imported_at' => (string) ($existing_batch['imported_at'] ?? '-')
        ]
    );
}

$xlsx = SimpleXLSX::parse($file_tmp);

if (!$xlsx) {
    $parse_error = SimpleXLSX::parseError() ?: t('vessel', 'xlsx_parse_failed');
    vessel_import_reject(
        t('vessel', 'xlsx_parse_failed'),
        'Rejected vessel import: XLSX parse failed for ' . $file_name . ' | ' . $parse_error
    );
}

$rows = $xlsx->rows();

if (!is_array($rows) || count($rows) < 2) {
    vessel_import_reject(
        t('vessel', 'xlsx_no_data_rows'),
        'Rejected vessel import: no data rows found in file ' . $file_name
    );
}

$required_headers = [
    'id',
    'vessel_name',
    'owner_name',
    'license_no',
    'flag_country',
    'vessel_type',
    'registry_id',
    'length_m',
    'width_m',
    'gross_tonnage_gt'
];

$header_row = array_values((array) ($rows[0] ?? []));
$header_map = [];

foreach ($header_row as $index => $header_value) {
    $normalized_header = vessel_normalize_header($header_value);

    if ($normalized_header !== '' && !isset($header_map[$normalized_header])) {
        $header_map[$normalized_header] = $index;
    }
}

$missing_headers = [];

foreach ($required_headers as $required_header) {
    if (!isset($header_map[$required_header])) {
        $missing_headers[] = $required_header;
    }
}

if (!empty($missing_headers)) {
    vessel_import_reject(
        sprintf(
            t('vessel', 'missing_required_headers'),
            implode(', ', $missing_headers)
        ),
        'Rejected vessel import: missing required headers in file ' . $file_name . ' | ' . implode(', ', $missing_headers)
    );
}

try {
    $batch_id = null;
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

    $batch_id = (int) $database->lastInsertId();

    $row_no = 0;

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

    foreach (array_slice($rows, 1) as $row) {
        $row_no++;

        $vessel_name = vessel_cell_value($row, $header_map, 'vessel_name');
        $owner_name = vessel_cell_value($row, $header_map, 'owner_name');
        $license_no = vessel_cell_value($row, $header_map, 'license_no');
        $flag_country = vessel_cell_value($row, $header_map, 'flag_country');
        $vessel_type = vessel_cell_value($row, $header_map, 'vessel_type');
        $registry_id = vessel_cell_value($row, $header_map, 'registry_id');
        $length_m = vessel_cell_value($row, $header_map, 'length_m');
        $width_m = vessel_cell_value($row, $header_map, 'width_m');
        $gross_tonnage_gt = vessel_cell_value($row, $header_map, 'gross_tonnage_gt');
        $xlsx_id = vessel_cell_value($row, $header_map, 'id');

        $vessel_name = mb_convert_encoding($vessel_name, 'UTF-8', 'auto');
        $owner_name = mb_convert_encoding($owner_name, 'UTF-8', 'auto');
        $flag_country = mb_convert_encoding($flag_country, 'UTF-8', 'auto');
        $vessel_type = mb_convert_encoding($vessel_type, 'UTF-8', 'auto');

        $row_status = 'OK';
        $error_message = null;

        if ($license_no === '' || $vessel_name === '') {
            $row_status = 'ERROR';
            $error_message = 'license_no หรือ vessel_name ว่าง';
        }

        $raw_payload = [
            'xlsx_id' => $xlsx_id,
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

    $merge_result = vessel_merge_batch_to_master($database, $batch_id);
    $master_inserted_rows = (int) ($merge_result['inserted_rows'] ?? 0);
    $master_updated_rows = (int) ($merge_result['updated_rows'] ?? 0);
    $master_unchanged_rows = (int) ($merge_result['unchanged_rows'] ?? 0);
    $master_skipped_rows = max(0, $row_no - ($master_inserted_rows + $master_updated_rows + $master_unchanged_rows));
    $summary_note = sprintf(
        'master_upsert inserted=%d updated=%d unchanged=%d skipped=%d',
        $master_inserted_rows,
        $master_updated_rows,
        $master_unchanged_rows,
        $master_skipped_rows
    );

    $sql_update_batch = "
        UPDATE etl_import_batches
        SET
            status = :status,
            finished_at = NOW(),
            total_rows = :total_rows,
            success_rows = :success_rows,
            error_rows = :error_rows,
            warning_rows = :warning_rows,
            summary_note = :summary_note
        WHERE id = :id
    ";

    $stmt_update_batch = $database->prepare($sql_update_batch);
    $stmt_update_batch->execute([
        ':status' => $batch_status,
        ':total_rows' => $row_no,
        ':success_rows' => $success_rows,
        ':error_rows' => $failed_rows,
        ':warning_rows' => $warning_rows,
        ':summary_note' => $summary_note,
        ':id' => $batch_id
    ]);

    Audit::log(
        'VESSEL_MERGE',
        'etl_import_batches',
        $batch_id,
        sprintf(
            'Automatic vessel merge completed for batch #%d | inserted=%d updated=%d unchanged=%d skipped=%d',
            $batch_id,
            $master_inserted_rows,
            $master_updated_rows,
            $master_unchanged_rows,
            $master_skipped_rows
        )
    );

    $database->commit();

    Audit::log(
        'VESSEL_IMPORT',
        'etl_import_batches',
        (int) $batch_id,
        sprintf(
            'Vessel import completed for batch #%d | rows=%d ok=%d warning=%d error=%d | master_inserted=%d master_updated=%d master_unchanged=%d master_skipped=%d',
            (int) $batch_id,
            $row_no,
            $success_rows,
            $warning_rows,
            $failed_rows,
            $master_inserted_rows,
            $master_updated_rows,
            $master_unchanged_rows,
            $master_skipped_rows
        )
    );

    NotificationService::dispatch('VESSEL_IMPORT_COMPLETED', [
        'actor_id' => $session->get_user_id(),
        'title'    => t('vessel', 'import_completed_title'),
        'message' => sprintf(
            t('vessel', 'import_completed_notification'),
            (int) $batch_id,
            $master_inserted_rows,
            $master_updated_rows,
            $master_unchanged_rows,
            $master_skipped_rows
        ),
        'link_url' => url_for('/vessel/batches/view.php?id=' . (int) $batch_id)
    ]);

    $_SESSION['message'] = sprintf(
        t('vessel', 'upload_success_with_merge_summary'),
        $master_inserted_rows,
        $master_updated_rows,
        $master_unchanged_rows,
        $master_skipped_rows
    );
    $_SESSION['message_type'] = 'success';
    redirect_to(url_for('/vessel/batches/index.php'));

} catch (Throwable $e) {
    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }

    $is_duplicate_hash_exception = $e instanceof PDOException
        && stripos($e->getMessage(), 'uq_source_file_hash') !== false;

    if ($is_duplicate_hash_exception) {
        $stmt_duplicate = $database->prepare($sql_duplicate);
        $stmt_duplicate->execute([
            ':source_file_hash' => $source_file_hash,
        ]);
        $existing_batch = $stmt_duplicate->fetch(PDO::FETCH_ASSOC);

        error_log(sprintf(
            '[VESSEL_IMPORT_DUPLICATE_CONFLICT] file_name=%s tmp_name=%s sha256=%s matched_batch_id=%d',
            $file_name,
            $file_tmp,
            $source_file_hash,
            (int) ($existing_batch['id'] ?? 0)
        ));

        vessel_import_reject(
            t('vessel', 'duplicate_file_message'),
            'Rejected vessel import: duplicate hash conflict detected during insert for ' . $file_name,
            'warning',
            $existing_batch
                ? [
                    'id' => (int) ($existing_batch['id'] ?? 0),
                    'source_file_name' => (string) ($existing_batch['source_file_name'] ?? ''),
                    'imported_at' => (string) ($existing_batch['imported_at'] ?? '-')
                ]
                : null
        );
    }

    error_log(sprintf(
        '[VESSEL_IMPORT_ERROR] sqlstate=%s message=%s',
        (string) $e->getCode(),
        (string) $e->getMessage()
    ));

    if (!empty($batch_id)) {
        Audit::log(
            'VESSEL_MERGE',
            'etl_import_batches',
            (int) $batch_id,
            'Automatic vessel merge failed: ' . $e->getMessage()
        );
        NotificationService::dispatch('VESSEL_IMPORT_FAILED', [
            'actor_id' => $session->get_user_id(),
            'title'    => t('vessel', 'import_failed_title'),
            'message' => sprintf(
                t('vessel', 'import_failed_notification'),
                $file_name
            ),
            'link_url' => url_for('/vessel/batches/index.php')
        ]);
    }

    vessel_import_reject(
        t('vessel', 'import_failed'),
        'Rejected vessel import: unexpected error for ' . $file_name . ' | ' . $e->getMessage(),
        'danger'
    );
}