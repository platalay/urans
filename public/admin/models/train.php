<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

function admin_training_algorithm_label(string $algorithm): string
{
    $normalized = strtolower(trim($algorithm));

    if ($normalized === 'random forest') {
        return t('admin', 'algorithm_random_forest');
    }

    if ($normalized === 'artificial neural network') {
        return t('admin', 'algorithm_artificial_neural_network');
    }

    if ($normalized === 'decision tree') {
        return t('admin', 'algorithm_decision_tree');
    }

    return $algorithm;
}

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

$page_title = t('admin', 'ml_training');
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

$training_steps = [
    ['percent' => 10, 'text' => t('admin', 'js_step_initializing')],
    ['percent' => 25, 'text' => t('admin', 'js_step_loading_dataset')],
    ['percent' => 40, 'text' => t('admin', 'js_step_cleaning_records')],
    ['percent' => 55, 'text' => t('admin', 'js_step_engineering_features')],
    ['percent' => 75, 'text' => t('admin', 'js_step_training_model')],
    ['percent' => 90, 'text' => t('admin', 'js_step_evaluating_model')],
    ['percent' => 100, 'text' => t('admin', 'js_step_saving_artifacts')],
];

$training_messages = [
    'readyToTrain' => t('admin', 'ready_to_train'),
    'completedReview' => t('admin', 'js_training_completed_review'),
    'deployTitle' => t('admin', 'js_deploy_title'),
    'deployHtml' => t('admin', 'js_deploy_html'),
    'deployConfirm' => t('admin', 'js_deploy_confirm'),
    'deployCancel' => t('admin', 'js_deploy_cancel'),
    'deployedTitle' => t('admin', 'js_deployed_title'),
    'deployedText' => t('admin', 'js_deployed_text'),
];

$training_features = [
    'feature_vessel_master',
    'feature_vessel_age',
    'feature_dqf_flags',
    'feature_license_status',
    'feature_previous_inspection',
    'feature_weight_difference',
    'feature_species_count',
    'feature_cc_count',
    'feature_port_count',
    'feature_activity_type',
    'feature_country',
    'feature_flag_state',
    'feature_gross_tonnage',
    'feature_length',
    'feature_port_history',
    'feature_inspection_history',
];
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('admin', 'ml_training')); ?></h1>
            <div class="small text-muted mt-1">
                <?php echo h(t('admin', 'training_page_subtitle')); ?>
            </div>
        </div>

        <a href="<?php echo url_for('/admin/models/index.php'); ?>" class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?php echo h(t('admin', 'back_to_models')); ?>
        </a>
    </div>

    <?php $flash_message = get_flash_message(); ?>
    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-success">
            <?php echo h($flash_message); ?>
        </div>
    <?php } ?>

    <div class="alert alert-info">
        <strong><?php echo h(t('admin', 'prototype_training_console_title')); ?></strong>
        <?php echo h(t('admin', 'prototype_training_console_body')); ?>
    </div>

    <div class="row">

        <!-- Left Column -->
        <div class="col-lg-8">

            <form method="get" action="<?php echo url_for('/admin/models/train.php'); ?>" id="trainingForm">

                <!-- Model Configuration -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'section_model_configuration')); ?></h6>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'algorithm')); ?></label>
                                <select name="algorithm" class="form-control form-control-sm">
                                    <option value="Random Forest"><?php echo h(t('admin', 'algorithm_random_forest')); ?></option>
                                    <option value="Artificial Neural Network"><?php echo h(t('admin', 'algorithm_decision_tree')); ?></option>
                                </select>
                            </div>

                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'model_version')); ?></label>
                                <input type="text" name="version" class="form-control form-control-sm" value="v0.1">
                            </div>

                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'target_variable')); ?></label>
                                <select name="target" class="form-control form-control-sm">
                                    <option value="risk_level"><?php echo h(t('admin', 'target_risk_level')); ?></option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Dataset Selection -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'section_dataset_selection')); ?></h6>
                    </div>
                    <div class="card-body">

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'dataset_source')); ?></label>
                                <select name="dataset_source" class="form-control form-control-sm">
                                    <option value="notification_records"><?php echo h(t('admin', 'dataset_source_notification_records')); ?></option>
                                    <option value="inspection_history"><?php echo h(t('admin', 'dataset_source_inspection_history')); ?></option>
                                    <option value="combined_dataset"><?php echo h(t('admin', 'dataset_source_combined_dataset')); ?></option>
                                </select>
                            </div>

                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'from_date')); ?></label>
                                <input type="date" name="from_date" class="form-control form-control-sm" value="<?php echo h($from_date); ?>">
                            </div>

                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'to_date')); ?></label>
                                <input type="date" name="to_date" class="form-control form-control-sm" value="<?php echo h($to_date); ?>">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-6">
                                <label><?php echo h(t('admin', 'countries')); ?></label>
                                <div class="border rounded p-2 small">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="countryThailand" checked>
                                        <label class="custom-control-label" for="countryThailand"><?php echo h(t('admin', 'country_thailand')); ?></label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="countryMyanmar" checked>
                                        <label class="custom-control-label" for="countryMyanmar"><?php echo h(t('admin', 'country_myanmar')); ?></label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="countryCambodia">
                                        <label class="custom-control-label" for="countryCambodia"><?php echo h(t('admin', 'country_cambodia')); ?></label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="countryMalaysia">
                                        <label class="custom-control-label" for="countryMalaysia"><?php echo h(t('admin', 'country_malaysia')); ?></label>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group col-md-6">
                                <label><?php echo h(t('admin', 'activity_types')); ?></label>
                                <div class="border rounded p-2 small">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="activityTransshipment" checked>
                                        <label class="custom-control-label" for="activityTransshipment"><?php echo h(t('admin', 'activity_transshipment')); ?></label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="activityLanding" checked>
                                        <label class="custom-control-label" for="activityLanding"><?php echo h(t('admin', 'activity_landing')); ?></label>
                                    </div>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input" id="activityIce">
                                        <label class="custom-control-label" for="activityIce"><?php echo h(t('admin', 'activity_ice_supply')); ?></label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'minimum_completed_fields')); ?></label>
                                <div class="input-group input-group-sm">
                                    <input type="number" name="min_completed" class="form-control" value="90" min="0" max="100">
                                    <div class="input-group-append">
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>

                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'duplicate_records')); ?></label>
                                <select name="duplicate_records" class="form-control form-control-sm">
                                    <option value="remove"><?php echo h(t('admin', 'remove_duplicates')); ?></option>
                                    <option value="keep"><?php echo h(t('admin', 'keep_records')); ?></option>
                                </select>
                            </div>

                            <div class="form-group col-md-4">
                                <label><?php echo h(t('admin', 'missing_values')); ?></label>
                                <select name="missing_values" class="form-control form-control-sm">
                                    <option value="remove"><?php echo h(t('admin', 'remove_incomplete_records')); ?></option>
                                    <option value="impute"><?php echo h(t('admin', 'impute_missing_values')); ?></option>
                                </select>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-info btn-sm">
                            <i class="fas fa-search fa-sm text-white-50"></i>
                            <?php echo h(t('admin', 'analyze_dataset')); ?>
                        </button>
                    </div>
                </div>

                <!-- Feature Selection -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'section_feature_selection')); ?></h6>
                    </div>
                    <div class="card-body">
                        <div class="row small">
                            <?php foreach ($training_features as $index => $feature_key) { ?>
                                <div class="col-md-4 mb-2">
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox"
                                               class="custom-control-input"
                                               id="feature<?php echo h($index); ?>"
                                               checked>
                                        <label class="custom-control-label" for="feature<?php echo h($index); ?>">
                                            <?php echo h(t('admin', $feature_key)); ?>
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
                        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'section_training_parameters')); ?></h6>
                    </div>
                    <div class="card-body">
                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label><?php echo h(t('admin', 'train_test_split')); ?></label>
                                <select name="split" class="form-control form-control-sm">
                                    <option value="80/20">80 / 20</option>
                                    <option value="70/30">70 / 30</option>
                                    <option value="75/25">75 / 25</option>
                                </select>
                            </div>

                            <div class="form-group col-md-3">
                                <label><?php echo h(t('admin', 'cross_validation')); ?></label>
                                <select name="cross_validation" class="form-control form-control-sm">
                                    <option value="5"><?php echo h(t('admin', 'fold_5')); ?></option>
                                    <option value="10"><?php echo h(t('admin', 'fold_10')); ?></option>
                                    <option value="0"><?php echo h(t('admin', 'none')); ?></option>
                                </select>
                            </div>

                            <div class="form-group col-md-3">
                                <label><?php echo h(t('admin', 'random_seed')); ?></label>
                                <input type="number" name="random_seed" class="form-control form-control-sm" value="42">
                            </div>

                            <div class="form-group col-md-3">
                                <label><?php echo h(t('admin', 'maximum_trees')); ?></label>
                                <input type="number" name="max_trees" class="form-control form-control-sm" value="100">
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label><?php echo h(t('admin', 'maximum_depth')); ?></label>
                                <input type="number" name="max_depth" class="form-control form-control-sm" value="20">
                            </div>

                            <div class="form-group col-md-3">
                                <label><?php echo h(t('admin', 'class_balance')); ?></label>
                                <select name="class_balance" class="form-control form-control-sm">
                                    <option value="balanced"><?php echo h(t('admin', 'balanced')); ?></option>
                                    <option value="none"><?php echo h(t('admin', 'none')); ?></option>
                                </select>
                            </div>

                            <div class="form-group col-md-3">
                                <label><?php echo h(t('admin', 'output_classes')); ?></label>
                                <input type="text" class="form-control form-control-sm" value="<?php echo h(t('admin', 'output_classes_value')); ?>" readonly>
                            </div>

                            <div class="form-group col-md-3">
                                <label><?php echo h(t('admin', 'feature_count')); ?></label>
                                <input type="text" class="form-control form-control-sm" value="<?php echo h(t('admin', 'feature_count_value')); ?>" readonly>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Training Action -->
                <div class="card shadow mb-4">
                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'section_training_action')); ?></h6>
                    </div>
                    <div class="card-body">

                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="small text-muted mb-2">
                                    <?php echo h(t('admin', 'training_action_hint')); ?>
                                </div>
                                <div class="progress mb-2" style="height: 18px;">
                                    <div id="trainingProgress" class="progress-bar progress-bar-striped progress-bar-animated bg-success"
                                         role="progressbar" style="width: 0%">0%</div>
                                </div>
                                <div id="trainingStatus" class="small text-muted"><?php echo h(t('admin', 'ready_to_train')); ?></div>
                            </div>

                            <div class="col-md-4 text-md-right mt-3 mt-md-0">
                                <button type="button" id="trainBtn" class="btn btn-success btn-sm shadow-sm">
                                    <i class="fas fa-play fa-sm text-white-50"></i>
                                    <?php echo h(t('admin', 'train_model')); ?>
                                </button>
                                <button type="button" id="deployBtn" class="btn btn-primary btn-sm shadow-sm" disabled>
                                    <i class="fas fa-rocket fa-sm text-white-50"></i>
                                    <?php echo h(t('admin', 'deploy_model')); ?>
                                </button>
                            </div>
                        </div>

                        <div id="trainingResult" class="mt-4" style="display:none;">
                            <div class="alert alert-success mb-3">
                                <strong><?php echo h(t('admin', 'training_completed_title')); ?></strong>
                                <?php echo h(t('admin', 'training_completed_message')); ?>
                            </div>

                            <div class="row">
                                <div class="col-md-3 mb-3">
                                    <div class="card border-left-success h-100 py-2">
                                        <div class="card-body py-2">
                                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1"><?php echo h(t('admin', 'accuracy')); ?></div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800" id="metricAccuracy">-</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="card border-left-info h-100 py-2">
                                        <div class="card-body py-2">
                                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1"><?php echo h(t('admin', 'precision')); ?></div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800" id="metricPrecision">-</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="card border-left-warning h-100 py-2">
                                        <div class="card-body py-2">
                                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1"><?php echo h(t('admin', 'recall')); ?></div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800" id="metricRecall">-</div>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-md-3 mb-3">
                                    <div class="card border-left-primary h-100 py-2">
                                        <div class="card-body py-2">
                                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1"><?php echo h(t('admin', 'f1_score')); ?></div>
                                            <div class="h5 mb-0 font-weight-bold text-gray-800" id="metricF1">-</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <table class="table table-bordered table-sm mb-0">
                                <tbody>
                                    <tr>
                                        <th style="width:240px;"><?php echo h(t('admin', 'generated_model_version')); ?></th>
                                        <td><code><?php echo h(t('admin', 'generated_model_version_value')); ?></code></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo h(t('admin', 'model_file')); ?></th>
                                        <td><code>models/urans_rf_prototype_v0_2.pkl</code></td>
                                    </tr>
                                    <tr>
                                        <th><?php echo h(t('admin', 'status')); ?></th>
                                        <td><span class="badge badge-success"><?php echo h(t('admin', 'ready_for_validation')); ?></span></td>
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
                    <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'current_active_model')); ?></h6>
                </div>
                <div class="card-body">
                    <?php if (!empty($active_model)) { ?>
                        <div class="mb-2">
                            <div class="small text-muted"><?php echo h(t('admin', 'model_code')); ?></div>
                            <div class="font-weight-bold"><?php echo h($active_model['model_code']); ?></div>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted"><?php echo h(t('admin', 'algorithm')); ?></div>
                            <span class="badge badge-success"><?php echo h(admin_training_algorithm_label((string) $active_model['algorithm'])); ?></span>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted"><?php echo h(t('admin', 'version')); ?></div>
                            <div><?php echo h($active_model['version']); ?></div>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted"><?php echo h(t('admin', 'training_status')); ?></div>
                            <span class="badge badge-warning">
                                <?php echo h($active_model['training_status']); ?>
                            </span>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted"><?php echo h(t('admin', 'accuracy')); ?></div>
                            <div>
                                <?php echo is_null($active_model['accuracy'])
                                    ? '<span class="text-muted">' . h(t('admin', 'not_trained')) . '</span>'
                                    : h(number_format((float)$active_model['accuracy'], 2)) . ' %'; ?>
                            </div>
                        </div>
                        <div class="mb-2">
                            <div class="small text-muted"><?php echo h(t('admin', 'model_file')); ?></div>
                            <code><?php echo h($active_model['model_file']); ?></code>
                        </div>
                    <?php } else { ?>
                        <div class="alert alert-warning mb-0">
                            <?php echo h(t('admin', 'no_active_model_found')); ?>
                        </div>
                    <?php } ?>
                </div>
            </div>

            <!-- Dataset Summary -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'dataset_summary')); ?></h6>
                </div>
                <div class="card-body">
                    <table class="table table-bordered table-sm mb-3">
                        <tbody>
                            <tr>
                                <th><?php echo h(t('admin', 'date_range')); ?></th>
                                <td><?php echo h(sprintf(t('admin', 'date_range_value'), $from_date, $to_date)); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('admin', 'total_records')); ?></th>
                                <td><?php echo number_format($total_records); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('admin', 'ready_records')); ?></th>
                                <td><?php echo number_format($ready_records); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('admin', 'missing_incomplete')); ?></th>
                                <td><?php echo number_format($missing_records); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('admin', 'training_records')); ?></th>
                                <td><?php echo number_format($training_records); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('admin', 'testing_records')); ?></th>
                                <td><?php echo number_format($testing_records); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('admin', 'features')); ?></th>
                                <td><?php echo h(t('admin', 'feature_count_value')); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('admin', 'output_classes')); ?></th>
                                <td><?php echo h(t('admin', 'output_classes_value')); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('admin', 'estimated_time')); ?></th>
                                <td><?php echo h(sprintf(t('admin', 'estimated_time_value'), $estimated_training_seconds)); ?></td>
                            </tr>
                        </tbody>
                    </table>

                    <?php if ($ready_records <= 0) { ?>
                        <div class="alert alert-warning small mb-0">
                            <?php echo h(t('admin', 'no_complete_records_warning')); ?>
                        </div>
                    <?php } else { ?>
                        <div class="alert alert-success small mb-0">
                            <?php echo h(t('admin', 'dataset_ready_success')); ?>
                        </div>
                    <?php } ?>
                </div>
            </div>

            <!-- ML Lifecycle -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('admin', 'ml_lifecycle')); ?></h6>
                </div>
                <div class="card-body small">
                    <div class="mb-2"><span class="badge badge-primary mr-1">1</span> <?php echo h(t('admin', 'lifecycle_analyze_dataset')); ?></div>
                    <div class="mb-2"><span class="badge badge-primary mr-1">2</span> <?php echo h(t('admin', 'lifecycle_clean_engineer_features')); ?></div>
                    <div class="mb-2"><span class="badge badge-primary mr-1">3</span> <?php echo h(t('admin', 'lifecycle_train_model')); ?></div>
                    <div class="mb-2"><span class="badge badge-primary mr-1">4</span> <?php echo h(t('admin', 'lifecycle_evaluate_metrics')); ?></div>
                    <div class="mb-0"><span class="badge badge-primary mr-1">5</span> <?php echo h(t('admin', 'lifecycle_deploy_active_model')); ?></div>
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
    const trainingSteps = <?php echo json_encode($training_steps, JSON_UNESCAPED_UNICODE); ?>;
    const trainingMessages = <?php echo json_encode($training_messages, JSON_UNESCAPED_UNICODE); ?>;

    $('#trainBtn').on('click', function () {
        const $btn = $(this);
        const $deployBtn = $('#deployBtn');
        const $progress = $('#trainingProgress');
        const $status = $('#trainingStatus');
        const $result = $('#trainingResult');

        $btn.prop('disabled', true);
        $deployBtn.prop('disabled', true);
        $result.hide();

        let i = 0;

        function runStep() {
            const step = trainingSteps[i];
            $progress.css('width', step.percent + '%').text(step.percent + '%');
            $status.text(step.text);

            i++;

            if (i < trainingSteps.length) {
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

                $status.text(trainingMessages.completedReview);
                $result.fadeIn();
                $deployBtn.prop('disabled', false);
                $btn.prop('disabled', false);
            }
        }

        runStep();
    });

    $('#deployBtn').on('click', function () {
        Swal.fire({
            title: trainingMessages.deployTitle,
            html: trainingMessages.deployHtml,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: trainingMessages.deployConfirm,
            cancelButtonText: trainingMessages.deployCancel
        }).then(function (result) {
            if (result.isConfirmed) {
                Swal.fire({
                    title: trainingMessages.deployedTitle,
                    text: trainingMessages.deployedText,
                    icon: 'success'
                });
            }
        });
    });

});
</script>
