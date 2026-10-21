<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

$current_role = (string) ($session->role ?? '');
$can_manage = $current_role === 'liaison';
$can_edit = in_array($current_role, ['superuser', 'liaison'], true);
$can_add = $current_role === 'superuser';

$page_title = t('vessel', 'menu_vessel_master');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/css/vessel-master.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$database = Database::connect();
VesselLicenseStatusService::syncAll($database, 'vessel_master_list');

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
        is_active,
        manual_deactivated,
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

$stmt_licenses = $database->query(
    "SELECT vl.vessel_id, vl.license_no, vl.is_active
     FROM vessel_licenses vl
     INNER JOIN vessel_master vm ON vm.id = vl.vessel_id
     WHERE vm.deleted_at IS NULL
     ORDER BY vl.id ASC"
);
$licenses_by_vessel = [];
foreach ($stmt_licenses->fetchAll(PDO::FETCH_ASSOC) as $license) {
    $license_vessel_id = (int) $license['vessel_id'];
    $licenses_by_vessel[$license_vessel_id] ??= [];
    if ((int) $license['is_active'] === 1) {
        $licenses_by_vessel[$license_vessel_id][] = $license['license_no'];
    }
}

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

        <?php if ($can_add) { ?>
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

            <div class="d-flex">
                <a href="<?php echo url_for('/vessel/batches/index.php'); ?>" class="btn btn-sm btn-secondary">
                    <?= h(t('vessel', 'menu_batch_history')); ?>
                </a>
                <a href="<?= url_for('/vessel/download_excel.php'); ?>" class="btn btn-sm btn-success ml-2">
                    <?= h(t('vessel', 'download_excel')); ?>
                </a>
            </div>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered" id="vesselMasterTable" data-actions-column="11" width="100%" cellspacing="0">

                    <thead>
                        <tr>
                            <th><?= h(t('vessel', 'license_no')); ?></th>
                            <th><?= h(t('vessel', 'vessel_name')); ?></th>
                            <th><?= h(t('vessel', 'owner_name')); ?></th>
                            <th><?= h(t('vessel', 'vessel_type')); ?></th>
                            <th><?= h(t('vessel', 'registry_id')); ?></th>
                            <th><?= h(t('vessel', 'length_m')); ?></th>
                            <th><?= h(t('vessel', 'width_m')); ?></th>
                            <th><?= h(t('vessel', 'gross_tonnage_gt')); ?></th>
                            <th><?= h(t('vessel', 'status')); ?></th>
                            <th><?= h(t('vessel', 'last_seen_at')); ?></th>
                            <th><?= h(t('vessel', 'updated_at')); ?></th>
                            <th class="vessel-master-actions-cell">
                                <?= h(t('common', 'actions')); ?>
                                <?php if ($can_manage) { ?>
                                    <div class="vessel-master-actions vessel-master-actions-heading">
                                        <?php foreach (['deactivate', 'reactivate'] as $action) { ?>
                                            <form method="post" action="<?= url_for('/vessel/manual_status.php'); ?>">
                                                <?= csrf_field(); ?>
                                                <input type="hidden" name="action" value="<?= h($action); ?>">
                                                <input type="hidden" name="scope" value="all">
                                                <input type="hidden" name="confirmed" value="0">
                                                <button type="button" class="vessel-master-action vessel-master-action-<?= h($action); ?> btn-vessel-status"
                                                        data-confirm="<?= h(t('vessel', $action . '_all_confirm')); ?>"
                                                        aria-label="<?= h(t('vessel', $action . '_all')); ?>"
                                                        title="<?= h(t('vessel', $action . '_all')); ?>">
                                                    <?php if ($action === 'deactivate') { ?>
                                                        <i class="fas fa-ban" aria-hidden="true"></i>
                                                    <?php } else { ?>
                                                        <svg class="rotate-ccw" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <path d="M3 10a9 9 0 1 1 1 7M3 4v6h6"/>
                                                        </svg>
                                                    <?php } ?>
                                                </button>
                                            </form>
                                        <?php } ?>
                                    </div>
                                <?php } ?>
                            </th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($vessels as $vessel) { ?>
                            <tr>
                                <td class="text-break">
                                    <?php foreach (($licenses_by_vessel[(int) $vessel['id']] ?? [$vessel['license_no']]) ?: ["\u{2014}"] as $license_no) { ?>
                                        <span class="d-block"><?= h((string) $license_no); ?></span>
                                    <?php } ?>
                                </td>
                                <td><?php echo h($vessel['vessel_name']); ?></td>
                                <td><?php echo h($vessel['owner_name']); ?></td>
                                <td><?php echo h($vessel['vessel_type']); ?></td>
                                <td><?php echo h($vessel['registry_id']); ?></td>
                                <td><?php echo h($vessel['length_m']); ?></td>
                                <td><?php echo h($vessel['width_m']); ?></td>
                                <td><?php echo h($vessel['gross_tonnage_gt']); ?></td>

                                <td>
                                    <?php $display_status = (int) ($vessel['is_active'] ?? 0) === 0 ? 'INACTIVE' : (string) ($vessel['data_status'] ?? 'NOT_IN_LATEST_FILE'); ?>
                                    <span class="badge <?= h(vessel_master_status_badge($display_status)); ?>">
                                        <?= h(vessel_master_status_label($display_status)); ?>
                                    </span>
                                    <?php if ((int) $vessel['manual_deactivated'] === 1) { ?>
                                        <span class="d-block small text-muted"><?= h(t('vessel', 'manually_deactivated')); ?></span>
                                    <?php } ?>
                                </td>

                                <td><?php echo h($vessel['last_seen_at']); ?></td>
                                <td><?php echo h($vessel['updated_at']); ?></td>
                                <td class="vessel-master-actions-cell">
                                    <div class="vessel-master-actions" role="group" aria-label="<?= h(t('common', 'actions')); ?>">
                                        <a href="<?= url_for('/vessel/view.php?id=' . urlencode((string) $vessel['id'])); ?>"
                                           class="vessel-master-action vessel-master-action-view"
                                           aria-label="<?= h(t('common', 'view')); ?>"
                                           title="<?= h(t('common', 'view')); ?>">
                                            <i class="fas fa-eye" aria-hidden="true"></i>
                                        </a>

                                        <?php if ($can_edit) { ?>
                                            <a href="<?= url_for('/vessel/edit.php?id=' . urlencode((string) $vessel['id'])); ?>"
                                               class="vessel-master-action vessel-master-action-edit"
                                               aria-label="<?= h(t('common', 'edit')); ?>"
                                               title="<?= h(t('common', 'edit')); ?>">
                                                <i class="fas fa-edit" aria-hidden="true"></i>
                                            </a>
                                        <?php } ?>

                                        <?php if ($can_manage) { ?>
                                            <?php $action = (int) $vessel['is_active'] === 1 ? 'deactivate' : 'reactivate'; ?>
                                            <form method="post" action="<?= url_for('/vessel/manual_status.php'); ?>">
                                                <?= csrf_field(); ?>
                                                <input type="hidden" name="id" value="<?= h((string) $vessel['id']); ?>">
                                                <input type="hidden" name="action" value="<?= h($action); ?>">
                                                <input type="hidden" name="scope" value="single">
                                                <input type="hidden" name="confirmed" value="0">
                                                <button type="button" class="vessel-master-action vessel-master-action-<?= h($action); ?> btn-vessel-status"
                                                        data-confirm="<?= h(t('vessel', $action . '_confirm')); ?>"
                                                        aria-label="<?= h(t('vessel', $action)); ?>"
                                                        title="<?= h(t('vessel', $action)); ?>">
                                                    <?php if ($action === 'deactivate') { ?>
                                                        <i class="fas fa-ban" aria-hidden="true"></i>
                                                    <?php } else { ?>
                                                        <svg class="rotate-ccw" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <path d="M3 10a9 9 0 1 1 1 7M3 4v6h6"/>
                                                        </svg>
                                                    <?php } ?>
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
    UransDataTables.create('#vesselMasterTable', {
        order: [],
        columnDefs: [{ targets: -1, orderable: false, searchable: false }],
        pageLength: 10,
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

    $('#vesselMasterTable').on('click', '.btn-vessel-status', function (e) {
        e.preventDefault();
        e.stopPropagation();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?= h(t('vessel', 'manual_status_confirm_title')); ?>",
            text: this.dataset.confirm,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: "<?= h(t('vessel', 'manual_status_confirm_button')); ?>",
            cancelButtonText: "<?= h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.find('input[name="confirmed"]').val('1');
                form[0].submit();
            }
        });
    });
});
</script>