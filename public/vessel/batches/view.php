<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

$page_title = t('vessel', 'batch_detail');
$show_top_search = false;
$show_notifications = true;

$batch_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$batch_id) {
    $_SESSION['message'] = t('vessel', 'batch_not_found');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/vessel/batches/index.php'));
}

$database = Database::connect();

$flash_message = $_SESSION['message'] ?? '';
$flash_message_type = $_SESSION['message_type'] ?? 'info';

if (!in_array($flash_message_type, ['success', 'info', 'warning', 'danger'], true)) {
    $flash_message_type = 'info';
}

unset($_SESSION['message'], $_SESSION['message_type']);

$sql_batch = "
    SELECT
        b.*,
        u.full_name AS uploaded_by_name
    FROM etl_import_batches b
    LEFT JOIN users u
        ON u.id = b.imported_by
    WHERE b.id = ?
    LIMIT 1
";

$stmt_batch = $database->prepare($sql_batch);
$stmt_batch->execute([$batch_id]);
$batch = $stmt_batch->fetch(PDO::FETCH_ASSOC);

if (!$batch) {
    $_SESSION['message'] = t('vessel', 'batch_not_found');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/vessel/batches/index.php'));
}

$sql_snapshot = "
    SELECT
        id,
        row_no,
        vessel_id,
        vessel_action,
        license_action,
        conflict_type,
        license_no,
        license_expiry_date,
        vessel_name,
        owner_name,
        vessel_type,
        flag_country,
        registry_id,
        length_m,
        width_m,
        gross_tonnage_gt,
        row_status,
        error_message,
        created_at
    FROM vessel_snapshot
    WHERE batch_id = ?
    ORDER BY row_no ASC
";

$stmt_snapshot = $database->prepare($sql_snapshot);
$stmt_snapshot->execute([$batch_id]);
$snapshots = $stmt_snapshot->fetchAll(PDO::FETCH_ASSOC);

$warning_rows = [];
$error_rows = [];

foreach ($snapshots as $row) {
    if (($row['row_status'] ?? '') === 'WARNING') {
        $warning_rows[] = $row;
    }

    if (($row['row_status'] ?? '') === 'ERROR') {
        $error_rows[] = $row;
    }
}

function vessel_detail_status_badge(string $status): string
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

function vessel_detail_status_label(string $status): string
{
    return t('vessel', 'status_' . strtolower($status));
}

function vessel_row_status_badge(string $status): string
{
    switch (strtoupper($status)) {
        case 'ERROR':
            return 'badge-danger';

        case 'WARNING':
            return 'badge-warning';

        case 'OK':
        default:
            return 'badge-success';
    }
}

function vessel_row_status_label(string $status): string
{
    return t('vessel', 'row_status_' . strtolower($status));
}

function vessel_display_error_message(?string $message): string
{
    if ($message === null || $message === '') {
        return '-';
    }

    $known_messages = [
        'license_no หรือ vessel_name ว่าง' => t('vessel', 'error_missing_license_or_vessel_name'),
        'DQF-001: license_no ว่าง' => t('vessel', 'dqf_001_message'),
        'DQF-002: vessel_name ว่าง' => t('vessel', 'dqf_002_message'),
        'DQF-003: length_m ไม่ถูกต้อง' => t('vessel', 'dqf_003_message'),
        'DQF-004: width_m ไม่ถูกต้อง' => t('vessel', 'dqf_004_message'),
        'DQF-006: length_m น้อยกว่า width_m' => t('vessel', 'dqf_006_message'),
        'DQF-W001: gross_tonnage_gt ไม่มีข้อมูล' => t('vessel', 'dqf_w001_message'),
    ];

    return h($known_messages[$message] ?? $message);
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?= h(t('vessel', 'batch_detail')); ?></h1>
            <p class="mb-0 text-muted"><?= h(t('vessel', 'batch_detail_description')); ?></p>
        </div>

        <div class="d-flex align-items-center">
            <a href="<?= url_for('/vessel/batches/index.php'); ?>" class="btn btn-secondary btn-sm shadow-sm mr-2">
                <i class="fas fa-arrow-left fa-sm mr-1"></i>
                <?= h(t('common', 'back')); ?>
            </a>

            <?php if (in_array((string) ($session->role ?? ''), ['liaison', 'neighboring'], true)) { ?>
            <a href="<?= url_for('/vessel/import.php'); ?>" class="btn btn-success btn-sm shadow-sm">
                <i class="fas fa-file-upload fa-sm mr-1"></i>
                <?= h(t('vessel', 'menu_import_registry')); ?>
            </a>
            <?php } ?>
        </div>
    </div>

    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-<?= h($flash_message_type); ?>">
            <?= h($flash_message); ?>
        </div>
    <?php } ?>

    <div class="row">

        <div class="col-xl-8 col-lg-7">
            <div class="card shadow mb-4">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary"><?= h(t('vessel', 'batch_metadata')); ?></h6>

                    <span class="badge <?= h(vessel_detail_status_badge($batch['status'] ?? 'PENDING')); ?>">
                        <?= h(vessel_detail_status_label($batch['status'] ?? 'PENDING')); ?>
                    </span>
                </div>

                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0">
                            <tbody>
                                <tr>
                                    <th width="35%"><?= h(t('vessel', 'batch_id')); ?></th>
                                    <td><?= number_format((int) ($batch['id'] ?? 0)); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'source_system')); ?></th>
                                    <td><?= h($batch['source_system'] ?: '-'); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'data_type')); ?></th>
                                    <td><?= h($batch['data_type'] ?: '-'); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'source_year')); ?></th>
                                    <td><?= number_format((int) ($batch['source_year'] ?? 0)); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'source_file_name')); ?></th>
                                    <td><?= h($batch['source_file_name'] ?: '-'); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'source_file_hash')); ?></th>
                                    <td><code><?= h($batch['source_file_hash'] ?: '-'); ?></code></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'status')); ?></th>
                                    <td>
                                        <span class="badge <?= h(vessel_detail_status_badge($batch['status'] ?? 'PENDING')); ?>">
                                            <?= h(vessel_detail_status_label($batch['status'] ?? 'PENDING')); ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'imported_by')); ?></th>
                                    <td><?= h($batch['uploaded_by_name'] ?: t('vessel', 'unknown_user')); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'imported_at')); ?></th>
                                    <td><?= h($batch['imported_at'] ?: '-'); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'started_at')); ?></th>
                                    <td><?= h($batch['started_at'] ?: '-'); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'finished_at')); ?></th>
                                    <td><?= h($batch['finished_at'] ?: '-'); ?></td>
                                </tr>
                                <tr>
                                    <th><?= h(t('vessel', 'summary_note')); ?></th>
                                    <td><?= h($batch['summary_note'] ?: '-'); ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-lg-5">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary"><?= h(t('vessel', 'batch_summary')); ?></h6>
                </div>

                <div class="card-body">
                    <div class="row text-center">
                        <div class="col-6 mb-4">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1"><?= h(t('vessel', 'total_rows')); ?></div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($batch['total_rows'] ?? 0)); ?></div>
                        </div>

                        <div class="col-6 mb-4">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1"><?= h(t('vessel', 'success_rows')); ?></div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($batch['success_rows'] ?? 0)); ?></div>
                        </div>

                        <div class="col-6 mb-4">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1"><?= h(t('vessel', 'warning_rows')); ?></div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($batch['warning_rows'] ?? 0)); ?></div>
                        </div>

                        <div class="col-6 mb-4">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1"><?= h(t('vessel', 'error_rows')); ?></div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) ($batch['error_rows'] ?? 0)); ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <div class="card shadow mb-4" id="warnings">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-warning"><?= h(t('vessel', 'warning_records')); ?></h6>
        </div>
        <div class="card-body">
            <?php if (empty($warning_rows)) { ?>
                <div class="alert alert-success mb-0"><?= h(t('vessel', 'no_data')); ?></div>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                        <thead>
                            <tr>
                                <th><?= h(t('vessel', 'row_no')); ?></th>
                                <th><?= h(t('vessel', 'resolved_vessel_id')); ?></th>
                                <th><?= h(t('vessel', 'vessel_action')); ?></th>
                                <th><?= h(t('vessel', 'license_action')); ?></th>
                                <th><?= h(t('vessel', 'conflict_type')); ?></th>
                                <th><?= h(t('vessel', 'license_no')); ?></th>
                                <th><?= h(t('vessel', 'license_expiry_date')); ?></th>
                                <th><?= h(t('vessel', 'vessel_name')); ?></th>
                                <th><?= h(t('vessel', 'error_message')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($warning_rows as $row) { ?>
                                <tr>
                                    <td><?= h($row['row_no']); ?></td>
                                    <td><?= h($row['vessel_id'] ?? '-'); ?></td>
                                    <td><?= h($row['vessel_action'] ?? '-'); ?></td>
                                    <td><?= h($row['license_action'] ?? '-'); ?></td>
                                    <td><?= h($row['conflict_type'] ?? '-'); ?></td>
                                    <td><?= h($row['license_no']); ?></td>
                                    <td><?= h($row['license_expiry_date'] ?? "\u{2014}"); ?></td>
                                    <td><?= h($row['vessel_name']); ?></td>
                                    <td class="text-warning"><?= vessel_display_error_message($row['error_message'] ?? null); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </div>

    <div class="card shadow mb-4" id="errors">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-danger"><?= h(t('vessel', 'error_records')); ?></h6>
        </div>
        <div class="card-body">
            <?php if (empty($error_rows)) { ?>
                <div class="alert alert-success mb-0"><?= h(t('vessel', 'no_data')); ?></div>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                        <thead>
                            <tr>
                                <th><?= h(t('vessel', 'row_no')); ?></th>
                                <th><?= h(t('vessel', 'resolved_vessel_id')); ?></th>
                                <th><?= h(t('vessel', 'vessel_action')); ?></th>
                                <th><?= h(t('vessel', 'license_action')); ?></th>
                                <th><?= h(t('vessel', 'conflict_type')); ?></th>
                                <th><?= h(t('vessel', 'license_no')); ?></th>
                                <th><?= h(t('vessel', 'license_expiry_date')); ?></th>
                                <th><?= h(t('vessel', 'vessel_name')); ?></th>
                                <th><?= h(t('vessel', 'error_message')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($error_rows as $row) { ?>
                                <tr>
                                    <td><?= h($row['row_no']); ?></td>
                                    <td><?= h($row['vessel_id'] ?? '-'); ?></td>
                                    <td><?= h($row['vessel_action'] ?? '-'); ?></td>
                                    <td><?= h($row['license_action'] ?? '-'); ?></td>
                                    <td><?= h($row['conflict_type'] ?? '-'); ?></td>
                                    <td><?= h($row['license_no']); ?></td>
                                    <td><?= h($row['license_expiry_date'] ?? "\u{2014}"); ?></td>
                                    <td><?= h($row['vessel_name']); ?></td>
                                    <td class="text-danger"><?= vessel_display_error_message($row['error_message'] ?? null); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </div>

    <div class="card shadow mb-4" id="snapshot">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('vessel', 'raw_snapshot_records')); ?></h6>
        </div>
        <div class="card-body">
            <?php if (empty($snapshots)) { ?>
                <div class="alert alert-warning mb-0"><?= h(t('vessel', 'no_data')); ?></div>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                        <thead>
                            <tr>
                                <th><?= h(t('vessel', 'row_no')); ?></th>
                                <th><?= h(t('vessel', 'row_status')); ?></th>
                                <th><?= h(t('vessel', 'resolved_vessel_id')); ?></th>
                                <th><?= h(t('vessel', 'vessel_action')); ?></th>
                                <th><?= h(t('vessel', 'license_action')); ?></th>
                                <th><?= h(t('vessel', 'conflict_type')); ?></th>
                                <th><?= h(t('vessel', 'license_no')); ?></th>
                                <th><?= h(t('vessel', 'license_expiry_date')); ?></th>
                                <th><?= h(t('vessel', 'vessel_name')); ?></th>
                                <th><?= h(t('vessel', 'owner_name')); ?></th>
                                <th><?= h(t('vessel', 'vessel_type')); ?></th>
                                <th><?= h(t('vessel', 'flag_country')); ?></th>
                                <th><?= h(t('vessel', 'registry_id')); ?></th>
                                <th><?= h(t('vessel', 'length_m')); ?></th>
                                <th><?= h(t('vessel', 'width_m')); ?></th>
                                <th><?= h(t('vessel', 'gross_tonnage_gt')); ?></th>
                                <th><?= h(t('vessel', 'error_message')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($snapshots as $row) { ?>
                                <tr>
                                    <td><?= h($row['row_no']); ?></td>
                                    <td>
                                        <span class="badge <?= h(vessel_row_status_badge($row['row_status'] ?? 'OK')); ?>">
                                            <?= h(vessel_row_status_label($row['row_status'] ?? 'OK')); ?>
                                        </span>
                                    </td>
                                    <td><?= h($row['vessel_id'] ?? '-'); ?></td>
                                    <td><?= h($row['vessel_action'] ?? '-'); ?></td>
                                    <td><?= h($row['license_action'] ?? '-'); ?></td>
                                    <td><?= h($row['conflict_type'] ?? '-'); ?></td>
                                    <td><?= h($row['license_no']); ?></td>
                                    <td><?= h($row['license_expiry_date'] ?? "\u{2014}"); ?></td>
                                    <td><?= h($row['vessel_name']); ?></td>
                                    <td><?= h($row['owner_name']); ?></td>
                                    <td><?= h($row['vessel_type']); ?></td>
                                    <td><?= h($row['flag_country']); ?></td>
                                    <td><?= h($row['registry_id']); ?></td>
                                    <td><?= h($row['length_m']); ?></td>
                                    <td><?= h($row['width_m']); ?></td>
                                    <td><?= h($row['gross_tonnage_gt']); ?></td>
                                    <td><?= vessel_display_error_message($row['error_message'] ?? null); ?></td>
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