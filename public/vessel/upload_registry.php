<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['neighboring','liaison']);

$page_title = 'Upload Vessel Registry';
$show_top_search = false;
$show_notifications = true;
$extra_css = [];
$extra_js = [];

$message = '';
$error = '';

/*
|--------------------------------------------------------------------------
| Merge Snapshot to Master
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'merge_master') {

    $database = Database::connect();
    $merge_batch_id = $_POST['batch_id'] ?? null;

    try {
        $database->beginTransaction();

        $sql_merge = "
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
                license_no,
                vessel_name,
                owner_name,
                vessel_type,
                flag_country,
                registry_id,
                length_m,
                width_m,
                gross_tonnage_gt,
                'MYANMAR_REGISTRY',
                'ACTIVE',
                batch_id,
                batch_id,
                NOW(),
                NOW(),
                NOW()
            FROM vessel_snapshot
            WHERE batch_id = :batch_id
              AND row_status IN ('OK','WARNING')
              AND license_no IS NOT NULL
              AND license_no <> ''
            ON DUPLICATE KEY UPDATE
                vessel_name = VALUES(vessel_name),
                owner_name = VALUES(owner_name),
                vessel_type = VALUES(vessel_type),
                flag_country = VALUES(flag_country),
                registry_id = VALUES(registry_id),
                length_m = VALUES(length_m),
                width_m = VALUES(width_m),
                gross_tonnage_gt = VALUES(gross_tonnage_gt),
                last_seen_batch_id = VALUES(last_seen_batch_id),
                last_seen_at = NOW(),
                updated_at = NOW()
        ";

        $stmt_merge = $database->prepare($sql_merge);
        $stmt_merge->execute([
            ':batch_id' => $merge_batch_id
        ]);

        $affected = $stmt_merge->rowCount();


        /*
        |--------------------------------------------------------------------------
        | Insert Vessel DQF Flags After Merge
        |--------------------------------------------------------------------------
        | บันทึก DQF รายเรือจาก vessel_snapshot ไปยัง vessel_dqf_flag
        | เฉพาะรายการที่สามารถ match กับ vessel_master ผ่าน license_no ได้
        |--------------------------------------------------------------------------
        */

        /* ลบ flag เดิมของ batch นี้ก่อน กันซ้ำเวล merge ซ้ำ */
        $sql_delete_dqf_flags = "
            DELETE vdf
            FROM vessel_dqf_flag vdf
            INNER JOIN vessel_master vm
                ON vm.id = vdf.vessel_id
            INNER JOIN vessel_snapshot vs
                ON vs.license_no = vm.license_no
            WHERE vs.batch_id = :batch_id
            AND vs.row_status IN ('WARNING','ERROR')
        ";

        $stmt_delete_dqf_flags = $database->prepare($sql_delete_dqf_flags);
        $stmt_delete_dqf_flags->execute([
            ':batch_id' => $merge_batch_id
        ]);

        /* เพิ่ม flag ใหม่ */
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
            AND vs.row_status IN ('WARNING','ERROR')
            AND vs.error_message IS NOT NULL
            AND vs.error_message <> ''
        ";

        $stmt_insert_dqf_flags = $database->prepare($sql_insert_dqf_flags);
        $stmt_insert_dqf_flags->execute([
            ':batch_id' => $merge_batch_id
        ]);

        $database->commit();

        $message = "Merge เข้า vessel_master สำเร็จ Batch ID: {$merge_batch_id} | จำนวนรายการที่กระทบ {$affected}";

    } catch (Exception $e) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }

        $error = $e->getMessage();
    }
}




/*
|--------------------------------------------------------------------------
| Upload CSV
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST['action'])) {

    if (!isset($_FILES['vessel_file']) || $_FILES['vessel_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'กรุณาเลือกไฟล์ CSV ให้ถูกต้อง';
    }

    if (empty($error)) {
        $file_name = $_FILES['vessel_file']['name'];
        $file_tmp  = $_FILES['vessel_file']['tmp_name'];
        $extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if ($extension !== 'csv') {
            $error = 'อนุญาตเฉพาะไฟล์ .csv เท่านั้น';
        }
    }

    if (empty($error)) {

        $database = Database::connect();

        try {
            $database->beginTransaction();

            $sql_batch = "
                INSERT INTO etl_import_batches (
                    source_system,
                    source_country_id,
                    data_type,
                    source_year,
                    source_file_name,
                    status,
                    started_at,
                    created_at
                ) VALUES (
                    :source_system,
                    :source_country_id,
                    :data_type,
                    :source_year,
                    :source_file_name,
                    :status,
                    NOW(),
                    NOW()
                )
            ";

            $stmt_batch = $database->prepare($sql_batch);
            $stmt_batch->execute([
                ':source_system'     => 'MYANMAR_REGISTRY',
                ':source_country_id' => 2,
                ':data_type'         => 'VESSEL_REGISTRY',
                ':source_year'       => date('Y'),
                ':source_file_name'  => $file_name,
                ':status'            => 'PENDING'
            ]);

            $batch_id = $database->lastInsertId();

            $handle = fopen($file_tmp, 'r');

            if (!$handle) {
                throw new Exception('ไม่สามารถเปิดไฟล์ CSV ได้');
            }

            fgetcsv($handle); // skip header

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

            while (($row = fgetcsv($handle, 10000, ",")) !== false) {

                $row_no++;

                $vessel_name      = trim($row[1] ?? '');
                $owner_name       = trim($row[2] ?? '');
                $license_no       = trim($row[3] ?? '');
                $flag_country     = trim($row[4] ?? '');
                $vessel_type      = trim($row[5] ?? '');
                $registry_id      = trim($row[6] ?? '');
                $length_m         = trim($row[7] ?? '');
                $width_m          = trim($row[8] ?? '');
                $gross_tonnage_gt = trim($row[9] ?? '');

                $vessel_name  = mb_convert_encoding($vessel_name, 'UTF-8', 'auto');
                $owner_name   = mb_convert_encoding($owner_name, 'UTF-8', 'auto');
                $flag_country = mb_convert_encoding($flag_country, 'UTF-8', 'auto');
                $vessel_type  = mb_convert_encoding($vessel_type, 'UTF-8', 'auto');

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
                    'csv_id'             => trim($row[0] ?? ''),
                    'vessel_name'        => $vessel_name,
                    'owner_name'         => $owner_name,
                    'license_no'         => $license_no,
                    'flag_country'       => $flag_country,
                    'vessel_type'        => $vessel_type,
                    'registry_id'        => $registry_id,
                    'length_m'           => $length_m,
                    'width_m'            => $width_m,
                    'gross_tonnage_gt'   => $gross_tonnage_gt
                ];

                $raw_payload_json = json_encode($raw_payload, JSON_UNESCAPED_UNICODE);

                $stmt_snapshot->execute([
                    ':batch_id'         => $batch_id,
                    ':source_country_id'=> 2,
                    ':row_no'           => $row_no,
                    ':license_no'       => $license_no,
                    ':vessel_name'      => $vessel_name,
                    ':owner_name'       => $owner_name,
                    ':vessel_type'      => $vessel_type,
                    ':flag_country'     => $flag_country,
                    ':registry_id'      => $registry_id,
                    ':length_m'         => ($length_m !== '') ? $length_m : null,
                    ':width_m'          => ($width_m !== '') ? $width_m : null,
                    ':gross_tonnage_gt' => ($gross_tonnage_gt !== '') ? $gross_tonnage_gt : null,
                    ':raw_payload_json' => $raw_payload_json,
                    ':row_status'       => $row_status,
                    ':error_message'    => $error_message
                ]);
            }

            fclose($handle);

            /*
            |--------------------------------------------------------------------------
            | Run Basic DQF error
            |--------------------------------------------------------------------------
            */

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


            /*
            |--------------------------------------------------------------------------
            | DQF WARNING RULES
            |--------------------------------------------------------------------------
            */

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

            /*
            |--------------------------------------------------------------------------
            | Recount After DQF
            |--------------------------------------------------------------------------
            */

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
                ':status'       => $batch_status,
                ':total_rows'   => $row_no,
                ':success_rows' => $success_rows,
                ':error_rows'  => $failed_rows,
                ':warning_rows' => $warning_rows,
                ':id'           => $batch_id
            ]);

            $database->commit();
            redirect_to(url_for('/vessel/batch_history.php'));
            //$message = "Upload สำเร็จ Batch ID: {$batch_id} | ทั้งหมด {$row_no} แถว | สำเร็จ {$success_rows} | คำเตือน {$warning_rows} | ผิดพลาด {$failed_rows}";

        } catch (Exception $e) {

            if (isset($database) && $database->inTransaction()) {
                $database->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">Upload Vessel Registry</h1>

    <?php if (!empty($message)) { ?>
        <div class="alert alert-success">
            <?php echo h($message); ?>
        </div>
    <?php } ?>


    <?php if (!empty($message) && isset($batch_id)) { ?>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-danger">
                Error Records
            </h6>
        </div>
        <form method="POST" class="mb-4">
            <input type="hidden" name="action" value="merge_master">
            <input type="hidden" name="batch_id" value="<?php echo h($batch_id); ?>">

            <button type="submit" class="btn btn-success">
                <i class="fas fa-database"></i>
                Merge to Vessel Master
            </button>
        </form>

        <div class="card-body">

            <?php

            $sql_error = "
                SELECT
                    row_no,
                    vessel_name,
                    license_no,
                    error_message
                FROM vessel_snapshot
                WHERE batch_id = :batch_id
                AND row_status = 'ERROR'
                ORDER BY row_no ASC
            ";

            $stmt_error = $database->prepare($sql_error);

            $stmt_error->execute([
                ':batch_id' => $batch_id
            ]);

            $error_rows_data = $stmt_error->fetchAll();

            ?>

            <?php if (empty($error_rows_data)) { ?>

                <div class="alert alert-success mb-0">
                    ไม่พบข้อมูลผิดพลาด
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered">

                        <thead class="thead-light">
                            <tr>
                                <th>Row</th>
                                <th>Vessel Name</th>
                                <th>License No</th>
                                <th>Error</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($error_rows_data as $item) { ?>

                                <tr>
                                    <td><?php echo h($item['row_no']); ?></td>
                                    <td><?php echo h($item['vessel_name']); ?></td>
                                    <td><?php echo h($item['license_no']); ?></td>
                                    <td class="text-danger">
                                        <?php echo h($item['error_message']); ?>
                                    </td>
                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            <?php } ?>

        </div>

    </div>

    <?php } ?>


    <?php if (!empty($error)) { ?>
        <div class="alert alert-danger">
            <?php echo h($error); ?>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Upload CSV File</h6>
        </div>

        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">

                <div class="form-group">
                    <label>CSV File</label>
                    <input
                        type="file"
                        name="vessel_file"
                        class="form-control"
                        accept=".csv"
                        required
                    >
                    <small class="form-text text-muted">
                        รูปแบบคอลัมน์: id, vessel_name, owner_name, license_no, flag_country, vessel_type, registry_id, length_m, width_m, gross_tonnage_gt
                    </small>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-upload"></i>
                    Upload
                </button>

            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>