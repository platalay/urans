<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);

$page_title = 'Port List';
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$database = Database::connect();

$sql = "
    SELECT
        id,
        port_name_th,
        port_name_en,
        license_no,
        pipo_center,
        operator_name,
        province,
        port_activity_type,
        is_active,
        created_at,
        updated_at
    FROM ref_port
    ORDER BY id ASC
";

$stmt = $database->prepare($sql);
$stmt->execute();

$port_list = $stmt->fetchAll();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        รายการท่าเทียบเรือ
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                Port Reference
            </h6>

            <div>
                <a href="<?php echo url_for('/port/add.php'); ?>"
                   class="btn btn-sm btn-primary">
                    Add New
                </a>
            </div>
        </div>

        <div class="card-body">

            <?php if (empty($port_list)) { ?>

                <div class="alert alert-warning mb-0">
                    ยังไม่มีข้อมูลท่าเทียบเรือ
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover"
                           id="portTable"
                           width="100%"
                           cellspacing="0">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>ชื่อท่าเทียบเรือ</th>
                                <th>License</th>
                                <th>PIPO</th>
                                <th>ผู้ประกอบการ</th>
                                <th>จังหวัด</th>
                                <th>ประเภทกิจกรรม</th>
                                <th>สถานะ</th>
                                <th style="width:150px;">จัดการ</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($port_list as $port) { ?>
                                <tr>
                                    <td><?php echo h($port['id']); ?></td>

                                    <td>
                                        <?php echo h($port['port_name_th']); ?>

                                        <?php if (!empty($port['port_name_en'])) { ?>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo h($port['port_name_en']); ?>
                                            </small>
                                        <?php } ?>
                                    </td>

                                    <td><?php echo h($port['license_no']); ?></td>

                                    <td><?php echo h($port['pipo_center']); ?></td>

                                    <td><?php echo h($port['operator_name']); ?></td>

                                    <td><?php echo h($port['province']); ?></td>

                                    <td><?php echo h($port['port_activity_type']); ?></td>

                                    <td>
                                        <?php if ((int)$port['is_active'] === 1) { ?>
                                            <span class="badge badge-success">Active</span>
                                        <?php } else { ?>
                                            <span class="badge badge-secondary">Inactive</span>
                                        <?php } ?>
                                    </td>

                                    <td>

                                    <div class="d-flex flex-wrap">

                                        <a href="<?php echo url_for('/port/edit.php?id=' . urlencode($port['id'])); ?>"
                                        class="btn btn-sm btn-warning mr-1 mb-1">
                                            <i class="fas fa-edit"></i> Update
                                        </a>

                                        <form method="post" action="<?php echo url_for('/port/delete.php'); ?>" class="mr-1 mb-1 d-inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo h($port['id']); ?>">
                                            <button type="button" class="btn btn-sm btn-danger btn-delete-port">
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

<?php if (!empty($_SESSION['success_message'])) { ?>
<script>
Swal.fire({
    icon: 'success',
    title: 'สำเร็จ',
    text: '<?php echo h($_SESSION['success_message']); ?>',
    confirmButtonText: 'OK'
});
</script>
<?php unset($_SESSION['success_message']); ?>
<?php } ?>




<script>
$(document).ready(function () {
    $('#portTable').DataTable({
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

$('.btn-delete-port').on('click', function (e) {

    e.preventDefault();

    const form = $(this).closest('form');

    Swal.fire({

        title: 'ยืนยันการลบ?',
        text: "ข้อมูลจะถูกลบถาวร",
        icon: 'warning',

        showCancelButton: true,

        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',

        confirmButtonText: 'Delete',
        cancelButtonText: 'Cancel'

    }).then((result) => {

        if (result.isConfirmed) {

            form.submit();

        }

    });

});


</script>