<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

$current_role = (string) ($session->role ?? '');
$can_manage = in_array($current_role, ['superuser', 'admin'], true);

$page_title = t('vessel', 'menu_vessel_master');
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
    WHERE deleted_at IS NULL
    ORDER BY id DESC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$vessels = $stmt->fetchAll();

function vessel_master_status_badge(string $status): string
{
    switch (strtoupper($status)) {
        case 'ACTIVE':
            return 'badge-success';

        case 'INACTIVE':
            return 'badge-secondary';

        case 'RETIRED':
            return 'badge-dark';

        case 'NOT_IN_LATEST_FILE':
        default:
            return 'badge-warning';
    }
}

function vessel_master_status_label(string $status): string
{
    return t('vessel', 'data_status_' . strtolower($status));
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800">
                <?= h(t('vessel', 'menu_vessel_master')); ?>
            </h1>

            <p class="mb-0 text-muted">
                <?= h(t('vessel', 'vessel_master_description')); ?>
            </p>
        </div>

        <?php if ($can_manage) { ?>
            <a href="<?= url_for('/vessel/add.php'); ?>" class="btn btn-sm btn-primary shadow-sm">
                <i class="fas fa-plus fa-sm text-white-50"></i>
                <?= h(t('port', 'add_new')); ?>
            </a>
        <?php } ?>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                <?= h(t('vessel', 'vessel_master_data')); ?>
            </h6>

            <a href="<?php echo url_for('/vessel/batches/index.php'); ?>" class="btn btn-sm btn-secondary">
                <?= h(t('vessel', 'menu_batch_history')); ?>
            </a>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered" id="vesselMasterTable" width="100%" cellspacing="0">

                    <thead>
                        <tr>
                            <th><?= h(t('vessel', 'id')); ?></th>
                            <th><?= h(t('vessel', 'license_no')); ?></th>
                            <th><?= h(t('vessel', 'vessel_name')); ?></th>
                            <th><?= h(t('vessel', 'owner_name')); ?></th>
                            <th><?= h(t('vessel', 'vessel_type')); ?></th>
                            <th><?= h(t('vessel', 'flag_country')); ?></th>
                            <th><?= h(t('vessel', 'registry_id')); ?></th>
                            <th><?= h(t('vessel', 'length_m')); ?></th>
                            <th><?= h(t('vessel', 'width_m')); ?></th>
                            <th><?= h(t('vessel', 'gross_tonnage_gt')); ?></th>
                            <th><?= h(t('vessel', 'status')); ?></th>
                            <th><?= h(t('vessel', 'first_seen_batch')); ?></th>
                            <th><?= h(t('vessel', 'last_seen_batch')); ?></th>
                            <th><?= h(t('vessel', 'last_seen_at')); ?></th>
                            <th><?= h(t('vessel', 'updated_at')); ?></th>
                            <th><?= h(t('common', 'actions')); ?></th>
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
                                    <span class="badge <?= h(vessel_master_status_badge($vessel['data_status'] ?? 'NOT_IN_LATEST_FILE')); ?>">
                                        <?= h(vessel_master_status_label($vessel['data_status'] ?? 'NOT_IN_LATEST_FILE')); ?>
                                    </span>
                                </td>

                                <td><?php echo h($vessel['first_seen_batch_id']); ?></td>
                                <td><?php echo h($vessel['last_seen_batch_id']); ?></td>
                                <td><?php echo h($vessel['last_seen_at']); ?></td>
                                <td><?php echo h($vessel['updated_at']); ?></td>
                                <td>
                                    <div class="btn-group btn-group-sm" role="group" aria-label="<?= h(t('common', 'actions')); ?>">
                                        <a href="<?= url_for('/vessel/view.php?id=' . urlencode((string) $vessel['id'])); ?>"
                                           class="btn btn-outline-info"
                                           title="<?= h(t('common', 'view')); ?>">
                                            <i class="fas fa-eye"></i>
                                        </a>

                                        <?php if ($can_manage) { ?>
                                            <a href="<?= url_for('/vessel/edit.php?id=' . urlencode((string) $vessel['id'])); ?>"
                                               class="btn btn-outline-warning"
                                               title="<?= h(t('common', 'edit')); ?>">
                                                <i class="fas fa-edit"></i>
                                            </a>

                                            <form method="post" action="<?= url_for('/vessel/delete.php'); ?>" class="d-inline">
                                                <?= csrf_field(); ?>
                                                <input type="hidden" name="id" value="<?= h((string) $vessel['id']); ?>">
                                                <button type="button" class="btn btn-outline-danger btn-delete-vessel" title="<?= h(t('common', 'delete')); ?>">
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
    title: '<?= h(t('port', 'success_title')); ?>',
    html: '<?= h($_SESSION['success_message']); ?>',
    confirmButtonText: '<?= h(t('port', 'success_confirm')); ?>'
});
</script>
<?php unset($_SESSION['success_message']); ?>
<?php } ?>

<script>
$(document).ready(function () {
    $('#vesselMasterTable').DataTable({
        order: [[0, 'desc']],
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
        language: {
            search: "<?= t('datatable', 'search'); ?>",
            lengthMenu: "<?= t('datatable', 'length_menu'); ?>",
            info: "<?= t('datatable', 'info'); ?>",
            infoEmpty: "<?= t('datatable', 'info_empty'); ?>",
            zeroRecords: "<?= t('datatable', 'zero_records'); ?>",
            paginate: {
                first: "<?= t('datatable', 'first'); ?>",
                last: "<?= t('datatable', 'last'); ?>",
                next: "<?= t('datatable', 'next'); ?>",
                previous: "<?= t('datatable', 'previous'); ?>"
            }
        }
    });

    $('.btn-delete-vessel').on('click', function (e) {
        e.preventDefault();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?= h(t('vessel', 'delete_confirm_title')); ?>",
            html: "<?= h(t('vessel', 'delete_confirm_text')); ?>",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: "<?= h(t('vessel', 'delete_confirm_button')); ?>",
            cancelButtonText: "<?= h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>