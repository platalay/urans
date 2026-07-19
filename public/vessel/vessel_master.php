<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

$page_title = t('vessel', 'menu_vessel_master');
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
});
</script>