<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','liaison','superuser','admin']);

$current_role = (string) ($session->role ?? '');
$can_manage = in_array($current_role, ['superuser', 'admin'], true);

$page_title = t('port', 'list_title');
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
        <?php echo h(t('port', 'list_title')); ?>
    </h1>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('port', 'reference_title')); ?>
            </h6>

            <?php if ($can_manage) { ?>
                <div>
                    <a href="<?php echo url_for('/port/add.php'); ?>"
                       class="btn btn-sm btn-primary shadow-sm">
                        <i class="fas fa-plus fa-sm text-white-50"></i>
                        <?php echo h(t('port', 'add_new')); ?>
                    </a>
                </div>
            <?php } ?>
        </div>

        <div class="card-body">

            <?php if (empty($port_list)) { ?>

                <div class="alert alert-warning mb-0">
                    <?php echo h(t('port', 'empty_state')); ?>
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-hover"
                           id="portTable" data-internal-id-column="0" data-actions-column="8"
                           width="100%"
                           cellspacing="0">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th><?php echo h(t('port', 'port_name')); ?></th>
                                <th><?php echo h(t('port', 'license_no')); ?></th>
                                <th><?php echo h(t('port', 'pipo_center')); ?></th>
                                <th><?php echo h(t('port', 'operator_name')); ?></th>
                                <th><?php echo h(t('port', 'province')); ?></th>
                                <th><?php echo h(t('port', 'port_activity_type')); ?></th>
                                <th><?php echo h(t('port', 'status')); ?></th>
                                <th style="width:150px;"><?php echo h(t('common', 'actions')); ?></th>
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
                                            <span class="badge badge-success"><?php echo h(t('port', 'active')); ?></span>
                                        <?php } else { ?>
                                            <span class="badge badge-secondary"><?php echo h(t('port', 'inactive')); ?></span>
                                        <?php } ?>
                                    </td>

                                    <td>
                                        <div class="btn-group btn-group-sm" role="group" aria-label="<?php echo h(t('common', 'actions')); ?>">
                                            <a href="<?php echo url_for('/port/view.php?id=' . urlencode((string) $port['id'])); ?>"
                                               class="btn btn-outline-info"
                                               title="<?php echo h(t('common', 'view')); ?>">
                                                <i class="fas fa-eye"></i>
                                            </a>

                                            <?php if ($can_manage) { ?>
                                                <a href="<?php echo url_for('/port/edit.php?id=' . urlencode((string) $port['id'])); ?>"
                                                   class="btn btn-outline-warning"
                                                   title="<?php echo h(t('common', 'edit')); ?>">
                                                    <i class="fas fa-edit"></i>
                                                </a>

                                                <form method="post" action="<?php echo url_for('/port/delete.php'); ?>" class="d-inline">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="id" value="<?php echo h($port['id']); ?>">
                                                    <button type="button" class="btn btn-outline-danger btn-delete-port" title="<?php echo h(t('common', 'delete')); ?>">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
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

<?php if (!empty($_SESSION['success_message'])) { ?>
<script>
Swal.fire({
    icon: 'success',
    title: '<?php echo h(t('port', 'success_title')); ?>',
    html: '<?php echo h($_SESSION['success_message']); ?>',
    confirmButtonText: '<?php echo h(t('port', 'success_confirm')); ?>'
});
</script>
<?php unset($_SESSION['success_message']); ?>
<?php } ?>




<script>
$(document).ready(function () {
    UransDataTables.create('#portTable', {
        order: [[0, 'asc']],
        pageLength: 10,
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
});

$('.btn-delete-port').on('click', function (e) {

    e.preventDefault();

    const form = $(this).closest('form');

    Swal.fire({

        title: '<?php echo h(t('port', 'delete_confirm_title')); ?>',
        html: '<?php echo h(t('port', 'delete_confirm_text')); ?>',
        icon: 'warning',

        showCancelButton: true,

        confirmButtonColor: '#d33',
        cancelButtonColor: '#6c757d',

        confirmButtonText: '<?php echo h(t('port', 'delete_confirm_button')); ?>',
        cancelButtonText: '<?php echo h(t('common', 'cancel')); ?>'

    }).then((result) => {

        if (result.isConfirmed) {

            form.submit();

        }

    });

});


</script>