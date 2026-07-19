<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = 'Preliminary Weight';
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
        npw.id,
        npw.notification_id,
        npw.assessment_date,
        npw.cc_weight_kg,
        npw.estimated_weight_kg,
        npw.excess_weight_kg,
        npw.excess_percent,
        npw.remark,

        n.vessel_name,
        n.license_no,

        importer.full_name AS importer_name,
        assessor.full_name AS assessor_name

    FROM notification_preliminary_weight npw

    LEFT JOIN notifications n
        ON n.id = npw.notification_id

    LEFT JOIN ref_person importer
        ON importer.id = npw.importer_person_id

    LEFT JOIN ref_person assessor
        ON assessor.id = npw.assessor_person_id

    ORDER BY npw.id ASC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$weights = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Preliminary Weight</h1>

        <a href="<?php echo url_for('/inspector/preliminary_weight/add.php'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            Add New
        </a>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                รายการประเมินน้ำหนักสัตว์น้ำเบื้องต้น
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($weights)) { ?>

                <div class="alert alert-warning mb-0">
                    ยังไม่มีข้อมูลประเมินน้ำหนักสัตว์น้ำเบื้องต้น
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover"
                           id="preliminaryWeightTable"
                           width="100%"
                           cellspacing="0">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Notification</th>
                                <th>วันที่</th>
                                <th>ชื่อเรือ</th>
                                <th>ทะเบียน/License</th>
                                <th>ผู้นำเข้า</th>
                                <th>น้ำหนักใน CC</th>
                                <th>น้ำหนักประเมิน</th>
                                <th>น้ำหนักเกิน</th>
                                <th>% เกิน</th>
                                <th>ผู้ประเมิน</th>
                                <th>หมายเหตุ</th>
                                <th style="width:140px;">จัดการ</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($weights as $row) { ?>

                                <?php
                                $percent = (float)$row['excess_percent'];

                                $row_class = 'table-success';

                                if ($percent > 10) {
                                    $row_class = 'table-danger';
                                } elseif ($percent > 5) {
                                    $row_class = 'table-warning';
                                }
                                ?>
                                <tr class="<?php echo $row_class; ?>">
                                    <td><?php echo h($row['id']); ?></td>
                                    <td><?php echo h($row['notification_id']); ?></td>
                                    <td><?php echo h($row['assessment_date']); ?></td>
                                    <td><?php echo h($row['vessel_name']); ?></td>
                                    <td><?php echo h($row['license_no']); ?></td>
                                    <td><?php echo h($row['importer_name']); ?></td>
                                    <td><?php echo h($row['cc_weight_kg']); ?></td>
                                    <td><?php echo h($row['estimated_weight_kg']); ?></td>
                                    <td><?php echo h($row['excess_weight_kg']); ?></td>
                                    <td>
                                        <?php if ((float)$row['excess_percent'] > 10) { ?>
                                            <span class="badge badge-danger">
                                                <?php echo h($row['excess_percent']); ?> %
                                            </span>
                                        <?php } else { ?>
                                            <?php echo h($row['excess_percent']); ?> %
                                        <?php } ?>
                                    </td>
                                    <td><?php echo h($row['assessor_name']); ?></td>
                                    <td><?php echo h($row['remark']); ?></td>

                                        <td class="text-nowrap">

                                        <div class="d-flex flex-wrap align-items-center">

                                            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['notification_id'])); ?>"
                                            class="text-primary me-2"
                                            style="cursor:pointer;"
                                            title="Risk Assessment">
                                                <i class="fas fa-chart-line fa-fw"></i>
                                            </a>

                                            <a href="<?php echo url_for('/inspector/preliminary_weight/edit.php?id=' . urlencode($row['id'])); ?>"
                                            class="text-warning me-2"
                                            style="cursor:pointer;"
                                            title="Edit">
                                                <i class="fas fa-edit fa-fw"></i>
                                            </a>

                                            <form method="post" action="<?php echo url_for('/inspector/preliminary_weight/delete.php'); ?>" class="d-inline">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                                <a href="#"
                                                   class="delete-link text-danger"
                                                   style="cursor:pointer;"
                                                   title="Delete"
                                                   onclick="if(confirm('ยืนยันการลบข้อมูลนี้หรือไม่?')) { this.closest('form').submit(); } return false;">
                                                    <i class="fas fa-trash-alt fa-fw"></i>
                                                </a>
                                            </form>

                                        </div>

                                        </td>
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
    $('#preliminaryWeightTable').DataTable({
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