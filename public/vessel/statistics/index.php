<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

$page_title = t('vessel', 'statistics_title');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();
VesselLicenseStatusService::syncAll($database, 'vessel_statistics');

$load_error = false;

$overview = [
    'total_vessel_master' => 0,
    'total_snapshots' => 0,
    'total_batches' => 0,
    'latest_batch_id' => 0,
    'latest_batch_file' => '-',
    'latest_batch_status' => '-',
];

$quality = [
    'total_vessel_licenses' => 0,
    'registry_conflict' => 0,
    'name_ambiguous' => 0,
    'missing_or_invalid_gt' => 0,
    'active_dqf_flags' => 0,
];

$dqf_summary = [
    'INFO' => 0,
    'WARN' => 0,
    'HIGH' => 0,
];

function vessel_statistics_status_label(string $status): string
{
    $normalized_status = strtolower($status);
    $allowed = ['pending', 'success', 'partial', 'failed', 'aborted'];

    if (!in_array($normalized_status, $allowed, true)) {
        return $status === '' ? '-' : strtoupper($status);
    }

    return t('vessel', 'status_' . $normalized_status);
}

try {
    $stmt = $database->query("SELECT COUNT(*) FROM vessel_master");
    $overview['total_vessel_master'] = (int) $stmt->fetchColumn();

    $stmt = $database->query("SELECT COUNT(*) FROM vessel_snapshot");
    $overview['total_snapshots'] = (int) $stmt->fetchColumn();

    $stmt = $database->query("SELECT COUNT(*) FROM vessel_licenses WHERE is_active = 1");
    $quality['total_vessel_licenses'] = (int) $stmt->fetchColumn();

    $stmt = $database->query("SELECT COUNT(*) FROM etl_import_batches");
    $overview['total_batches'] = (int) $stmt->fetchColumn();

    $stmt = $database->query(
        "SELECT id, source_file_name, status
         FROM etl_import_batches
         ORDER BY id DESC
         LIMIT 1"
    );
    $latest_batch = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $overview['latest_batch_id'] = (int) ($latest_batch['id'] ?? 0);
    $overview['latest_batch_file'] = $latest_batch['source_file_name'] ?? '-';
    $overview['latest_batch_status'] = $latest_batch['status'] ?? '-';

    $stmt = $database->query(
        "SELECT COUNT(*)
         FROM vessel_snapshot
         WHERE conflict_type = 'REGISTRY_CONFLICT'"
    );
    $quality['registry_conflict'] = (int) $stmt->fetchColumn();

    $stmt = $database->query(
        "SELECT COUNT(*)
         FROM vessel_snapshot
         WHERE conflict_type = 'NAME_AMBIGUOUS'"
    );
    $quality['name_ambiguous'] = (int) $stmt->fetchColumn();

    $stmt = $database->query(
        "SELECT COUNT(*)
         FROM vessel_snapshot
         WHERE gross_tonnage_gt IS NULL OR gross_tonnage_gt <= 0"
    );
    $quality['missing_or_invalid_gt'] = (int) $stmt->fetchColumn();

    $stmt = $database->query(
        "SELECT COUNT(*)
         FROM vessel_dqf_flag
         WHERE is_active = 1"
    );
    $quality['active_dqf_flags'] = (int) $stmt->fetchColumn();

    $stmt = $database->query(
        "SELECT severity, COUNT(*) AS total
         FROM vessel_dqf_flag
         WHERE is_active = 1
         GROUP BY severity"
    );

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $severity = strtoupper((string) ($row['severity'] ?? ''));

        if (isset($dqf_summary[$severity])) {
            $dqf_summary[$severity] = (int) $row['total'];
        }
    }

} catch (Throwable $e) {
    $load_error = true;
    error_log($e->getMessage());
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?= h(t('vessel', 'statistics_title')); ?></h1>
            <p class="mb-0 text-muted"><?= h(t('vessel', 'statistics_description')); ?></p>
        </div>

        <?php if (in_array((string) ($session->role ?? ''), ['liaison', 'neighboring'], true)) { ?>
        <a href="<?= url_for('/vessel/import.php'); ?>" class="btn btn-success btn-sm shadow-sm">
            <i class="fas fa-file-upload fa-sm mr-1"></i>
            <?= h(t('vessel', 'menu_import_registry')); ?>
        </a>
        <?php } ?>
    </div>

    <?php if ($load_error) { ?>
        <div class="alert alert-danger">
            <?= h(t('vessel', 'statistics_load_failed')); ?>
        </div>
    <?php } ?>

    <div class="row">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-primary text-uppercase mb-1"><?= h(t('vessel', 'total_vessel_master')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) $overview['total_vessel_master']); ?></div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1"><?= h(t('vessel', 'total_snapshots')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) $overview['total_snapshots']); ?></div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1"><?= h(t('vessel', 'total_batches')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) $overview['total_batches']); ?></div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1"><?= h(t('vessel', 'latest_batch')); ?></div>
                    <div class="h5 mb-0 font-weight-bold text-gray-800"><?= number_format((int) $overview['latest_batch_id']); ?></div>
                    <div class="small text-muted mt-2"><?= h($overview['latest_batch_file']); ?> (<?= h(vessel_statistics_status_label((string) $overview['latest_batch_status'])); ?>)</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-8 mb-4">
            <div class="card shadow h-100">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary"><?= h(t('vessel', 'data_quality')); ?></h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered mb-0">
                            <thead>
                                <tr>
                                    <th><?= h(t('vessel', 'metric')); ?></th>
                                    <th class="text-right"><?= h(t('vessel', 'count')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><?= h(t('vessel', 'total_vessel_licenses')); ?></td>
                                    <td class="text-right"><?= number_format((int) $quality['total_vessel_licenses']); ?></td>
                                </tr>
                                <tr>
                                    <td><?= h(t('vessel', 'registry_conflict')); ?></td>
                                    <td class="text-right"><?= number_format((int) $quality['registry_conflict']); ?></td>
                                </tr>
                                <tr>
                                    <td><?= h(t('vessel', 'name_ambiguous')); ?></td>
                                    <td class="text-right"><?= number_format((int) $quality['name_ambiguous']); ?></td>
                                </tr>
                                <tr>
                                    <td><?= h(t('vessel', 'missing_or_invalid_gt')); ?></td>
                                    <td class="text-right"><?= number_format((int) $quality['missing_or_invalid_gt']); ?></td>
                                </tr>
                                <tr>
                                    <td><?= h(t('vessel', 'active_dqf_flags')); ?></td>
                                    <td class="text-right"><?= number_format((int) $quality['active_dqf_flags']); ?></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4 mb-4">
            <div class="card shadow h-100">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary"><?= h(t('vessel', 'dqf_summary')); ?></h6>
                </div>
                <div class="card-body">
                    <div class="row mb-3">
                        <div class="col-8"><?= h(t('vessel', 'dqf_info')); ?></div>
                        <div class="col-4 text-right"><?= number_format((int) $dqf_summary['INFO']); ?></div>
                    </div>
                    <div class="row mb-3">
                        <div class="col-8"><?= h(t('vessel', 'dqf_warn')); ?></div>
                        <div class="col-4 text-right"><?= number_format((int) $dqf_summary['WARN']); ?></div>
                    </div>
                    <div class="row">
                        <div class="col-8"><?= h(t('vessel', 'dqf_high')); ?></div>
                        <div class="col-4 text-right"><?= number_format((int) $dqf_summary['HIGH']); ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>