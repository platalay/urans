<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

$database = Database::connect();

$sql = "
    SELECT *
    FROM ml_models
    ORDER BY is_active DESC, id ASC
";

$stmt = $database->prepare($sql);
$stmt->execute();
$models = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'ML Model Management';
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
        <h1 class="h3 mb-0 text-gray-800">ML Model Management</h1>
    </div>

    <?php $flash_message = get_flash_message(); ?>
    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-success">
            <?php echo h($flash_message); ?>
        </div>
    <?php } ?>

    <div class="alert alert-info">
        This page shows prototype Machine Learning models prepared for URANS risk assessment.
        The active model is used as the current ML prediction reference.
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                Machine Learning Models
            </h6>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="modelsTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Model Code</th>
                            <th>Model Name</th>
                            <th>Algorithm</th>
                            <th>Version</th>
                            <th>Features</th>
                            <th>Status</th>
                            <th>Training</th>
                            <th>Accuracy</th>
                            <th>F1</th>
                            <th>Active</th>
                            <th>Model File</th>
                            <th>Trained At</th>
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
                                            <?php echo h($model['algorithm']); ?>
                                        </span>
                                    <?php } elseif ($model['algorithm'] === 'Artificial Neural Network') { ?>
                                        <span class="badge badge-info">
                                            <?php echo h($model['algorithm']); ?>
                                        </span>
                                    <?php } else { ?>
                                        <span class="badge badge-secondary">
                                            <?php echo h($model['algorithm']); ?>
                                        </span>
                                    <?php } ?>
                                </td>

                                <td><?php echo h($model['version']); ?></td>

                                <td><?php echo h($model['feature_count']); ?></td>

                                <td>
                                    <?php if ($model['model_status'] === 'PROTOTYPE') { ?>
                                        <span class="badge badge-warning">PROTOTYPE</span>
                                    <?php } elseif ($model['model_status'] === 'PRODUCTION') { ?>
                                        <span class="badge badge-success">PRODUCTION</span>
                                    <?php } elseif ($model['model_status'] === 'PLANNED') { ?>
                                        <span class="badge badge-secondary">PLANNED</span>
                                    <?php } else { ?>
                                        <span class="badge badge-light">
                                            <?php echo h($model['model_status']); ?>
                                        </span>
                                    <?php } ?>
                                </td>

                                <td><?php echo h($model['training_status']); ?></td>

                                <td>
                                    <?php
                                    echo is_null($model['accuracy'])
                                        ? '<span class="text-muted">Pending</span>'
                                        : h(number_format((float)$model['accuracy'], 2)) . ' %';
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo is_null($model['f1_score'])
                                        ? '<span class="text-muted">Pending</span>'
                                        : h(number_format((float)$model['f1_score'], 2)) . ' %';
                                    ?>
                                </td>

                                <td>
                                    <?php if ((int)$model['is_active'] === 1) { ?>
                                        <span class="badge badge-primary">Active</span>
                                    <?php } else { ?>
                                        <span class="badge badge-light">Inactive</span>
                                    <?php } ?>
                                </td>

                                <td>
                                    <code><?php echo h($model['model_file']); ?></code>
                                </td>

                                <td>
                                    <?php echo empty($model['trained_at'])
                                        ? '<span class="text-muted">Not trained</span>'
                                        : h($model['trained_at']);
                                    ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

            <div class="small text-muted mt-3">
                Model Management supports model versioning, active model selection,
                training status tracking, and future integration with Random Forest and ANN models.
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
            search: "ค้นหา:",
            lengthMenu: "แสดง _MENU_ รายการ",
            info: "แสดง _START_ ถึง _END_ จาก _TOTAL_ รายการ",
            infoEmpty: "ไม่มีข้อมูล",
            zeroRecords: "ไม่พบข้อมูล",
            paginate: {
                first: "หน้าแรก",
                last: "หน้าสุดท้าย",
                next: "ถัดไป",
                previous: "ก่อนหน้า"
            }
        }
    });
});
</script>