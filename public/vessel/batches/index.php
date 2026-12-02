<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

$page_title = t('vessel', 'batch_history');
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

$flash_message = $_SESSION['message'] ?? '';
$flash_message_type = $_SESSION['message_type'] ?? 'info';

if (!in_array($flash_message_type, ['success', 'info', 'warning', 'danger'], true)) {
    $flash_message_type = 'info';
}

unset($_SESSION['message'], $_SESSION['message_type']);

$sql = "
    SELECT
        b.id,
        b.source_system,
        b.data_type,
        b.source_year,
        b.source_file_name,
        b.status,
        b.total_rows,
        b.success_rows,
        b.warning_rows,
        b.error_rows,
        b.summary_note,
        b.started_at,
        b.finished_at,
        b.imported_at,
        u.full_name AS uploaded_by_name
    FROM etl_import_batches b
    LEFT JOIN users u
        ON u.id = b.imported_by
    ORDER BY b.id DESC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$batches = $stmt->fetchAll(PDO::FETCH_ASSOC);

function vessel_batch_status_badge(string $status): string
{
    switch (strtoupper($status)) {
        case 'SUCCESS':
            return 'badge-success';

        case 'PARTIAL':
            return 'badge-warning';

        case 'FAILED':
            return 'badge-danger';

        case 'ABORTED':
            return 'badge-dark';

        case 'PENDING':
        default:
            return 'badge-secondary';
    }
}

function vessel_batch_status_label(string $status): string
{
    return t('vessel', 'status_' . strtolower($status));
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>


<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">

        <div>
            <h1 class="h3 mb-1 text-gray-800">
                <?= h(t('vessel', 'batch_history')); ?>
            </h1>

            <p class="mb-0 text-muted">
                <?= h(t('vessel', 'batch_history_description')); ?>
            </p>
        </div>

        <?php if (in_array((string) ($session->role ?? ''), ['liaison', 'neighboring'], true)) { ?>
        <a href="<?= url_for('/vessel/import.php'); ?>"
           class="btn btn-success btn-sm shadow-sm">
            <i class="fas fa-file-upload fa-sm mr-1"></i>
            <?= h(t('vessel', 'menu_import_registry')); ?>
        </a>
        <?php } ?>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?= h(t('vessel', 'import_batches')); ?>
            </h6>
        </div>

        <div class="card-body">

            <?php if (!empty($flash_message)) { ?>
                <div class="alert alert-<?= h($flash_message_type); ?>">
                    <?= h($flash_message); ?>
                </div>
            <?php } ?>

            <div class="table-responsive">

                <table class="table table-bordered table-hover"
                       id="vesselBatchTable" data-actions-column="13"
                       width="100%"
                       cellspacing="0">

                    <thead>
                        <tr>
                            <th><?= h(t('vessel', 'batch_id')); ?></th>
                            <th><?= h(t('vessel', 'source_system')); ?></th>
                            <th><?= h(t('vessel', 'data_type')); ?></th>
                            <th><?= h(t('vessel', 'source_year')); ?></th>
                            <th><?= h(t('vessel', 'source_file_name')); ?></th>
                            <th><?= h(t('vessel', 'status')); ?></th>
                            <th><?= h(t('vessel', 'total_rows')); ?></th>
                            <th><?= h(t('vessel', 'success_rows')); ?></th>
                            <th><?= h(t('vessel', 'warning_rows')); ?></th>
                            <th><?= h(t('vessel', 'error_rows')); ?></th>
                            <th><?= h(t('vessel', 'summary_note')); ?></th>
                            <th><?= h(t('vessel', 'started_at')); ?></th>
                            <th><?= h(t('vessel', 'finished_at')); ?></th>
                            <th><?= h(t('common', 'actions')); ?></th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($batches as $batch) { ?>
                            <tr>
                                <td class="text-right"><?= number_format((int) ($batch['id'] ?? 0)); ?></td>
                                <td><?= h($batch['source_system'] ?: '-'); ?></td>
                                <td><?= h($batch['data_type'] ?: '-'); ?></td>
                                <td class="text-right"><?= (int) ($batch['source_year'] ?? 0); ?></td>
                                <td><?= h($batch['source_file_name'] ?: '-'); ?></td>
                                <td>
                                    <span class="badge <?= h(vessel_batch_status_badge($batch['status'] ?? 'PENDING')); ?>">
                                        <?= h(vessel_batch_status_label($batch['status'] ?? 'PENDING')); ?>
                                    </span>
                                </td>
                                <td class="text-right"><?= number_format((int) ($batch['total_rows'] ?? 0)); ?></td>
                                <td class="text-right"><?= number_format((int) ($batch['success_rows'] ?? 0)); ?></td>
                                <td class="text-right"><?= number_format((int) ($batch['warning_rows'] ?? 0)); ?></td>
                                <td class="text-right"><?= number_format((int) ($batch['error_rows'] ?? 0)); ?></td>
                                <td><?= h($batch['summary_note'] ?: '-'); ?></td>
                                <td><?= h($batch['started_at'] ?: '-'); ?></td>
                                <td><?= h($batch['finished_at'] ?: '-'); ?></td>
                                <td class="text-nowrap text-center">
                                    <a href="<?= url_for('/vessel/batches/view.php?id=' . (int) $batch['id']); ?>"
                                       class="text-primary"
                                       style="cursor:pointer;"
                                       title="<?= h(t('common', 'view')); ?>">
                                        <i class="fas fa-eye fa-fw"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof $ !== 'undefined' && $.fn && $.fn.DataTable) {
        UransDataTables.create('#vesselBatchTable', {
            order: [[0, 'desc']],
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            columnDefs: [
                {
                    targets: -1,
                    orderable: false,
                    searchable: false
                }
            ],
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
    }
});
</script>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>