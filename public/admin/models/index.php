<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

function admin_model_algorithm_label(string $algorithm): string
{
    $normalized = strtolower(trim($algorithm));

    if ($normalized === 'random forest') {
        return t('admin', 'algorithm_random_forest');
    }

    if ($normalized === 'artificial neural network') {
        return t('admin', 'algorithm_artificial_neural_network');
    }

    return $algorithm;
}

function admin_model_status_label(string $status): string
{
    $key = 'model_status_' . strtolower(trim($status));

    return t('admin', $key);
}

$database = Database::connect();

$sql = "
    SELECT *
    FROM ml_models
    ORDER BY is_active DESC, id ASC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$models = $stmt->fetchAll(PDO::FETCH_ASSOC);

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

    <div class="alert alert-info">
        <?php echo h(t('admin', 'models_page_intro')); ?>
        <?php echo h(t('admin', 'models_page_intro_detail')); ?>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('admin', 'machine_learning_models')); ?>
            </h6>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="modelsTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th><?php echo h(t('admin', 'id')); ?></th>
                            <th><?php echo h(t('admin', 'model_code')); ?></th>
                            <th><?php echo h(t('admin', 'model_name')); ?></th>
                            <th><?php echo h(t('admin', 'algorithm')); ?></th>
                            <th><?php echo h(t('admin', 'version')); ?></th>
                            <th><?php echo h(t('admin', 'features')); ?></th>
                            <th><?php echo h(t('admin', 'status')); ?></th>
                            <th><?php echo h(t('admin', 'training')); ?></th>
                            <th><?php echo h(t('admin', 'accuracy')); ?></th>
                            <th><?php echo h(t('admin', 'f1_score')); ?></th>
                            <th><?php echo h(t('admin', 'active')); ?></th>
                            <th><?php echo h(t('admin', 'model_file')); ?></th>
                            <th><?php echo h(t('admin', 'trained_at')); ?></th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php foreach ($models as $model) { ?>
                            <tr>
                                <td><?php echo h($model['id']); ?></td>

                                <td>
                                    <strong><?php echo h($model['model_code']); ?></strong>
                                </td>

                                <td><?php echo h($model['model_name']); ?></td>

                                <td>
                                    <?php if ($model['algorithm'] === 'Random Forest') { ?>
                                        <span class="badge badge-success">
                                            <?php echo h(admin_model_algorithm_label((string) $model['algorithm'])); ?>
                                        </span>
                                    <?php } elseif ($model['algorithm'] === 'Artificial Neural Network') { ?>
                                        <span class="badge badge-info">
                                            <?php echo h(admin_model_algorithm_label((string) $model['algorithm'])); ?>
                                        </span>
                                    <?php } else { ?>
                                        <span class="badge badge-secondary">
                                            <?php echo h(admin_model_algorithm_label((string) $model['algorithm'])); ?>
                                        </span>
                                    <?php } ?>
                                </td>

                                <td><?php echo h($model['version']); ?></td>

                                <td><?php echo h($model['feature_count']); ?></td>

                                <td>
                                    <?php if ($model['model_status'] === 'PROTOTYPE') { ?>
                                        <span class="badge badge-warning"><?php echo h(admin_model_status_label((string) $model['model_status'])); ?></span>
                                    <?php } elseif ($model['model_status'] === 'PRODUCTION') { ?>
                                        <span class="badge badge-success"><?php echo h(admin_model_status_label((string) $model['model_status'])); ?></span>
                                    <?php } elseif ($model['model_status'] === 'PLANNED') { ?>
                                        <span class="badge badge-secondary"><?php echo h(admin_model_status_label((string) $model['model_status'])); ?></span>
                                    <?php } else { ?>
                                        <span class="badge badge-light">
                                            <?php echo h(admin_model_status_label((string) $model['model_status'])); ?>
                                        </span>
                                    <?php } ?>
                                </td>

                                <td><?php echo h($model['training_status']); ?></td>

                                <td>
                                    <?php
                                    echo is_null($model['accuracy'])
                                        ? '<span class="text-muted">' . h(t('admin', 'pending')) . '</span>'
                                        : h(number_format((float)$model['accuracy'], 2)) . ' %';
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo is_null($model['f1_score'])
                                        ? '<span class="text-muted">' . h(t('admin', 'pending')) . '</span>'
                                        : h(number_format((float)$model['f1_score'], 2)) . ' %';
                                    ?>
                                </td>

                                <td>
                                    <?php if ((int)$model['is_active'] === 1) { ?>
                                        <span class="badge badge-primary"><?php echo h(t('admin', 'active_label')); ?></span>
                                    <?php } else { ?>
                                        <span class="badge badge-light"><?php echo h(t('admin', 'inactive_label')); ?></span>
                                    <?php } ?>
                                </td>

                                <td>
                                    <code><?php echo h($model['model_file']); ?></code>
                                </td>

                                <td>
                                    <?php echo empty($model['trained_at'])
                                        ? '<span class="text-muted">' . h(t('admin', 'not_trained')) . '</span>'
                                        : h($model['trained_at']);
                                    ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

            <div class="small text-muted mt-3">
                <?php echo h(t('admin', 'model_management_note')); ?>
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
    $('#modelsTable').DataTable({
        order: [[0, 'asc']],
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