<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$page_title = t('pps', 'batch_history');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js')
];

global $database;

$sql = "SELECT
            b.*,
            u.full_name AS uploaded_by_name
        FROM pps_import_batches b
        LEFT JOIN users u
            ON u.id = b.uploaded_by
        ORDER BY b.id DESC";

$stmt = $database->prepare($sql);
$stmt->execute();

$batches = $stmt->fetchAll(PDO::FETCH_ASSOC);

$flash_message = $_SESSION['message'] ?? '';
$flash_message_type = $_SESSION['message_type'] ?? 'info';

if (!in_array($flash_message_type, ['success', 'info', 'warning', 'danger'], true)) {
    $flash_message_type = 'info';
}

unset($_SESSION['message'], $_SESSION['message_type']);

$table_language = [
    'lengthMenu' => t('datatable', 'length_menu'),
    'zeroRecords' => t('datatable', 'zero_records'),
    'info' => t('datatable', 'info'),
    'infoEmpty' => t('datatable', 'info_empty'),
    'infoFiltered' => t('datatable', 'info_filtered'),
    'search' => t('datatable', 'search'),
    'paginate' => [
        'first' => t('datatable', 'first'),
        'last' => t('datatable', 'last'),
        'next' => t('datatable', 'next'),
        'previous' => t('datatable', 'previous')
    ]
];

$table_language_json = json_encode($table_language, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

function pps_batch_status_badge(string $status): string
{
    switch (strtoupper($status)) {
        case 'COMPLETED':
            return 'badge-success';

        case 'PROCESSING':
            return 'badge-info';

        case 'FAILED':
            return 'badge-danger';

        case 'PENDING':
        default:
            return 'badge-secondary';
    }
}

function pps_batch_status_label(string $status): string
{
    $key = 'status_' . strtolower($status);

    return t('pps', $key);
}

?>

<?php include(SHARED_PATH . '/header.php'); ?>
<?php include(SHARED_PATH . '/sidebar.php'); ?>
<?php include(SHARED_PATH . '/topbar.php'); ?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">

        <div>
            <h1 class="h3 mb-1 text-gray-800">
                <?= h(t('pps', 'batch_history')); ?>
            </h1>

            <p class="mb-0 text-muted">
                <?= h(t('pps', 'batch_history_description')); ?>
            </p>
        </div>

        <a
            href="<?= url_for('/pps/import.php'); ?>"
            class="btn btn-success btn-sm shadow-sm"
        >
            <i class="fas fa-file-import fa-sm mr-1"></i>
            <?= h(t('pps', 'new_import')); ?>
        </a>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold text-primary">
                <?= h(t('pps', 'import_batches')); ?>
            </h6>

        </div>

        <div class="card-body">

            <?php if (!empty($flash_message)): ?>

                <div class="alert alert-<?php echo h($flash_message_type); ?>">
                    <?= h($flash_message); ?>
                </div>

            <?php endif; ?>

            <div class="table-responsive">

                <table
                    class="table table-bordered table-hover"
                    id="pps-batch-table" data-actions-column="13"
                    width="100%"
                    cellspacing="0"
                >

                    <thead>

                        <tr>
                            <th><?= h(t('pps', 'batch_id')); ?></th>
                            <th><?= h(t('pps', 'original_filename')); ?></th>
                            <th><?= h(t('pps', 'status')); ?></th>
                            <th><?= h(t('pps', 'total_rows')); ?></th>
                            <th><?= h(t('pps', 'port_call_count')); ?></th>
                            <th><?= h(t('pps', 'item_count')); ?></th>
                            <th><?= h(t('pps', 'inserted_count')); ?></th>
                            <th><?= h(t('pps', 'updated_count')); ?></th>
                            <th><?= h(t('pps', 'skipped_count')); ?></th>
                            <th><?= h(t('pps', 'error_count')); ?></th>
                            <th><?= h(t('pps', 'uploaded_by')); ?></th>
                            <th><?= h(t('pps', 'created_at')); ?></th>
                            <th><?= h(t('pps', 'processed_at')); ?></th>
                            <th><?= h(t('common', 'actions')); ?></th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($batches as $batch): ?>

                            <tr>

                                <td class="text-right">
                                    <?= number_format((int) ($batch['id'] ?? 0)); ?>
                                </td>

                                <td>
                                    <?= h($batch['original_filename'] ?: '-'); ?>
                                </td>

                                <td class="text-nowrap">
                                    <span class="badge <?= h(pps_batch_status_badge($batch['status'])); ?>">
                                        <?= h(pps_batch_status_label($batch['status'])); ?>
                                    </span>
                                </td>

                                <td class="text-right">
                                    <?= number_format((int) $batch['total_rows']); ?>
                                </td>

                                <td class="text-right">
                                    <?= number_format((int) $batch['port_call_count']); ?>
                                </td>

                                <td class="text-right">
                                    <?= number_format((int) $batch['item_count']); ?>
                                </td>

                                <td class="text-right">
                                    <?= number_format((int) $batch['inserted_count']); ?>
                                </td>

                                <td class="text-right">
                                    <?= number_format((int) $batch['updated_count']); ?>
                                </td>

                                <td class="text-right">
                                    <?= number_format((int) $batch['skipped_count']); ?>
                                </td>

                                <td class="text-right">
                                    <?= number_format((int) $batch['error_count']); ?>
                                </td>

                                <td>
                                    <?= h(
                                        $batch['uploaded_by_name']
                                        ?: t('pps', 'unknown_user')
                                    ); ?>
                                </td>

                                <td>
                                    <?= h($batch['created_at'] ?: '-'); ?>
                                </td>

                                <td>
                                    <?= h($batch['completed_at'] ?: '-'); ?>
                                </td>

                                <td class="text-nowrap text-center">

                                    <a
                                        href="<?= url_for(
                                            '/pps/batches/view.php?id='
                                            . $batch['id']
                                        ); ?>"
                                        class="text-primary mr-2"
                                        style="cursor:pointer;"
                                        title="<?= h(t('common', 'view')); ?>"
                                    >
                                        <i class="fas fa-eye fa-fw"></i>
                                    </a>

                                    <?php if (
                                        $batch['status'] === 'PENDING'
                                        || $batch['status'] === 'FAILED'
                                    ): ?>

                                        <form
                                            action="<?= url_for('/pps/batches/process.php'); ?>"
                                            method="post"
                                            class="d-inline"
                                        >

                                            <?= csrf_field(); ?>

                                            <input
                                                type="hidden"
                                                name="batch_id"
                                                value="<?= h($batch['id']); ?>"
                                            >

                                            <button
                                                type="submit"
                                                class="btn btn-link text-warning p-0 border-0"
                                                style="cursor:pointer;"
                                                title="<?= h(
                                                    $batch['status'] === 'FAILED'
                                                        ? t('pps', 'retry_process')
                                                        : t('pps', 'process_file')
                                                ); ?>"
                                            >
                                                <i class="fas fa-sync-alt fa-fw"></i>
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

</div>

<script type="application/json" id="pps-batch-table-language"><?php echo $table_language_json; ?></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const tableLanguage = JSON.parse(
        document.getElementById('pps-batch-table-language').textContent
    );

    if (
        typeof $ !== 'undefined' &&
        $.fn &&
        $.fn.DataTable
    ) {
        UransDataTables.create('#pps-batch-table', {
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
            language: tableLanguage
        });
    }

});
</script>

<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>