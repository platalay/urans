<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);

$page_title = t('notification_port', 'page_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/sweetalert2/sweetalert2.min.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')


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
        n.registry_no,
        n.notification_status,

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
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('notification_port', 'page_title')); ?></h1>

        <a href="<?php echo url_for('/inspector/notification_port/add.php'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            <?php echo h(t('notification_port', 'add_new')); ?>
        </a>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'table_title')); ?>
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($ports)) { ?>

                <div class="alert alert-warning mb-0">
                    <?php echo h(t('notification_port', 'empty_state')); ?>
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
                                <th><?php echo h(t('notification_port', 'order')); ?></th>
                                <th><?php echo h(t('notification_port', 'vessel_name')); ?></th>
                                <th>เลขทะเบียนเรือ</th>
                                <th><?php echo h(t('notification_port', 'port')); ?></th>
                                <th><?php echo h(t('notification_port', 'province')); ?></th>
                                <th><?php echo h(t('notification_port', 'arrival_date')); ?></th>
                                <th><?php echo h(t('notification_port', 'arrival_time')); ?></th>
                                <th><?php echo h(t('notification_port', 'unloading_date')); ?></th>
                                <th><?php echo h(t('notification_port', 'unloading_time')); ?></th>
                                <th><?php echo h(t('notification_port', 'remark')); ?></th>
                                <th style="width:150px;"><?php echo h(t('common', 'actions')); ?></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($ports as $row) { ?>
                                <tr>
                                    <td><?php echo h($row['id']); ?></td>
                                    <td><?php echo h($row['notification_id']); ?></td>
                                    <td><?php echo h($row['port_order']); ?></td>
                                    <td><?php echo h($row['vessel_name']); ?></td>
                                    <td><?php echo h($row['registry_no']); ?></td>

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

                                        <?php $is_notification_completed = strtoupper((string) ($row['notification_status'] ?? 'ACTIVE')) === 'COMPLETED'; ?>

                                        <div class="d-flex flex-wrap align-items-center">

                                            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($row['notification_id'])); ?>"
                                            class="text-primary me-2"
                                            style="cursor:pointer;"
                                            title="<?php echo h(t('notification_port', 'risk_result')); ?>">
                                                <i class="fas fa-chart-line fa-fw"></i>
                                            </a>

                                            <?php if ($is_notification_completed) { ?>
                                                <span class="text-muted small"><?php echo h(t('common', 'view')); ?></span>
                                            <?php } else { ?>
                                                <a href="<?php echo url_for('/inspector/notification_port/edit.php?id=' . urlencode($row['id'])); ?>"
                                                class="text-warning me-2"
                                                style="cursor:pointer;"
                                                title="<?php echo h(t('common', 'edit')); ?>">
                                                    <i class="fas fa-edit fa-fw"></i>
                                                </a>

                                                <form method="post" action="<?php echo url_for('/inspector/notification_port/delete.php'); ?>" class="d-inline delete-port-form">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                                    <input type="hidden" name="notification_id" value="<?php echo h($row['notification_id']); ?>">
                                                    <a href="#"
                                                       class="delete-link text-danger"
                                                       style="cursor:pointer;"
                                                       title="<?php echo h(t('common', 'delete')); ?>">
                                                        <i class="fas fa-trash-alt fa-fw"></i>
                                                    </a>
                                                </form>
                                            <?php } ?>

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
            search: "<?php echo t('datatable', 'search'); ?>",
            lengthMenu: "<?php echo t('datatable', 'length_menu'); ?>",
            info: "<?php echo t('datatable', 'info'); ?>",
            infoEmpty: "<?php echo t('datatable', 'info_empty'); ?>",
            zeroRecords: "<?php echo t('datatable', 'zero_records'); ?>",
            paginate: {
                first: "<?php echo t('datatable', 'first'); ?>",
                last: "<?php echo t('datatable', 'last'); ?>",
                next: "<?php echo t('datatable', 'next'); ?>",
                previous: "<?php echo t('datatable', 'previous'); ?>"
            }
        }
    });

    $('.delete-port-form .delete-link').on('click', function (e) {
        e.preventDefault();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?php echo h(t('notification_port', 'delete_confirm_title')); ?>",
            html: "<?php echo h(t('notification_port', 'delete_confirm')); ?>",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: "<?php echo h(t('notification_port', 'delete_confirm_button')); ?>",
            cancelButtonText: "<?php echo h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>