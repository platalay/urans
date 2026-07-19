<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$show_top_search = false;
$show_notifications = true;

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id <= 0) {
    $_SESSION['message'] = t('pps', 'batch_not_found');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/pps/batches/index.php'));
}

global $database;

$sql = "SELECT
            b.*,
            u.full_name AS uploaded_by_name
        FROM pps_import_batches b
        LEFT JOIN users u
            ON u.id = b.uploaded_by
        WHERE b.id = ?
        LIMIT 1";

$stmt = $database->prepare($sql);
$stmt->execute([(int) $id]);

$batch = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$batch) {
    $_SESSION['message'] = t('pps', 'batch_not_found');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/pps/batches/index.php'));
}

$page_title = t('pps', 'batch_detail');

$flash_message = $_SESSION['message'] ?? '';
$flash_message_type = $_SESSION['message_type'] ?? 'info';

if (!in_array($flash_message_type, ['success', 'info', 'warning', 'danger'], true)) {
    $flash_message_type = 'info';
}

unset($_SESSION['message'], $_SESSION['message_type']);

function pps_display_text($value): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    return h((string) $value);
}

function pps_display_datetime($value): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    $timestamp = strtotime((string) $value);

    if ($timestamp === false) {
        return h((string) $value);
    }

    return h(date('Y-m-d H:i:s', $timestamp));
}

function pps_display_batch_datetime(array $batch, array $keys): string
{
    foreach ($keys as $key) {
        if (array_key_exists($key, $batch) && !empty($batch[$key])) {
            return pps_display_datetime($batch[$key]);
        }
    }

    return '-';
}

function pps_status_badge(string $status): string
{
    $status = strtoupper($status);

    switch ($status) {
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

function pps_status_label(string $status): string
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
                <?= h(t('pps', 'batch_detail')); ?>
            </h1>

            <p class="mb-0 text-muted">
                <?= h(t('pps', 'batch_detail_description')); ?>
            </p>
        </div>

        <div class="d-flex align-items-center">

            <a
                href="<?= url_for('/pps/batches/index.php'); ?>"
                class="btn btn-secondary btn-sm shadow-sm mr-2"
            >
                <i class="fas fa-arrow-left fa-sm mr-1"></i>
                <?= h(t('common', 'back')); ?>
            </a>

            <a
                href="<?= url_for('/pps/import.php'); ?>"
                class="btn btn-success btn-sm shadow-sm"
            >
                <i class="fas fa-file-import fa-sm mr-1"></i>
                <?= h(t('pps', 'new_import')); ?>
            </a>

        </div>

    </div>

    <div class="row">

        <div class="col-xl-8 col-lg-10">

            <div class="card shadow mb-4">

                <div class="card-header py-3 d-flex justify-content-between align-items-center">

                    <h6 class="m-0 font-weight-bold text-primary">
                        <?= h(t('pps', 'import_batch_information')); ?>
                    </h6>

                    <span class="badge <?= h(pps_status_badge($batch['status'])); ?>">
                        <?= h(pps_status_label($batch['status'])); ?>
                    </span>

                </div>

                <div class="card-body">

                    <?php if (!empty($flash_message)): ?>

                        <div class="alert alert-<?php echo h($flash_message_type); ?>">
                            <?= h($flash_message); ?>
                        </div>

                    <?php endif; ?>

                    <?php if ($batch['status'] === 'PROCESSING'): ?>

                        <div class="alert alert-info">
                            <?= h(t('pps', 'processing_wait')); ?>
                        </div>

                    <?php elseif ($batch['status'] === 'COMPLETED'): ?>

                        <div class="alert alert-success">
                            <?= h(t('pps', 'processing_completed_message')); ?>
                        </div>

                    <?php endif; ?>

                    <?php if ($batch['status'] === 'FAILED' && !empty($batch['error_message'])): ?>

                        <div class="alert alert-danger">

                            <div class="font-weight-bold mb-1">
                                <?= h(t('pps', 'failure_reason')); ?>
                            </div>

                            <?= nl2br(h($batch['error_message'])); ?>

                        </div>

                    <?php endif; ?>

                    <div class="table-responsive">

                        <table class="table table-bordered mb-0">

                            <tbody>

                                <tr>
                                    <th width="35%">
                                        <?= h(t('pps', 'batch_id')); ?>
                                    </th>

                                    <td>
                                        <?= number_format((int) ($batch['id'] ?? 0)); ?>
                                    </td>
                                </tr>

                                <tr>
                                    <th>
                                        <?= h(t('pps', 'original_filename')); ?>
                                    </th>

                                    <td>
                                        <?= pps_display_text($batch['original_filename'] ?? null); ?>
                                    </td>
                                </tr>

                                <tr>
                                    <th>
                                        <?= h(t('pps', 'status')); ?>
                                    </th>

                                    <td>
                                        <span class="badge <?= h(pps_status_badge($batch['status'])); ?>">
                                            <?= h(pps_status_label($batch['status'])); ?>
                                        </span>
                                    </td>
                                </tr>

                                <tr>
                                    <th>
                                        <?= h(t('pps', 'uploaded_by')); ?>
                                    </th>

                                    <td>
                                        <?= h(
                                            $batch['uploaded_by_name']
                                            ?: t('pps', 'unknown_user')
                                        ); ?>
                                    </td>
                                </tr>

                                <tr>
                                    <th>
                                        <?= h(t('pps', 'created_at')); ?>
                                    </th>

                                    <td>
                                        <?= pps_display_datetime($batch['created_at'] ?? null); ?>
                                    </td>
                                </tr>

                                <tr>
                                    <th>
                                        <?= h(t('pps', 'processing_started_at')); ?>
                                    </th>

                                    <td>
                                        <?= pps_display_batch_datetime($batch, ['processing_started_at', 'started_at']); ?>
                                    </td>
                                </tr>

                                <tr>
                                    <th>
                                        <?= h(t('pps', 'processed_at')); ?>
                                    </th>

                                    <td>
                                        <?= pps_display_datetime($batch['completed_at'] ?? null); ?>
                                    </td>
                                </tr>

                                <tr>
                                    <th>
                                        <?= h(t('pps', 'file_hash')); ?>
                                    </th>

                                    <td>
                                        <code class="small mb-0 d-inline-block">
                                            <?= pps_display_text($batch['file_hash'] ?? null); ?>
                                        </code>
                                    </td>
                                </tr>

                                <?php if (!empty($batch['error_message'])): ?>

                                <tr>
                                    <th>
                                        <?= h(t('pps', 'error_message')); ?>
                                    </th>

                                    <td>
                                        <?= nl2br(h($batch['error_message'])); ?>
                                    </td>
                                </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-xl-4 col-lg-6">

            <div class="card shadow mb-4">

                <div class="card-header py-3">

                    <h6 class="m-0 font-weight-bold text-primary">
                        <?= h(t('pps', 'import_summary')); ?>
                    </h6>

                </div>

                <div class="card-body">

                    <div class="row text-center">

                        <div class="col-6 mb-4">

                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                <?= h(t('pps', 'total_rows')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= number_format((int) ($batch['total_rows'] ?? 0)); ?>
                            </div>

                        </div>

                        <div class="col-6 mb-4">

                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                <?= h(t('pps', 'port_call_count')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= number_format((int) ($batch['port_call_count'] ?? 0)); ?>
                            </div>

                        </div>

                        <div class="col-6 mb-4">

                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                <?= h(t('pps', 'item_count')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= number_format((int) ($batch['item_count'] ?? 0)); ?>
                            </div>

                        </div>

                        <div class="col-6 mb-4">

                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                <?= h(t('pps', 'error_count')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= number_format((int) ($batch['error_count'] ?? 0)); ?>
                            </div>

                        </div>

                    </div>

                    <hr>

                    <div class="row">

                        <div class="col-6">
                            <strong><?= h(t('pps', 'inserted_count')); ?></strong>
                        </div>

                        <div class="col-6 text-right">
                            <?= number_format((int) ($batch['inserted_count'] ?? 0)); ?>
                        </div>

                    </div>

                    <div class="row mt-2">

                        <div class="col-6">
                            <strong><?= h(t('pps', 'updated_count')); ?></strong>
                        </div>

                        <div class="col-6 text-right">
                            <?= number_format((int) ($batch['updated_count'] ?? 0)); ?>
                        </div>

                    </div>

                    <div class="row mt-2">

                        <div class="col-6">
                            <strong><?= h(t('pps', 'skipped_count')); ?></strong>
                        </div>

                        <div class="col-6 text-right">
                            <?= number_format((int) ($batch['skipped_count'] ?? 0)); ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <div class="d-flex justify-content-end mb-4">

        <?php if ($batch['status'] === 'PENDING'): ?>

            <form
                action="<?= url_for('/pps/batches/process.php'); ?>"
                method="post"
                class="pps-process-form"
            >

                <?= csrf_field(); ?>

                <input
                    type="hidden"
                    name="batch_id"
                    value="<?= h($batch['id']); ?>"
                >

                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    <i class="fas fa-cogs mr-1"></i>
                    <?= h(t('pps', 'process_file')); ?>
                </button>

            </form>

        <?php elseif ($batch['status'] === 'FAILED'): ?>

            <form
                action="<?= url_for('/pps/batches/process.php'); ?>"
                method="post"
                class="pps-process-form"
            >

                <?= csrf_field(); ?>

                <input
                    type="hidden"
                    name="batch_id"
                    value="<?= h($batch['id']); ?>"
                >

                <button
                    type="submit"
                    class="btn btn-warning"
                >
                    <i class="fas fa-redo mr-1"></i>
                    <?= h(t('pps', 'retry_process')); ?>
                </button>

            </form>

        <?php endif; ?>

    </div>

</div>

<input type="hidden" id="pps-msg-processing" value="<?php echo h(t('pps', 'processing_file')); ?>">

<script>
document.addEventListener('DOMContentLoaded', function () {

    const processingText = document.getElementById('pps-msg-processing').value;

    document.querySelectorAll('.pps-process-form').forEach(function (form) {
        form.addEventListener('submit', function () {
            const button = form.querySelector('button[type="submit"]');

            if (!button || button.disabled) {
                return;
            }

            button.disabled = true;
            button.innerHTML =
                '<i class="fas fa-spinner fa-spin mr-1"></i>' +
                processingText;
        });
    });

});
</script>

<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>