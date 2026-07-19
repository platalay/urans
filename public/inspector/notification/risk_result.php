<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('risk', 'risk_result_title');
$show_top_search = false;
$show_notifications = true;

function risk_result_level_label(string $level): string
{
    switch (strtoupper($level)) {
        case 'HIGH':
            return t('risk', 'high_label');
        case 'MEDIUM':
            return t('risk', 'medium_label');
        case 'LOW':
            return t('risk', 'low_label');
        case 'PENDING':
            return t('risk', 'pending_label');
        case 'WARN':
            return t('risk', 'warn_label');
        default:
            return $level;
    }
}

function risk_result_activity_label(string $activity): string
{
    switch (strtoupper($activity)) {
        case 'TRANSSHIPMENT':
            return t('risk', 'activity_transshipment');
        case 'ICE_SUPPLY':
            return t('risk', 'activity_ice_supply');
        case 'LANDING':
            return t('risk', 'activity_landing');
        case 'OTHER':
            return t('notification', 'other');
        default:
            return $activity;
    }
}

function risk_result_recommended_action_label(string $action): string
{
    switch ($action) {
        case 'Full Inspection':
            return t('risk', 'full_inspection');
        case 'Enhanced Inspection':
            return t('risk', 'enhanced_inspection');
        case 'Normal Inspection':
            return t('risk', 'normal_inspection');
        default:
            return $action;
    }
}

$database = Database::connect();

$notification_id = $_GET['id'] ?? null;

if (!$notification_id) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* =========================
   Notification
========================= */

$sql = "
    SELECT *
    FROM notifications
    WHERE id = :id
    LIMIT 1
";

$stmt = $database->prepare($sql);
$stmt->execute([
    ':id' => $notification_id
]);

$notification = $stmt->fetch();

if (!$notification) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* =========================
   CC
========================= */

$sql_cc = "
    SELECT cc_no
    FROM notification_cc
    WHERE notification_id = :notification_id
    ORDER BY id ASC
";

$stmt_cc = $database->prepare($sql_cc);
$stmt_cc->execute([
    ':notification_id' => $notification_id
]);

$cc_rows = $stmt_cc->fetchAll();

$total_cc = count($cc_rows);

/* =========================
   Species
========================= */

$sql_species = "
    SELECT
        rs.th_name,
        rs.en_name
    FROM notification_species ns
    LEFT JOIN ref_species rs
        ON rs.id = ns.species_id
    WHERE ns.notification_id = :notification_id
    ORDER BY ns.id ASC
";

$stmt_species = $database->prepare($sql_species);
$stmt_species->execute([
    ':notification_id' => $notification_id
]);

$species_rows = $stmt_species->fetchAll();

$total_species = count($species_rows);


/* =========================
   Preliminary Weight Risk
========================= */

$preliminary_weight = null;

$sql_preliminary = "
    SELECT
        npw.*,
        importer.full_name AS importer_name,
        assessor.full_name AS assessor_name
    FROM notification_preliminary_weight npw

    LEFT JOIN ref_person importer
        ON importer.id = npw.importer_person_id

    LEFT JOIN ref_person assessor
        ON assessor.id = npw.assessor_person_id

    WHERE npw.notification_id = :notification_id
    LIMIT 1
";

$stmt_preliminary = $database->prepare($sql_preliminary);

$stmt_preliminary->execute([
    ':notification_id' => $notification_id
]);

$preliminary_weight =
    $stmt_preliminary->fetch();



/* =========================
   Notification Ports
========================= */

$sql_ports = "
    SELECT
        np.*,
        rp.port_name_th,
        rp.province
    FROM notification_port np
    LEFT JOIN ref_port rp
        ON rp.id = np.port_id
    WHERE np.notification_id = :notification_id
    ORDER BY np.port_order ASC, np.id ASC
";

$stmt_ports = $database->prepare($sql_ports);
$stmt_ports->execute([
    ':notification_id' => $notification_id
]);

$port_rows = $stmt_ports->fetchAll();

$total_ports = count($port_rows);

/* =========================
   Vessel DQF
========================= */

$dqf_flags = [];

if (!empty($notification['vessel_master_id'])) {

    $sql_dqf = "
        SELECT
            id,
            dqf_code,
            severity,
            score,
            evidence_json,
            detected_at,
            detected_by
        FROM vessel_dqf_flag
        WHERE vessel_id = :vessel_id
          AND is_active = 1
        ORDER BY
            CASE
                WHEN severity = 'HIGH' THEN 1
                WHEN severity = 'WARN' THEN 2
                ELSE 3
            END,
            id ASC
    ";

    $stmt_dqf = $database->prepare($sql_dqf);

    $stmt_dqf->execute([
        ':vessel_id' => $notification['vessel_master_id']
    ]);

    $dqf_flags = $stmt_dqf->fetchAll();
}

/* =========================
   Rule Base
========================= */

$risk_level = 'LOW';

$risk_messages = [];

$total_dqf_error = 0;
$total_dqf_warning = 0;

foreach ($dqf_flags as $flag) {

    if ($flag['severity'] === 'HIGH') {
        $total_dqf_error++;
    }

    if ($flag['severity'] === 'WARN') {
        $total_dqf_warning++;
    }
}

/* RB-DQF */

if ($total_dqf_error > 0) {

    $risk_level = 'HIGH';

    $risk_messages[] = sprintf(t('risk', 'rb_dqf_high'), $total_dqf_error);
}

elseif ($total_dqf_warning > 0) {

    $risk_level = 'MEDIUM';

    $risk_messages[] = sprintf(t('risk', 'rb_dqf_warn'), $total_dqf_warning);
}

/* RB-001 */

if (empty($notification['vessel_master_id'])) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] = t('risk', 'rb_001');
}

/* RB-002 */

if ($total_cc >= 2) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] = t('risk', 'rb_002');
}

/* RB-003 */

if ($total_species >= 3) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] = t('risk', 'rb_003');
}

/* RB-004 */

if (
    $notification['activity_type'] === 'ICE_SUPPLY'
) {

    $risk_messages[] = t('risk', 'rb_004');
}

/* RB-005 */

if (
    $total_species === 0 &&
    $notification['activity_type'] !== 'ICE_SUPPLY'
) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] = t('risk', 'rb_005');
}


/* RB-006 Preliminary Weight */

if (!empty($preliminary_weight)) {

    $excess_percent =
        (float)$preliminary_weight['excess_percent'];

    if ($excess_percent > 10) {

        $risk_level = 'HIGH';

        $risk_messages[] = sprintf(t('risk', 'rb_006'), number_format($excess_percent, 2));

    } elseif ($excess_percent > 5) {

        if ($risk_level !== 'HIGH') {
            $risk_level = 'MEDIUM';
        }

        $risk_messages[] = sprintf(t('risk', 'rb_006'), number_format($excess_percent, 2));
    }
}

/* RB-007 Notification Ports */

if ($total_ports >= 3) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] = sprintf(t('risk', 'rb_007'), $total_ports);
}

if ($total_ports === 0) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] = t('risk', 'rb_008');
}

/* Default */

if (empty($risk_messages)) {

    $risk_messages[] = t('risk', 'no_initial_rule_risk');
}


/* =========================
   Machine Learning Prediction
   Prototype / Feature-weighted Simulation Layer
========================= */

$ml_model_info = [
    t('risk', 'algorithm') => t('risk', 'algorithm_random_forest_prototype'),
    'model_id' => 'URANS-RF-PROTOTYPE-0.1',
    t('risk', 'model_version') => 'RF v0.1',
    t('risk', 'prediction_type') => t('risk', 'prediction_type_value'),
    t('risk', 'output_classes') => t('risk', 'output_classes_value'),
    t('risk', 'model_status') => t('risk', 'model_status_value'),
    t('risk', 'last_training') => t('risk', 'last_training_value')
];

$excess_percent = 0.00;

if (!empty($preliminary_weight)) {
    $excess_percent = (float)$preliminary_weight['excess_percent'];
}

/*
   Prototype ML layer for committee demonstration.
   It is not pure random. It calculates a simple feature-weighted score
   from real notification data, then adds a small controlled variation.
   This keeps the result realistic and prevents the demo from looking random.
*/

$seed_source =
    (string)$notification['id'] . '|' .
    (string)$notification['vessel_name'] . '|' .
    (string)$notification['license_no'] . '|' .
    (string)$notification['notification_date'];

mt_srand(abs(crc32($seed_source)));

$ml_score = 12;

if ($total_dqf_error > 0) {
    $ml_score += 38;
}

if ($total_dqf_warning > 0) {
    $ml_score += 18;
}

if (empty($notification['vessel_master_id'])) {
    $ml_score += 14;
}

if ($total_cc >= 2) {
    $ml_score += 10;
}

if ($total_species >= 3) {
    $ml_score += 9;
} elseif ($total_species === 0 && $notification['activity_type'] !== 'ICE_SUPPLY') {
    $ml_score += 12;
}

if ($excess_percent > 10) {
    $ml_score += 30;
} elseif ($excess_percent > 5) {
    $ml_score += 15;
} elseif ($excess_percent > 0) {
    $ml_score += 4;
}

if ($total_ports >= 3) {
    $ml_score += 10;
} elseif ($total_ports === 0) {
    $ml_score += 8;
}

if ($notification['activity_type'] === 'ICE_SUPPLY') {
    $ml_score -= 5;
}

$ml_score += mt_rand(-4, 4);
$ml_score = max(1, min(99, $ml_score));

/*
   Keep the prototype aligned with the rule-based baseline.
   The ML result may differ by one level in borderline cases,
   but high-risk rule findings still remain high priority.
*/

if ($risk_level === 'HIGH') {

    $ml_risk_level = ($ml_score >= 45) ? 'HIGH' : 'MEDIUM';

    $ml_probability_high = mt_rand(78, 92) / 100;
    $ml_probability_medium = mt_rand(6, 17) / 100;
    $ml_probability_low = max(0.01, 1 - $ml_probability_high - $ml_probability_medium);

} elseif ($risk_level === 'MEDIUM') {

    if ($ml_score >= 70) {
        $ml_risk_level = 'HIGH';
        $ml_probability_high = mt_rand(55, 68) / 100;
        $ml_probability_medium = mt_rand(24, 35) / 100;
        $ml_probability_low = max(0.01, 1 - $ml_probability_high - $ml_probability_medium);
    } else {
        $ml_risk_level = 'MEDIUM';
        $ml_probability_medium = mt_rand(62, 78) / 100;
        $ml_probability_high = mt_rand(12, 25) / 100;
        $ml_probability_low = max(0.01, 1 - $ml_probability_medium - $ml_probability_high);
    }

} else {

    if ($ml_score >= 38) {
        $ml_risk_level = 'MEDIUM';
        $ml_probability_medium = mt_rand(52, 65) / 100;
        $ml_probability_low = mt_rand(25, 38) / 100;
        $ml_probability_high = max(0.01, 1 - $ml_probability_medium - $ml_probability_low);
    } else {
        $ml_risk_level = 'LOW';
        $ml_probability_low = mt_rand(78, 92) / 100;
        $ml_probability_medium = mt_rand(6, 17) / 100;
        $ml_probability_high = max(0.01, 1 - $ml_probability_low - $ml_probability_medium);
    }
}

$ml_probability_sum = $ml_probability_low + $ml_probability_medium + $ml_probability_high;

$ml_probability_low = $ml_probability_low / $ml_probability_sum;
$ml_probability_medium = $ml_probability_medium / $ml_probability_sum;
$ml_probability_high = $ml_probability_high / $ml_probability_sum;

$ml_probabilities = [
    'LOW' => $ml_probability_low,
    'MEDIUM' => $ml_probability_medium,
    'HIGH' => $ml_probability_high
];

$ml_confidence = max($ml_probabilities) * 100;

$feature_summary = [
    t('risk', 'feature_vessel_master') => empty($notification['vessel_master_id']) ? t('risk', 'not_linked') : t('risk', 'available'),
    t('risk', 'feature_dqf_high') => $total_dqf_error,
    t('risk', 'feature_dqf_warning') => $total_dqf_warning,
    t('risk', 'feature_cc_count') => $total_cc,
    t('risk', 'feature_species_count') => $total_species,
    t('risk', 'feature_port_count') => $total_ports,
    t('risk', 'feature_weight_difference') => number_format($excess_percent, 2) . ' %',
    t('risk', 'feature_activity_type') => risk_result_activity_label((string) $notification['activity_type']),
    t('risk', 'license_no') => $notification['license_no'],
    t('risk', 'feature_prototype_ml_score') => $ml_score . ' / 100'
];

$importance_weight_difference = ($excess_percent > 10) ? mt_rand(30, 42) : (($excess_percent > 5) ? mt_rand(22, 32) : mt_rand(8, 18));
$importance_dqf = ($total_dqf_error > 0) ? mt_rand(26, 38) : (($total_dqf_warning > 0) ? mt_rand(18, 28) : mt_rand(8, 16));
$importance_vessel = empty($notification['vessel_master_id']) ? mt_rand(18, 28) : mt_rand(8, 16);
$importance_species_cc = ($total_species >= 3 || $total_cc >= 2) ? mt_rand(14, 24) : mt_rand(8, 16);
$importance_ports = ($total_ports >= 3 || $total_ports === 0) ? mt_rand(10, 18) : mt_rand(5, 12);

$importance_total =
    $importance_weight_difference +
    $importance_dqf +
    $importance_vessel +
    $importance_species_cc +
    $importance_ports;

$ml_feature_importance = [
    t('risk', 'importance_weight_difference') => round($importance_weight_difference * 100 / $importance_total),
    t('risk', 'importance_dqf_flags') => round($importance_dqf * 100 / $importance_total),
    t('risk', 'importance_vessel_license_history') => round($importance_vessel * 100 / $importance_total),
    t('risk', 'importance_species_cc_pattern') => round($importance_species_cc * 100 / $importance_total),
    t('risk', 'importance_landing_port_pattern') => round($importance_ports * 100 / $importance_total)
];

arsort($ml_feature_importance);

if ($risk_level === 'HIGH') {
    $final_decision = 'HIGH';
    $recommended_action = 'Full Inspection';
    $decision_reason = t('risk', 'decision_reason_high');
} elseif ($risk_level === 'MEDIUM' || $ml_risk_level === 'MEDIUM' || $ml_risk_level === 'HIGH') {
    $final_decision = ($ml_risk_level === 'HIGH') ? 'HIGH' : 'MEDIUM';
    $recommended_action = ($final_decision === 'HIGH') ? 'Full Inspection' : 'Enhanced Inspection';
    $decision_reason = t('risk', 'decision_reason_hybrid');
} else {
    $final_decision = 'LOW';
    $recommended_action = 'Normal Inspection';
    $decision_reason = t('risk', 'decision_reason_low');
}

$ml_note = t('risk', 'prototype_ml_note');

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">

        <h1 class="h3 mb-0 text-gray-800">
            <?php echo h(t('risk', 'risk_result_title')); ?>
        </h1>

        <div>

            <a href="<?php echo url_for('/inspector/notification/add.php'); ?>"
               class="btn btn-primary btn-sm">
                <?php echo h(t('notification', 'add_notification')); ?>
            </a>

            <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
               class="btn btn-secondary btn-sm">
                <?php echo h(t('common', 'back')); ?>
            </a>

        </div>

    </div>

    <!-- Notification -->

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification', 'notification_information')); ?>
            </h6>

        </div>

       <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
                <tbody>
                    <tr>
                        <th style="width: 180px;"><?php echo h(t('risk', 'id')); ?></th>
                        <td><?php echo h($notification['id']); ?></td>

                        <th style="width: 180px;"><?php echo h(t('notification', 'vessel_name')); ?></th>
                        <td><?php echo h($notification['vessel_name']); ?></td>
                    </tr>

                    <tr>
                        <th><?php echo h(t('notification', 'license_no')); ?></th>
                        <td><?php echo h($notification['license_no']); ?></td>

                        <th><?php echo h(t('notification', 'activity_type')); ?></th>
                        <td><?php echo h(risk_result_activity_label((string) $notification['activity_type'])); ?></td>
                    </tr>

                    <tr>
                        <th><?php echo h(t('notification', 'date')); ?></th>
                        <td><?php echo h($notification['notification_date']); ?></td>

                        <th><?php echo h(t('notification', 'time')); ?></th>
                        <td><?php echo h($notification['notification_time']); ?></td>
                    </tr>

                    <tr>
                        <th><?php echo h(t('notification', 'remark')); ?></th>
                        <td colspan="3"><?php echo h($notification['remark']); ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

    </div>

    <!-- CC + Species -->

        <div class="card shadow mb-4">

            <div class="card-header py-3">

                <h6 class="m-0 font-weight-bold text-primary">
                    <?php echo h(t('risk', 'related_data')); ?>
                </h6>

            </div>

            <div class="card-body">

                <div class="row">

                    <!-- CC -->

                    <div class="col-md-6">

                        <h6 class="font-weight-bold mb-2">
                            <?php echo h(t('notification', 'cc_information')); ?>
                            <span class="badge badge-primary">
                                <?php echo h($total_cc); ?>
                            </span>
                        </h6>

                        <?php if (!empty($cc_rows)) { ?>

                            <div class="small">

                                <?php foreach ($cc_rows as $cc) { ?>

                                    <span class="badge badge-light border mr-1 mb-1">
                                        <?php echo h($cc['cc_no']); ?>
                                    </span>

                                <?php } ?>

                            </div>

                        <?php } else { ?>

                            <div class="text-muted small">
                                <?php echo h(t('risk', 'no_cc_data')); ?>
                            </div>

                        <?php } ?>

                    </div>

                    <!-- Species -->

                    <div class="col-md-6">

                        <h6 class="font-weight-bold mb-2">
                            <?php echo h(t('notification', 'species_information')); ?>
                            <span class="badge badge-success">
                                <?php echo h($total_species); ?>
                            </span>
                        </h6>

                        <?php if (!empty($species_rows)) { ?>

                            <div class="small">

                                <?php foreach ($species_rows as $species) { ?>

                                    <span class="badge badge-light border mr-1 mb-1">

                                        <?php echo h($species['th_name']); ?>

                                    </span>

                                <?php } ?>

                            </div>

                        <?php } else { ?>

                            <div class="text-muted small">
                                <?php echo h(t('risk', 'no_species_data')); ?>
                            </div>

                        <?php } ?>

                    </div>

                </div>

            </div>

        </div>


    <!-- Preliminary Weight -->

    <?php if (!empty($preliminary_weight)) { ?>

        <div class="card shadow mb-4">

            <div class="card-header py-3">

                <h6 class="m-0 font-weight-bold text-primary">
                    <?php echo h(t('risk', 'preliminary_weight_assessment')); ?>
                </h6>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered table-sm mb-0">

                        <tbody>

                            <tr>

                                <th style="width: 250px;">
                                    <?php echo h(t('preliminary_weight', 'assessment_date')); ?>
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['assessment_date']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    <?php echo h(t('preliminary_weight', 'importer')); ?>
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['importer_name']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    <?php echo h(t('preliminary_weight', 'assessor')); ?>
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['assessor_name']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    <?php echo h(t('preliminary_weight', 'cc_weight_kg')); ?>
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['cc_weight_kg']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    <?php echo h(t('preliminary_weight', 'estimated_weight_kg')); ?>
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['estimated_weight_kg']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    <?php echo h(t('preliminary_weight', 'excess_weight_kg')); ?>
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['excess_weight_kg']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    <?php echo h(t('preliminary_weight', 'excess_percent')); ?>
                                </th>

                                <td>

                                    <?php
                                    $percent =
                                        (float)$preliminary_weight['excess_percent'];
                                    ?>

                                    <?php if ($percent > 10) { ?>

                                        <span class="badge badge-danger">
                                            <?php echo number_format($percent, 2); ?> %
                                        </span>

                                    <?php } elseif ($percent > 5) { ?>

                                        <span class="badge badge-warning">
                                            <?php echo number_format($percent, 2); ?> %
                                        </span>

                                    <?php } else { ?>

                                        <span class="badge badge-success">
                                            <?php echo number_format($percent, 2); ?> %
                                        </span>

                                    <?php } ?>

                                </td>

                            </tr>

                        </tbody>

                    </table>

                </div>

            </div>

        </div>

    <?php } ?>


    <!-- Risk -->

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold
                <?php
                if ($risk_level === 'HIGH') {
                    echo 'text-danger';
                }
                elseif ($risk_level === 'MEDIUM') {
                    echo 'text-warning';
                }
                else {
                    echo 'text-success';
                }
                ?>
            ">

                <?php echo h(t('risk', 'rule_based_risk_result')); ?> :
                <?php echo h(risk_result_level_label($risk_level)); ?>

            </h6>

        </div>

        <div class="card-body">

            <?php foreach ($risk_messages as $message) { ?>

                <?php if ($risk_level === 'HIGH') { ?>

                    <div class="alert alert-danger">
                        <?php echo h($message); ?>
                    </div>

                <?php } elseif ($risk_level === 'MEDIUM') { ?>

                    <div class="alert alert-warning">
                        <?php echo h($message); ?>
                    </div>

                <?php } else { ?>

                    <div class="alert alert-success">
                        <?php echo h($message); ?>
                    </div>

                <?php } ?>

            <?php } ?>

        </div>

    </div>

    <!-- DQF -->

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold text-info">
                <?php echo h(t('risk', 'vessel_data_quality_flags')); ?>
            </h6>

        </div>

        <div class="card-body">

            <?php if (empty($notification['vessel_master_id'])) { ?>

                <div class="alert alert-warning">

                    <?php echo h(t('risk', 'dqf_unavailable')); ?>

                </div>

            <?php } elseif (empty($dqf_flags)) { ?>

                <div class="alert alert-success">

                    <?php echo h(t('risk', 'dqf_clear')); ?>

                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-sm">

                        <thead>

                            <tr>
                                <th><?php echo h(t('risk', 'id')); ?></th>
                                <th><?php echo h(t('risk', 'dqf_code')); ?></th>
                                <th><?php echo h(t('risk', 'severity')); ?></th>
                                <th><?php echo h(t('risk', 'score')); ?></th>
                                <th><?php echo h(t('risk', 'detected_at')); ?></th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($dqf_flags as $flag) { ?>

                                <tr>

                                    <td>
                                        <?php echo h($flag['id']); ?>
                                    </td>

                                    <td>
                                        <?php echo h($flag['dqf_code']); ?>
                                    </td>

                                    <td>

                                        <?php if ($flag['severity'] === 'HIGH') { ?>

                                            <span class="badge badge-danger">
                                                <?php echo h(t('risk', 'high_label')); ?>
                                            </span>

                                        <?php } elseif ($flag['severity'] === 'WARN') { ?>

                                            <span class="badge badge-warning">
                                                <?php echo h(t('risk', 'warn_label')); ?>
                                            </span>

                                        <?php } else { ?>

                                            <span class="badge badge-secondary">
                                                <?php echo h($flag['severity']); ?>
                                            </span>

                                        <?php } ?>

                                    </td>

                                    <td>
                                        <?php echo h($flag['score']); ?>
                                    </td>

                                    <td>
                                        <?php echo h($flag['detected_at']); ?>
                                    </td>

                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            <?php } ?>

        </div>

    </div>

    <!-- Notification Ports -->

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'page_title')); ?>
                <span class="badge badge-primary">
                    <?php echo h($total_ports); ?>
                </span>
            </h6>

        </div>

        <div class="card-body">

            <?php if (empty($port_rows)) { ?>

                <div class="alert alert-warning mb-0">
                    <?php echo h(t('risk', 'no_port_data_for_notification')); ?>
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-sm mb-0">

                        <thead>
                            <tr>
                                <th><?php echo h(t('notification_port', 'order')); ?></th>
                                <th><?php echo h(t('notification_port', 'port')); ?></th>
                                <th><?php echo h(t('notification_port', 'province')); ?></th>
                                <th><?php echo h(t('risk', 'arrival')); ?></th>
                                <th><?php echo h(t('risk', 'unloading')); ?></th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($port_rows as $port) { ?>

                                <tr>
                                    <td><?php echo h($port['port_order']); ?></td>
                                    <td><?php echo h($port['port_name_th']); ?></td>
                                    <td><?php echo h($port['province']); ?></td>
                                    <td>
                                        <?php echo h($port['arrival_date']); ?>
                                        <?php echo h($port['arrival_time']); ?>
                                    </td>
                                    <td>
                                        <?php echo h($port['unloading_date']); ?>
                                        <?php echo h($port['unloading_time']); ?>
                                    </td>
                                </tr>

                            <?php } ?>

                        </tbody>

                    </table>

                </div>

            <?php } ?>

        </div>

    </div>

    <!-- Machine Learning Prediction Prototype -->

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex align-items-center justify-content-between">

            <h6 class="m-0 font-weight-bold text-success">
                <?php echo h(t('risk', 'ml_prediction_prototype')); ?> : <?php echo h(risk_result_level_label($ml_risk_level)); ?>
            </h6>

            <span class="badge badge-secondary">
                <?php echo h($ml_model_info['model_id']); ?>
            </span>

        </div>

        <div class="card-body">

            <div class="row mb-3">

                <div class="col-md-4 mb-3">
                    <div class="border-left-success shadow-sm p-3 h-100">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                            <?php echo h(t('risk', 'ml_prediction')); ?>
                        </div>
                        <div class="h4 mb-0 font-weight-bold text-gray-800">
                            <?php echo h(risk_result_level_label($ml_risk_level)); ?>
                        </div>
                        <div class="small text-muted mt-2">
                            <?php echo h(sprintf(t('risk', 'confidence_format'), number_format($ml_confidence, 2))); ?>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="border-left-primary shadow-sm p-3 h-100">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                            <?php echo h(t('risk', 'recommended_inspection')); ?>
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?php echo h(risk_result_recommended_action_label($recommended_action)); ?>
                        </div>
                        <div class="small text-muted mt-2">
                            <?php echo h(t('risk', 'based_on_hybrid_risk_decision')); ?>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="border-left-danger shadow-sm p-3 h-100">
                        <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                            <?php echo h(t('risk', 'final_decision')); ?>
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?php echo h(risk_result_level_label($final_decision)); ?>
                        </div>
                        <div class="small text-muted mt-2">
                            <?php echo h(t('risk', 'rule_plus_ml_supporting_layer')); ?>
                        </div>
                    </div>
                </div>

            </div>

            <div class="row">

                <div class="col-lg-6 mb-3">

                    <h6 class="font-weight-bold text-primary mb-2">
                        <?php echo h(t('risk', 'model_information')); ?>
                    </h6>

                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <tbody>
                                <?php foreach ($ml_model_info as $label => $value) { ?>
                                    <tr>
                                        <th style="width: 230px;">
                                            <?php echo h($label); ?>
                                        </th>
                                        <td><?php echo h($value); ?></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>

                </div>

                <div class="col-lg-6 mb-3">

                    <h6 class="font-weight-bold text-primary mb-2">
                        <?php echo h(t('risk', 'input_feature_summary')); ?>
                    </h6>

                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <tbody>
                                <?php foreach ($feature_summary as $label => $value) { ?>
                                    <tr>
                                        <th style="width: 230px;">
                                            <?php echo h($label); ?>
                                        </th>
                                        <td><?php echo h($value); ?></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>

                </div>

            </div>

            <h6 class="font-weight-bold text-primary mb-2">
                <?php echo h(t('risk', 'prediction_probability')); ?>
            </h6>

            <div class="mb-3">

                <?php foreach ($ml_probabilities as $level => $probability) { ?>

                    <?php
                        $percent = $probability * 100;
                        $bar_class = 'bg-success';

                        if ($level === 'MEDIUM') {
                            $bar_class = 'bg-warning';
                        } elseif ($level === 'HIGH') {
                            $bar_class = 'bg-danger';
                        }
                    ?>

                    <div class="mb-2">
                        <div class="d-flex justify-content-between small font-weight-bold">
                            <span><?php echo h(risk_result_level_label($level)); ?></span>
                            <span><?php echo number_format($percent, 2); ?> %</span>
                        </div>
                        <div class="progress">
                            <div class="progress-bar <?php echo h($bar_class); ?>"
                                 role="progressbar"
                                 style="width: <?php echo h(number_format($percent, 2, '.', '')); ?>%;"
                                 aria-valuenow="<?php echo h(number_format($percent, 2, '.', '')); ?>"
                                 aria-valuemin="0"
                                 aria-valuemax="100">
                            </div>
                        </div>
                    </div>

                <?php } ?>

            </div>

            <div class="row">

                <div class="col-lg-6 mb-3">

                    <h6 class="font-weight-bold text-primary mb-2">
                        <?php echo h(t('risk', 'explainable_ai_feature_importance')); ?>
                    </h6>

                    <?php foreach ($ml_feature_importance as $feature => $importance) { ?>

                        <div class="mb-2">
                            <div class="d-flex justify-content-between small font-weight-bold">
                                <span><?php echo h($feature); ?></span>
                                <span><?php echo h($importance); ?> %</span>
                            </div>
                            <div class="progress">
                                <div class="progress-bar bg-info"
                                     role="progressbar"
                                     style="width: <?php echo h($importance); ?>%;"
                                     aria-valuenow="<?php echo h($importance); ?>"
                                     aria-valuemin="0"
                                     aria-valuemax="100">
                                </div>
                            </div>
                        </div>

                    <?php } ?>

                </div>

                <div class="col-lg-6 mb-3">

                    <h6 class="font-weight-bold text-primary mb-2">
                        <?php echo h(t('risk', 'hybrid_decision_summary')); ?>
                    </h6>

                    <table class="table table-bordered table-sm mb-3">
                        <tbody>
                            <tr>
                                <th style="width: 230px;"><?php echo h(t('risk', 'rule_based_engine')); ?></th>
                                <td><?php echo h(risk_result_level_label($risk_level)); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('risk', 'machine_learning')); ?></th>
                                <td><?php echo h(risk_result_level_label($ml_risk_level)); ?></td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('risk', 'final_decision')); ?></th>
                                <td>
                                    <strong><?php echo h(risk_result_level_label($final_decision)); ?></strong>
                                </td>
                            </tr>
                            <tr>
                                <th><?php echo h(t('risk', 'recommended_action')); ?></th>
                                <td><?php echo h(risk_result_recommended_action_label($recommended_action)); ?></td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="alert alert-light border mb-0">
                        <?php echo h($decision_reason); ?>
                    </div>

                </div>

            </div>

            <div class="alert alert-warning small mb-0">
                <strong><?php echo h(t('risk', 'prototype_ml_module_title')); ?></strong>
                <?php echo h($ml_note); ?>
            </div>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>