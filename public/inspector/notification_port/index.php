<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);

$page_title = 'Notification Ports';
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
        np.id,
        np.notification_id,
        np.port_order,
        np.arrival_date,
        np.arrival_time,
        np.unloading_date,
        np.unloading_time,
        np.remark,

        n.vessel_name,
        n.license_no,

        rp.port_name_th,
        rp.port_name_en,
        rp.license_no AS port_license_no,
        rp.province

    FROM notification_port np

    LEFT JOIN notifications n
        ON n.id = np.notification_id

    LEFT JOIN ref_port rp
        ON rp.id = np.port_id

    ORDER BY np.notification_id ASC, np.port_order ASC, np.id ASC
";

$stmt = $database->prepare($sql);
$stmt->execute();

$ports = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Notification Ports</h1>

        <a href="<?php echo url_for('/inspector/notification_port/add.php'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            Add New
        </a>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                รายการท่าเทียบเรือหลังตรวจ
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($ports)) { ?>

                <div class="alert alert-warning mb-0">
                    ยังไม่มีข้อมูลท่าเทียบเรือหลังตรวจ
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover"
                           id="notificationPortTable"
                           width="100%"
                           cellspacing="0">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Notification</th>
                                <th>ลำดับ</th>
                                <th>ชื่อเรือ</th>
                                <th>License</th>
                                <th>ท่าเทียบเรือ</th>
                                <th>จังหวัด</th>
                                <th>วันที่เข้าท่า</th>
                                <th>เวลาเข้าท่า</th>
                                <th>วันที่ขึ้นสัตว์น้ำ</th>
                                <th>เวลาขึ้นสัตว์น้ำ</th>
                                <th>หมายเหตุ</th>
                                <th style="width:150px;">จัดการ</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($ports as $row) { ?>
                                <tr>
                                    <td><?php echo h($row['id']); ?></td>
                                    <td><?php echo h($row['notification_id']); ?></td>
                                    <td><?php echo h($row['port_order']); ?></td>
                                    <td><?php echo h($row['vessel_name']); ?></td>
                                    <td><?php echo h($row['license_no']); ?></td>

                                    <td>
                                        <?php echo h($row['port_name_th']); ?>

                                        <?php if (!empty($row['port_name_en'])) { ?>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo h($row['port_name_en']); ?>
                                            </small>
                                        <?php } ?>

                                        <?php if (!empty($row['port_license_no'])) { ?>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo h($row['port_license_no']); ?>
                                            </small>
                                        <?php } ?>
                                    </td>

                                    <td><?php echo h($row['province']); ?></td>
                                    <td><?php echo h($row['arrival_date']); ?></td>
                                    <td><?php echo h($row['arrival_time']); ?></td>
                                    <td><?php echo h($row['unloading_date']); ?></td>
                                    <td><?php echo h($row['unloading_time']); ?></td>
                                    <td><?php echo h($row['remark']); ?></td>

                                     <td class="text-nowrap">

                                        <div class="d-flex flex-wrap align-items-center">

                                            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['notification_id'])); ?>"
                                            class="text-primary me-2"
                                            style="cursor:pointer;"
                                            title="Risk Assessment">
                                                <i class="fas fa-chart-line fa-fw"></i>
                                            </a>

                                            <a href="<?php echo url_for('/inspector/notification_port/edit.php?id=' . urlencode($row['id'])); ?>"
                                            class="text-warning me-2"
                                            style="cursor:pointer;"
                                            title="Edit">
                                                <i class="fas fa-edit fa-fw"></i>
                                            </a>

                                            <form method="post" action="<?php echo url_for('/inspector/notification_port/delete.php'); ?>" class="d-inline">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                                <input type="hidden" name="notification_id" value="<?php echo h($row['notification_id']); ?>">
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
    $('#notificationPortTable').DataTable({
        order: [[1, 'asc'], [2, 'asc']],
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