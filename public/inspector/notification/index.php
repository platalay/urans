<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = 'Notifications';
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/css/custom.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js')
];

$database = Database::connect();

$sql = "
    SELECT
        n.id,
        n.vessel_master_id,
        n.vessel_name,
        n.license_no,
        n.activity_type,
        n.notification_date,
        n.notification_time,
        n.remark,

        GROUP_CONCAT(DISTINCT nc.cc_no ORDER BY nc.id SEPARATOR ' / ') AS cc_list,
        GROUP_CONCAT(DISTINCT rs.th_name ORDER BY rs.th_name SEPARATOR ' / ') AS species_list

    FROM notifications n

    LEFT JOIN notification_cc nc
        ON nc.notification_id = n.id

    LEFT JOIN notification_species ns
        ON ns.notification_id = n.id

    LEFT JOIN ref_species rs
        ON rs.id = ns.species_id

    GROUP BY
        n.id,
        n.vessel_master_id,
        n.vessel_name,
        n.license_no,
        n.activity_type,
        n.notification_date,
        n.notification_time,
        n.remark

    ORDER BY n.id ASC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$notifications = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Notifications</h1>

        <a href="<?php echo url_for('/inspector/notification/add.php'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            เพิ่ม Notification
        </a>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                รายการ Notification
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($notifications)) { ?>

                <div class="alert alert-warning mb-0">
                    ยังไม่มีข้อมูล Notification
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover"
                           id="notificationsTable"
                           width="100%"
                           cellspacing="0">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>วันที่</th>
                                <th>เวลา</th>
                                <th>ชื่อเรือ</th>
                                <th>License</th>
                                <th>Activity</th>
                                <th>CC</th>
                                <th>ชนิดสัตว์น้ำ</th>
                                <th>หมายเหตุ</th>
                                <th style="width:140px;">จัดการ</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($notifications as $row) { ?>
                                <tr>
                                    <td><?php echo h($row['id']); ?></td>
                                    <td><?php echo h($row['notification_date']); ?></td>
                                    <td><?php echo h($row['notification_time']); ?></td>
                                    <td><?php echo h($row['vessel_name']); ?></td>
                                    <td><?php echo h($row['license_no']); ?></td>

                                    <td>
                                        <?php if ($row['activity_type'] === 'TRANSSHIPMENT') { ?>
                                            <span class="badge badge-primary">Transshipment</span>
                                        <?php } elseif ($row['activity_type'] === 'ICE_SUPPLY') { ?>
                                            <span class="badge badge-info">Ice Supply</span>
                                        <?php } else { ?>
                                            <span class="badge badge-secondary">Other</span>
                                        <?php } ?>
                                    </td>

                                    <td><?php echo h($row['cc_list']); ?></td>
                                    <td><?php echo h($row['species_list']); ?></td>
                                    <td><?php echo h($row['remark']); ?></td>

                                    <td style="min-width:220px;">

                                    <div class="d-flex flex-wrap">

                                    <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['id'])); ?>"
                                    class="btn btn-sm btn-info mr-1 mb-1">
                                        <i class="fas fa-chart-line"></i> Risk
                                    </a>

                                    <a href="<?php echo url_for('/inspector/preliminary_weight/add.php?notification_id=' . urlencode($row['id'])); ?>"
                                    class="btn btn-sm btn-success mr-1 mb-1">
                                        <i class="fas fa-weight"></i> Weight
                                    </a>

                                    <a href="<?php echo url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($row['id'])); ?>"
                                    class="btn btn-sm btn-primary mr-1 mb-1">
                                        <i class="fas fa-anchor"></i> Ports
                                    </a>

                                    <a href="<?php echo url_for('/inspector/notification/edit.php?id=' . urlencode($row['id'])); ?>"
                                    class="btn btn-sm btn-warning mr-1 mb-1">
                                        <i class="fas fa-edit"></i> Update
                                    </a>

                                    <form method="post" action="<?php echo url_for('/inspector/notification/delete.php'); ?>" class="mr-1 mb-1 d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('ยืนยันการลบข้อมูลนี้หรือไม่?');">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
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
    $('#notificationsTable').DataTable({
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