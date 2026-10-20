<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

function admin_model_algorithm_label(string $algorithmCode): string
{
    $normalized = strtoupper(trim($algorithmCode));

    if ($normalized === 'RANDOM_FOREST') {
        return t('admin', 'algorithm_random_forest');
    }

    if ($normalized === 'DECISION_TREE') {
        return t('admin', 'algorithm_decision_tree');
    }

    return $algorithmCode;
}

function admin_model_badge_class(string $status): string
{
    $normalized = strtoupper(trim($status));
    if ($normalized === 'READY') {
        return 'badge-success';
    }

    if ($normalized === 'READY_WITH_WARNING') {
        return 'badge-warning';
    }

    if ($normalized === 'FAILED') {
        return 'badge-danger';
    }

    if ($normalized === 'RUNNING') {
        return 'badge-info';
    }

    return 'badge-secondary';
}

function admin_model_status_text(string $status): string
{
    $normalized = strtoupper(trim($status));
    if ($normalized === 'READY') {
        return 'READY';
    }

    if ($normalized === 'READY_WITH_WARNING') {
        return 'READY_WITH_WARNING';
    }

    if ($normalized === 'FAILED') {
        return 'FAILED';
    }

    if ($normalized === 'RUNNING') {
        return 'RUNNING';
    }

    return $status;
}

function admin_model_percent($value): string
{
    if (!is_numeric($value)) {
        return '-';
    }

    return number_format(((float)$value) * 100, 2) . ' %';
}

function admin_model_datetime(?string $value): string
{
    if (!is_string($value) || trim($value) === '') {
        return '-';
    }

    $ts = strtotime($value);
    if ($ts === false) {
        return $value;
    }

    return date('Y-m-d H:i:s', $ts);
}

$database = Database::connect();
$registryService = new MLModelRegistryService($database);

$flashError = '';

if (is_post_request()) {
    if (!csrf_verify()) {
        $flashError = t('admin', 'prepare_failed');
    } elseif (!isset($session) || !$session->is_logged_in() || !in_array((string)($session->role ?? ''), ['admin', 'superuser'], true)) {
        $flashError = t('admin', 'prepare_failed');
    } else {
        $action = trim((string)($_POST['action'] ?? ''));
        if ($action === 'activate_model') {
            $modelRunId = trim((string)($_POST['model_run_id'] ?? ''));
            try {
                $result = $registryService->activateModelRun($modelRunId, (int)($session->user_id ?? 0));
                $algoText = admin_model_algorithm_label((string)($result['algorithm_code'] ?? ''));
                set_flash_message('Active model updated: ' . $algoText . ' | ' . $modelRunId);
                redirect_to(url_for('/admin/models/index.php'));
            } catch (Throwable $exception) {
                $flashError = 'Activation failed: ' . $exception->getMessage();
            }
        }
    }
}

$models = $registryService->listModelRegistryRows(300);
$activeModel = $registryService->getActiveModelSummary();

$page_title = t('admin', 'model_management');
$show_top_search = false;
$show_notifications = true;
$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css')
];
$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js')
];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('admin', 'model_management')); ?></h1>
    </div>

    <?php $flash_message = get_flash_message(); ?>
    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-success">
            <?php echo h($flash_message); ?>
        </div>
    <?php } ?>

    <?php if ($flashError !== '') { ?>
        <div class="alert alert-danger">
            <?php echo h($flashError); ?>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'current_active_model')); ?></h6>
        </div>
        <div class="card-body">
            <?php if ($activeModel !== null) { ?>
                <div class="row">
                    <div class="col-md-3 mb-2">
                        <div class="small text-muted">Model Run ID</div>
                        <div class="font-weight-bold"><?php echo h((string)($activeModel['model_run_id'] ?? '-')); ?></div>
                    </div>
                    <div class="col-md-3 mb-2">
                        <div class="small text-muted"><?php echo h(t('admin', 'algorithm')); ?></div>
                        <div>
                            <span class="badge badge-success"><?php echo h(admin_model_algorithm_label((string)($activeModel['algorithm_code'] ?? ''))); ?></span>
                        </div>
                    </div>
                    <div class="col-md-3 mb-2">
                        <div class="small text-muted"><?php echo h(t('admin', 'version')); ?></div>
                        <div><?php echo h((string)($activeModel['version'] ?? '-')); ?></div>
                    </div>
                    <div class="col-md-3 mb-2">
                        <div class="small text-muted">Activated At</div>
                        <div><?php echo h(admin_model_datetime((string)($activeModel['activated_at'] ?? ''))); ?></div>
                    </div>
                </div>
            <?php } else { ?>
                <div class="alert alert-warning mb-0"><?php echo h(t('admin', 'no_active_model_found')); ?></div>
            <?php } ?>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('admin', 'machine_learning_models')); ?>
            </h6>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="modelsTable" data-actions-column="10" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>Model Run ID</th>
                            <th><?php echo h(t('admin', 'algorithm')); ?></th>
                            <th><?php echo h(t('admin', 'version')); ?></th>
                            <th><?php echo h(t('admin', 'features')); ?></th>
                            <th><?php echo h(t('admin', 'training')); ?></th>
                            <th><?php echo h(t('admin', 'accuracy')); ?></th>
                            <th><?php echo h(t('admin', 'f1_score')); ?></th>
                            <th>Classes</th>
                            <th>Warnings</th>
                            <th><?php echo h(t('admin', 'active')); ?></th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($models as $model) { ?>
                            <?php
                            $trainedClasses = is_array($model['trained_classes'] ?? null) ? $model['trained_classes'] : [];
                            $missingClasses = is_array($model['missing_classes'] ?? null) ? $model['missing_classes'] : [];
                            $warnings = is_array($model['warnings'] ?? null) ? $model['warnings'] : [];
                            $isActive = (int)($model['is_active'] ?? 0) === 1;
                            $canActivate = (bool)($model['can_activate'] ?? false);
                            ?>
                            <tr>
                                <td>
                                    <strong><?php echo h((string)($model['model_run_id'] ?? '')); ?></strong>
                                </td>

                                <td>
                                    <span class="badge badge-secondary"><?php echo h(admin_model_algorithm_label((string)($model['algorithm_code'] ?? ''))); ?></span>
                                </td>

                                <td><?php echo h((string)($model['version'] ?? '-')); ?></td>

                                <td><?php echo h((string)($model['feature_count'] ?? 0)); ?></td>

                                <td><span class="badge <?php echo h(admin_model_badge_class((string)($model['training_status'] ?? ''))); ?>"><?php echo h(admin_model_status_text((string)($model['training_status'] ?? ''))); ?></span></td>

                                <td><?php echo h(admin_model_percent($model['accuracy'] ?? null)); ?></td>
                                <td><?php echo h(admin_model_percent($model['f1_score'] ?? null)); ?></td>

                                <td>
                                    <?php if (!empty($trainedClasses)) { ?>
                                        <div class="small text-success">trained: <?php echo h(implode(', ', $trainedClasses)); ?></div>
                                    <?php } else { ?>
                                        <div class="small text-muted">trained: -</div>
                                    <?php } ?>
                                    <?php if (!empty($missingClasses)) { ?>
                                        <div class="small text-danger">missing: <?php echo h(implode(', ', $missingClasses)); ?></div>
                                    <?php } else { ?>
                                        <div class="small text-muted">missing: -</div>
                                    <?php } ?>
                                </td>

                                <td>
                                    <?php if (!empty($warnings)) { ?>
                                        <span class="text-warning small"><?php echo h(implode(' | ', $warnings)); ?></span>
                                    <?php } else { ?>
                                        <span class="text-muted small">-</span>
                                    <?php } ?>
                                </td>

                                <td>
                                    <?php if ($isActive) { ?>
                                        <span class="badge badge-primary"><?php echo h(t('admin', 'active_label')); ?></span>
                                    <?php } else { ?>
                                        <span class="badge badge-light"><?php echo h(t('admin', 'inactive_label')); ?></span>
                                    <?php } ?>
                                </td>

                                <td>
                                    <?php if ($isActive) { ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled>Active</button>
                                    <?php } elseif ($canActivate) { ?>
                                        <form method="post" action="<?php echo url_for('/admin/models/index.php'); ?>" class="mb-0">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="action" value="activate_model">
                                            <input type="hidden" name="model_run_id" value="<?php echo h((string)($model['model_run_id'] ?? '')); ?>">
                                            <button type="submit" class="btn btn-sm btn-primary">ตั้งเป็นโมเดลใช้งาน</button>
                                        </form>
                                    <?php } else { ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled>Not Ready</button>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

            <div class="small text-muted mt-3">
                รองรับการเปิดใช้งานได้ครั้งละหนึ่งโมเดลเท่านั้น และมีการบันทึก audit log ทุกครั้งที่สลับโมเดล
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
    UransDataTables.create('#modelsTable', {
        order: [[0, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 20, 50, 100],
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