<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['neighboring','admin','liaison','superuser','inspector']);

$page_title = 'Vessel Import Errors';
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js')
];

$database = Database::connect();

$batch_id = $_GET['batch_id'] ?? null;

if (!$batch_id) {
    redirect_to(url_for('/neighboring/vessel/batch_history.php'));
}

$sql_batch = "
    SELECT *
    FROM etl_import_batches
    WHERE id = :id
";

$stmt_batch = $database->prepare($sql_batch);
$stmt_batch->execute([
    ':id' => $batch_id
]);

$batch = $stmt_batch->fetch();

if (!$batch) {
    redirect_to(url_for('/neighboring/vessel/batch_history.php'));
}

$sql = "
    SELECT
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
        row_status,
        error_message,
        raw_payload_json,
        created_at
    FROM vessel_snapshot
    WHERE batch_id = :batch_id
      AND row_status = 'WARNING'
    ORDER BY row_no ASC
";

$stmt = $database->prepare($sql);
$stmt->execute([
    ':batch_id' => $batch_id
]);

$errors = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        Vessel Import Warnings
    </h1>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-danger">
                Batch Warning Summary
            </h6>
        </div>

        <div class="card-body">
            <p class="mb-1"><strong>Batch ID:</strong> <?php echo h($batch['id']); ?></p>
            <p class="mb-1"><strong>Source:</strong> <?php echo h($batch['source_system']); ?></p>
            <p class="mb-1"><strong>File:</strong> <?php echo h($batch['source_file_name']); ?></p>
            <p class="mb-1"><strong>Status:</strong> <?php echo h($batch['status']); ?></p>
            <p class="mb-0">
                <strong>Total:</strong> <?php echo h($batch['total_rows']); ?> |

                <strong class="text-success">
                    Success:
                </strong>
                <?php echo h($batch['success_rows']); ?> |

                <strong class="text-warning">
                    Warning:
                </strong>
                <?php echo h($batch['warning_rows']); ?> |

                <strong class="text-danger">
                    Error:
                </strong>
                <?php echo h($batch['error_rows']); ?>
            </p>
        </div>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-danger">
                Warnings Records
            </h6>

            <div>
                <a href="<?php echo url_for('/vessel/snapshot.php?batch_id=' . urlencode($batch_id)); ?>" class="btn btn-sm btn-info">
                    Snapshot
                </a>

                <a href="<?php echo url_for('/vessel/batch_history.php'); ?>" class="btn btn-sm btn-secondary">
                    Back
                </a>
            </div>
        </div>

        <div class="card-body">

            <?php if (empty($errors)) { ?>

                <div class="alert alert-success mb-0">
                    ไม่พบข้อมูลผิดพลาดใน Batch นี้
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered" id="errorsTable" width="100%" cellspacing="0">

                        <thead>
                            <tr>
                                <th>Row</th>
                                <th>License No</th>
                                <th>Vessel Name</th>
                                <th>Owner</th>
                                <th>Type</th>
                                <th>Flag</th>
                                <th>Registry ID</th>
                                <th>Length</th>
                                <th>Width</th>
                                <th>GT</th>
                                <th>Error Message</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($errors as $row) { ?>
                                <tr>
                                    <td><?php echo h($row['row_no']); ?></td>
                                    <td><?php echo h($row['license_no']); ?></td>
                                    <td><?php echo h($row['vessel_name']); ?></td>
                                    <td><?php echo h($row['owner_name']); ?></td>
                                    <td><?php echo h($row['vessel_type']); ?></td>
                                    <td><?php echo h($row['flag_country']); ?></td>
                                    <td><?php echo h($row['registry_id']); ?></td>
                                    <td><?php echo h($row['length_m']); ?></td>
                                    <td><?php echo h($row['width_m']); ?></td>
                                    <td><?php echo h($row['gross_tonnage_gt']); ?></td>
                                    <td class="text-danger"><?php echo h($row['error_message']); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>

                    </table>

                </div>

            <?php } ?>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(document).ready(function () {
    $('#errorsTable').DataTable({
        order: [[0, 'asc']],
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        language: {
            search: "ค้นหา:",
            lengthMenu: "แสดง _MENU_ รายการ",
            info: "แสดง _START_ ถึง _END_ จาก _TOTAL_ รายการ",
            infoEmpty: "ไม่มีข้อมูล",
            zeroRecords: "ไม่พบข้อมูล",
            paginate: {
                first: "หน้าแรก",
                last: "หน้าสุดท้าย",
                next: "ถัดไป",
                previous: "ก่อนหน้า"
            }
        }
    });
});
</script>