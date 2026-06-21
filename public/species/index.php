<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);

$page_title = 'Species List';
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
        th_name,
        en_name,
        is_active,
        remark,
        created_at,
        updated_at
    FROM ref_species
    ORDER BY id ASC
";

$stmt = $database->prepare($sql);
$stmt->execute();

$species_list = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        รายการชนิดสัตว์น้ำ
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                Species Reference
            </h6>

            <div>
                <a href="<?php echo url_for('/inspector/notifications/index.php'); ?>"
                   class="btn btn-sm btn-secondary">
                    Back
                </a>
            </div>
        </div>

        <div class="card-body">

            <?php if (empty($species_list)) { ?>

                <div class="alert alert-warning mb-0">
                    ยังไม่มีข้อมูลชนิดสัตว์น้ำ
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover"
                           id="speciesTable"
                           width="100%"
                           cellspacing="0">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>ชื่อภาษาไทย</th>
                                <th>ชื่อภาษาอังกฤษ</th>
                                <th>สถานะ</th>
                                <th>หมายเหตุ</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($species_list as $species) { ?>
                                <tr>
                                    <td><?php echo h($species['id']); ?></td>

                                    <td><?php echo h($species['th_name']); ?></td>

                                    <td><?php echo h($species['en_name']); ?></td>

                                    <td>
                                        <?php if ((int)$species['is_active'] === 1) { ?>
                                            <span class="badge badge-success">Active</span>
                                        <?php } else { ?>
                                            <span class="badge badge-secondary">Inactive</span>
                                        <?php } ?>
                                    </td>

                                    <td><?php echo h($species['remark']); ?></td>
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
    $('#speciesTable').DataTable({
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