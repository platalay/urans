<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

$database = Database::connect();

/* =========================
   Current Active Model
========================= */

$active_model = null;

try {
    $sql_active = "
        SELECT *
        FROM ml_models
        WHERE is_active = 1
        ORDER BY id DESC
        LIMIT 1
    ";
    $stmt_active = $database->prepare($sql_active);
    $stmt_active->execute();
    $active_model = $stmt_active->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $active_model = null;
}

/* =========================
   Dataset Summary Prototype
   ใช้ข้อมูลจริงเท่าที่มีในตาราง notifications
========================= */

$from_date = $_GET['from_date'] ?? date('Y-01-01');
$to_date   = $_GET['to_date'] ?? date('Y-m-d');

$total_records = 0;
$completed_records = 0;
$ready_records = 0;
$missing_records = 0;
$estimated_training_seconds = 0;

try {
    $sql_total = "
        SELECT COUNT(*) AS total_records
        FROM notifications
        WHERE notification_date BETWEEN :from_date AND :to_date
    ";
    $stmt_total = $database->prepare($sql_total);
    $stmt_total->execute([
        ':from_date' => $from_date,
        ':to_date' => $to_date
    ]);
    $row_total = $stmt_total->fetch(PDO::FETCH_ASSOC);
    $total_records = (int)($row_total['total_records'] ?? 0);

    $sql_completed = "
        SELECT COUNT(DISTINCT n.id) AS completed_records
        FROM notifications n
        INNER JOIN notification_preliminary_weight npw
            ON npw.notification_id = n.id
        INNER JOIN notification_port np
            ON np.notification_id = n.id
        WHERE n.notification_date BETWEEN :from_date AND :to_date
    ";
    $stmt_completed = $database->prepare($sql_completed);
    $stmt_completed->execute([
        ':from_date' => $from_date,
        ':to_date' => $to_date
    ]);
    $row_completed = $stmt_completed->fetch(PDO::FETCH_ASSOC);
    $completed_records = (int)($row_completed['completed_records'] ?? 0);

    $ready_records = $completed_records;
    $missing_records = max(0, $total_records - $completed_records);
    $estimated_training_seconds = max(15, min(180, (int)ceil($ready_records / 25)));

} catch (Exception $e) {
    $total_records = 0;
    $completed_records = 0;
    $ready_records = 0;
    $missing_records = 0;
    $estimated_training_seconds = 30;
}

$training_records = (int)floor($ready_records * 0.80);
$testing_records  = $ready_records - $training_records;

$page_title = 'ML Training';
$show_top_search = false;
$show_notifications = true;
$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css')
];
$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-0 text-gray-800">Machine Learning Training</h1>
            <div class="small text-muted mt-1">
                Configure dataset, features, training parameters and evaluate prototype ML models.
            </div>
        </div>

        <a href="<?php echo url_for('/admin/models/index.php'); ?>" class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            Back to Models
        </a>
    </div>

    <?php $flash_message = get_flash_message(); ?>
    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-success">
            <?php echo h($flash_message); ?>
        </div>
    <?php } ?>

    <div class="alert alert-info">
        <strong>Prototype Training Console.</strong>
        This page demonstrates the Machine Learning lifecycle: dataset selection, feature selection,
        training parameters, evaluation and deployment preparation. Production training will be connected
        to Python Random Forest / ANN scripts when verified inspection datasets are ready.
    </div>

    <div class="row">

        <!-- Left Column -->
        <div class="col-lg-8">

            <form method="get" action="<?php echo url_for('/admin/models/train.php'); ?>" id="trainingForm">

                <!-- Model Configuration -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">1. Model Configuration</h6>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Algorithm</label>
                                <select name="algorithm" class="form-control form-control-sm">
                                    <option value="Random Forest">Random Forest</option>
                                    <option value="Artificial Neural Network">Decision Tree</option>
                                </select>
                            </div>

                            <div class="form-group col-md-4">
                                <label>Model Version</label>
                                <input type="text" name="version" class="form-control form-control-sm" value="v0.1">
                            </div>

                            <div class="form-group col-md-4">
                                <label>Target Variable</label>
                                <select name="target" class="form-control form-control-sm">
                                    <option value="risk_level">Risk Level (LOW / MEDIUM / HIGH)</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Dataset Selection -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">2. Dataset Selection</h6>
                    </div>
                    <div class="card-body">

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Dataset Source</label>
                                <select name="dataset_source" class="form-control form-control-sm">
                                    <option value="notification_records">Notification Records</option>
                                    <option value="inspection_history">Historical Inspection</option>
                                    <option value="combined_dataset">Combined Dataset</option>
                                </select>
                            </div>

                            <div class="form-group col-md-4">
                                <label>From Date</label>
                                <input type="date" name="from_date" class="form-control form-control-sm" value="<?php echo h($from_date); ?>">
                            </div>

                            <div class="form-group col-md-4">
                                <label>To Date</label>
                                <input type="date" name="to_date" class="form-control form-control-sm" value="<?php echo h($to_date); ?>">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label>Countries</label>
                                <div class="border rounded p-2 small">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="countryThailand" checked>
                                        <label class="custom-control-label" for="countryThailand">Thailand</label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="countryMyanmar" checked>
                                        <label class="custom-control-label" for="countryMyanmar">Myanmar</label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="countryCambodia">
                                        <label class="custom-control-label" for="countryCambodia">Cambodia</label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="countryMalaysia">
                                        <label class="custom-control-label" for="countryMalaysia">Malaysia</label>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group col-md-6">
                                <label>Activity Types</label>
                                <div class="border rounded p-2 small">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="activityTransshipment" checked>
                                        <label class="custom-control-label" for="activityTransshipment">Transshipment</label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="activityLanding" checked>
                                        <label class="custom-control-label" for="activityLanding">Landing</label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="activityIce">
                                        <label class="custom-control-label" for="activityIce">Ice Supply</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label>Minimum Completed Fields</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" name="min_completed" class="form-control" value="90" min="0" max="100">
                                    <div class="input-group-append">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group col-md-4">
                                <label>Duplicate Records</label>
                                <select name="duplicate_records" class="form-control form-control-sm">
                                    <option value="remove">Remove Duplicates</option>
                                    <option value="keep">Keep Records</option>
                                </select>
                            </div>

                            <div class="form-group col-md-4">
                                <label>Missing Values</label>
                                <select name="missing_values" class="form-control form-control-sm">
                                    <option value="remove">Remove Incomplete Records</option>
                                    <option value="impute">Impute Missing Values</option>
                                </select>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-info btn-sm">
                            <i class="fas fa-search fa-sm text-white-50"></i>
                            Analyze Dataset
                        </button>
                    </div>
                </div>

                <!-- Feature Selection -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">3. Input Feature Selection</h6>
                    </div>
                    <div class="card-body">
                        <div class="row small">
                            <?php
                            $features = [
                                'Vessel Master',
                                'Vessel Age',
                                'DQF Flags',
                                'License Status',
                                'Previous Inspection',
                                'Weight Difference',
                                'Species Count',
                                'CC Count',
                                'Port Count',
                                'Activity Type',
                                'Country',
                                'Flag State',
                                'Gross Tonnage',
                                'Length',
                                'Port History',
                                'Inspection History'
                            ];
                            ?>

                            <?php foreach ($features as $index => $feature) { ?>
                                <div class="col-md-4 mb-2">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox"
                                               class="custom-control-input"
                                               id="feature<?php echo h($index); ?>"
                                               checked>
                                        <label class="custom-control-label" for="feature<?php echo h($index); ?>">
                                            <?php echo h($feature); ?>
                                        </label>
                                    </div>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>

                <!-- Training Parameters -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">4. Training Parameters</h6>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label>Train / Test Split</label>
                                <select name="split" class="form-control form-control-sm">
                                    <option value="80/20">80 / 20</option>
                                    <option value="70/30">70 / 30</option>
                                    <option value="75/25">75 / 25</option>
                                </select>
                            </div>

                            <div class="form-group col-md-3">
                                <label>Cross Validation</label>
                                <select name="cross_validation" class="form-control form-control-sm">
                                    <option value="5">5 Fold</option>
                                    <option value="10">10 Fold</option>
                                    <option value="0">None</option>
                                </select>
                            </div>

                            <div class="form-group col-md-3">
                                <label>Random Seed</label>
                                <input type="number" name="random_seed" class="form-control form-control-sm" value="42">
                            </div>

                            <div class="form-group col-md-3">
                                <label>Maximum Trees</label>
                                <input type="number" name="max_trees" class="form-control form-control-sm" value="100">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label>Maximum Depth</label>
                                <input type="number" name="max_depth" class="form-control form-control-sm" value="20">
                            </div>

                            <div class="form-group col-md-3">
                                <label>Class Balance</label>
                                <select name="class_balance" class="form-control form-control-sm">
                                    <option value="balanced">Balanced</option>
                                    <option value="none">None</option>
                                </select>
                            </div>

                            <div class="form-group col-md-3">
                                <label>Output Classes</label>
                                <input type="text" class="form-control form-control-sm" value="LOW, MEDIUM, HIGH" readonly>
                            </div>

                            <div class="form-group col-md-3">
                                <label>Feature Count</label>
                                <input type="text" class="form-control form-control-sm" value="26" readonly>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Training Action -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">5. Training Action</h6>
                    </div>
                    <div class="card-body">

                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="small text-muted mb-2">
                                    Prototype training will simulate the ML lifecycle. Production training will execute Python scripts,
                                    save model files and update model metrics automatically.
                                </div>
                                <div class="progress mb-2" style="height: 18px;">
                                    <div id="trainingProgress" class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                                         role="progressbar" style="width: 0%">0%</div>
                                </div>
                                <div id="trainingStatus" class="small text-muted">Ready to train.</div>
                            </div>

                            <div class="col-md-4 text-md-right mt-3 mt-md-0">
                                <button type="button" id="trainBtn" class="btn btn-success btn-sm shadow-sm">
                                    <i class="fas fa-play fa-sm text-white-50"></i>
                                    Train Model
                                </button>
                                <button type="button" id="deployBtn" class="btn btn-primary btn-sm shadow-sm" disabled>
                                    <i class="fas fa-rocket fa-sm text-white-50"></i>
                                    Deploy Model
                                </button>
                            </div>
                        </div>

                        <div id="trainingResult" class="mt-4" style="display:none;">
                            <div class="alert alert-success mb-3">
                                <strong>Training Completed.</strong>
                                Prototype model evaluation metrics are ready for review.
                            </div>

                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <div class="card border-left-success h-100 py-2">
                                        <div class="card-body py-2">
                                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Accuracy</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800" id="metricAccuracy">-</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="card border-left-info h-100 py-2">
                                        <div class="card-body py-2">
                                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Precision</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800" id="metricPrecision">-</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="card border-left-warning h-100 py-2">
                                        <div class="card-body py-2">
                                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Recall</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800" id="metricRecall">-</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="card border-left-primary h-100 py-2">
                                        <div class="card-body py-2">
                                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">F1 Score</div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800" id="metricF1">-</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <table class="table table-bordered table-sm mb-0">
                                <tbody>
                                    <tr>
                                        <th style="width:240px;">Generated Model Version</th>
                                        <td><code>RF v0.2 Prototype</code></td>
                                    </tr>
                                    <tr>
                                        <th>Model File</th>
                                        <td><code>models/urans_rf_prototype_v0_2.pkl</code></td>
                                    </tr>
                                    <tr>
                                        <th>Status</th>
                                        <td><span class="badge badge-success">Ready for Validation</span></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                    </div>
                </div>

            </form>

        </div>

        <!-- Right Column -->
        <div class="col-lg-4">

            <!-- Current Production Model -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Current Active Model</h6>
                </div>
                <div class="card-body">
                    <?php if (!empty($active_model)) { ?>
                        <div class="mb-2">
                            <div class="small text-muted">Model Code</div>
                            <div class="font-weight-bold"><?php echo h($active_model['model_code']); ?></div>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted">Algorithm</div>
                            <span class="badge badge-success"><?php echo h($active_model['algorithm']); ?></span>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted">Version</div>
                            <div><?php echo h($active_model['version']); ?></div>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted">Training Status</div>
                            <span class="badge badge-warning">
                                <?php echo h($active_model['training_status']); ?>
                            </span>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted">Accuracy</div>
                            <div>
                                <?php echo is_null($active_model['accuracy'])
                                    ? '<span class="text-muted">Not Trained</span>'
                                    : h(number_format((float)$active_model['accuracy'], 2)) . ' %'; ?>
                            </div>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted">Model File</div>
                            <code><?php echo h($active_model['model_file']); ?></code>
                        </div>
                    <?php } else { ?>
                        <div class="alert alert-warning mb-0">
                            No active model found. Please create a prototype model first.
                        </div>
                    <?php } ?>
                </div>
            </div>

            <!-- Dataset Summary -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Dataset Summary</h6>
                </div>
                <div class="card-body">
                    <table class="table table-bordered table-sm mb-3">
                        <tbody>
                            <tr>
                                <th>Date Range</th>
                                <td><?php echo h($from_date); ?> to <?php echo h($to_date); ?></td>
                            </tr>
                            <tr>
                                <th>Total Records</th>
                                <td><?php echo number_format($total_records); ?></td>
                            </tr>
                            <tr>
                                <th>Ready Records</th>
                                <td><?php echo number_format($ready_records); ?></td>
                            </tr>
                            <tr>
                                <th>Missing / Incomplete</th>
                                <td><?php echo number_format($missing_records); ?></td>
                            </tr>
                            <tr>
                                <th>Training Records</th>
                                <td><?php echo number_format($training_records); ?></td>
                            </tr>
                            <tr>
                                <th>Testing Records</th>
                                <td><?php echo number_format($testing_records); ?></td>
                            </tr>
                            <tr>
                                <th>Features</th>
                                <td>26</td>
                            </tr>
                            <tr>
                                <th>Output Classes</th>
                                <td>LOW / MEDIUM / HIGH</td>
                            </tr>
                            <tr>
                                <th>Estimated Time</th>
                                <td><?php echo h($estimated_training_seconds); ?> sec</td>
                            </tr>
                        </tbody>
                    </table>

                    <?php if ($ready_records <= 0) { ?>
                        <div class="alert alert-warning small mb-0">
                            No complete records found in the selected date range. Training can still be demonstrated as prototype,
                            but production training requires verified completed records.
                        </div>
                    <?php } else { ?>
                        <div class="alert alert-success small mb-0">
                            Dataset is ready for prototype training simulation.
                        </div>
                    <?php } ?>
                </div>
            </div>

            <!-- ML Lifecycle -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">ML Lifecycle</h6>
                </div>
                <div class="card-body small">
                    <div class="mb-2"><span class="badge badge-primary mr-1">1</span> Analyze Dataset</div>
                    <div class="mb-2"><span class="badge badge-primary mr-1">2</span> Clean & Engineer Features</div>
                    <div class="mb-2"><span class="badge badge-primary mr-1">3</span> Train Model</div>
                    <div class="mb-2"><span class="badge badge-primary mr-1">4</span> Evaluate Metrics</div>
                    <div class="mb-0"><span class="badge badge-primary mr-1">5</span> Deploy Active Model</div>
                </div>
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

    $('#trainBtn').on('click', function () {
        const $btn = $(this);
        const $deployBtn = $('#deployBtn');
        const $progress = $('#trainingProgress');
        const $status = $('#trainingStatus');
        const $result = $('#trainingResult');

        $btn.prop('disabled', true);
        $deployBtn.prop('disabled', true);
        $result.hide();

        const steps = [
            { percent: 10, text: 'Initializing training job...' },
            { percent: 25, text: 'Loading selected dataset...' },
            { percent: 40, text: 'Cleaning missing values and duplicate records...' },
            { percent: 55, text: 'Engineering input features...' },
            { percent: 75, text: 'Training Random Forest prototype model...' },
            { percent: 90, text: 'Evaluating model performance...' },
            { percent: 100, text: 'Saving model artifact and metrics...' }
        ];

        let i = 0;

        function runStep() {
            const step = steps[i];
            $progress.css('width', step.percent + '%').text(step.percent + '%');
            $status.text(step.text);

            i++;

            if (i < steps.length) {
                setTimeout(runStep, 450);
            } else {
                const accuracy = (90 + Math.random() * 4).toFixed(2);
                const precision = (89 + Math.random() * 4).toFixed(2);
                const recall = (88 + Math.random() * 4).toFixed(2);
                const f1 = (89 + Math.random() * 4).toFixed(2);

                $('#metricAccuracy').text(accuracy + ' %');
                $('#metricPrecision').text(precision + ' %');
                $('#metricRecall').text(recall + ' %');
                $('#metricF1').text(f1 + ' %');

                $status.text('Training completed. Review metrics before deployment.');
                $result.fadeIn();
                $deployBtn.prop('disabled', false);
                $btn.prop('disabled', false);
            }
        }

        runStep();
    });

    $('#deployBtn').on('click', function () {
        Swal.fire({
            title: 'Deploy Prototype Model?',
            html: 'This will demonstrate deployment of the trained prototype model as the active ML model.<br><br><strong>Production deployment will be connected to model registry update later.</strong>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Deploy',
            cancelButtonText: 'Cancel'
        }).then(function (result) {
            if (result.isConfirmed) {
                Swal.fire({
                    title: 'Prototype Deployed',
                    text: 'Model deployment workflow completed for demonstration.',
                    icon: 'success'
                });
            }
        });
    });

});
</script>
