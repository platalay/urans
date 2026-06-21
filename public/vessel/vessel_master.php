<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['neighboring','admin','liaison','superuser','inspector']);

$page_title = 'Vessel Master';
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
        license_no,
        vessel_name,
        owner_name,
        vessel_type,
        flag_country,
        registry_id,
        length_m,
        width_m,
        gross_tonnage_gt,
        data_status,
        first_seen_batch_id,
        last_seen_batch_id,
        last_seen_at,
        created_at,
        updated_at
    FROM vessel_master
    ORDER BY id DESC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$vessels = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        Vessel Master
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                Vessel Master Data
            </h6>

            <a href="<?php echo url_for('/vessel/batch_history.php'); ?>" class="btn btn-sm btn-secondary">
                Batch History
            </a>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered" id="vesselMasterTable" width="100%" cellspacing="0">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>License No</th>
                            <th>Vessel Name</th>
                            <th>Owner</th>
                            <th>Type</th>
                            <th>Flag</th>
                            <th>Registry ID</th>
                            <th>Length</th>
                            <th>Width</th>
                            <th>GT</th>
                            <th>Status</th>
                            <th>First Batch</th>
                            <th>Last Batch</th>
                            <th>Last Seen</th>
                            <th>Updated</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($vessels as $vessel) { ?>
                            <tr>
                                <td><?php echo h($vessel['id']); ?></td>
                                <td><?php echo h($vessel['license_no']); ?></td>
                                <td><?php echo h($vessel['vessel_name']); ?></td>
                                <td><?php echo h($vessel['owner_name']); ?></td>
                                <td><?php echo h($vessel['vessel_type']); ?></td>
                                <td><?php echo h($vessel['flag_country']); ?></td>
                                <td><?php echo h($vessel['registry_id']); ?></td>
                                <td><?php echo h($vessel['length_m']); ?></td>
                                <td><?php echo h($vessel['width_m']); ?></td>
                                <td><?php echo h($vessel['gross_tonnage_gt']); ?></td>

                                <td>
                                    <?php if ($vessel['data_status'] === 'ACTIVE') { ?>
                                        <span class="badge badge-success">ACTIVE</span>
                                    <?php } elseif ($vessel['data_status'] === 'INACTIVE') { ?>
                                        <span class="badge badge-secondary">INACTIVE</span>
                                    <?php } else { ?>
                                        <span class="badge badge-dark"><?php echo h($vessel['data_status']); ?></span>
                                    <?php } ?>
                                </td>

                                <td><?php echo h($vessel['first_seen_batch_id']); ?></td>
                                <td><?php echo h($vessel['last_seen_batch_id']); ?></td>
                                <td><?php echo h($vessel['last_seen_at']); ?></td>
                                <td><?php echo h($vessel['updated_at']); ?></td>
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
    $('#vesselMasterTable').DataTable({
        order: [[0, 'desc']],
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