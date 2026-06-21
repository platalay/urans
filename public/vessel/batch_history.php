<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['neighboring','admin','liaison','superuser','inspector']);

$page_title = 'ETL Batch History';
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

$sql = "
    SELECT
        id,
        source_system,
        source_country_id,
        data_type,
        source_year,
        source_file_name,
        status,
        total_rows,
        success_rows,
        error_rows,
        warning_rows,
        started_at,
        finished_at,
        created_at
    FROM etl_import_batches
    ORDER BY id DESC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$batches = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        ETL Batch History
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                Import Batch History
            </h6>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered" id="batchHistoryTable" width="100%" cellspacing="0">

                    <thead>
                        <tr>
                            <th>Batch ID</th>
                            <th>Source</th>
                            <th>Data Type</th>
                            <th>Year</th>
                            <th>File Name</th>
                            <th>Status</th>
                            <th>Total</th>
                            <th>Success</th>
                            <th>Warning</th>
                            <th>Error</th>
                            <th>Started</th>
                            <th>Finished</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($batches as $batch) { ?>

                            <tr>
                                <td><?php echo h($batch['id']); ?></td>

                                <td><?php echo h($batch['source_system']); ?></td>

                                <td><?php echo h($batch['data_type']); ?></td>

                                <td><?php echo h($batch['source_year']); ?></td>

                                <td><?php echo h($batch['source_file_name']); ?></td>

                                <td>
                                    <?php if ($batch['status'] === 'SUCCESS') { ?>
                                        <span class="badge badge-success">SUCCESS</span>
                                    <?php } elseif ($batch['status'] === 'PARTIAL') { ?>
                                        <span class="badge badge-warning">PARTIAL</span>
                                    <?php } elseif ($batch['status'] === 'FAILED') { ?>
                                        <span class="badge badge-danger">FAILED</span>
                                    <?php } elseif ($batch['status'] === 'PENDING') { ?>
                                        <span class="badge badge-secondary">PENDING</span>
                                    <?php } else { ?>
                                        <span class="badge badge-dark"><?php echo h($batch['status']); ?></span>
                                    <?php } ?>
                                </td>

                                <td><?php echo number_format((int) $batch['total_rows']); ?></td>

                                <td class="text-success">
                                    <?php echo number_format((int) $batch['success_rows']); ?>
                                </td>

                                <td class="text-warning">
                                    <?php echo number_format((int) $batch['warning_rows']); ?>
                                </td>

                                <td class="text-danger">
                                    <?php echo number_format((int) $batch['error_rows']); ?>
                                </td>

                                <td><?php echo h($batch['started_at']); ?></td>

                                <td><?php echo h($batch['finished_at']); ?></td>
                                <td>

                                <div class="d-flex flex-wrap">

                                    <a href="snapshot.php?batch_id=<?php echo h($batch['id']); ?>"
                                    class="btn btn-sm btn-info mr-1 mb-1">

                                        <i class="fas fa-camera"></i> Snapshot

                                    </a>

                                    <a href="warnings.php?batch_id=<?php echo h($batch['id']); ?>"
                                    class="btn btn-sm btn-warning mr-1 mb-1">

                                        <i class="fas fa-exclamation-triangle"></i> Warnings

                                    </a>

                                    <a href="errors.php?batch_id=<?php echo h($batch['id']); ?>"
                                    class="btn btn-sm btn-danger mr-1 mb-1">

                                        <i class="fas fa-times-circle"></i> Errors

                                    </a>

                                </div>

                            </td>
                            </tr>

                        <?php } ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(document).ready(function () {
    $('#batchHistoryTable').DataTable({
        order: [[0, 'desc']],
        pageLength: 10,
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