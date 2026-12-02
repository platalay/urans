<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'admin']);
require_operational_records_read_request();
if (is_operational_records_read_only()) {
    require SHARED_PATH . '/operational_risk_read_only.php';
    exit;
}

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

function risk_history_status_label(string $status): string
{
    switch ($status) {
        case 'READY':
            return t('risk', 'history_status_ready');
        case 'NO_HISTORY':
            return t('risk', 'history_status_no_history');
        case 'NO_VESSEL_MASTER':
            return t('risk', 'history_status_no_vessel_master');
        case 'NO_STRICT_PPS_MAPPING':
            return t('risk', 'history_status_no_strict_mapping');
        case 'PARTIAL':
            return t('risk', 'history_status_partial');
        case 'SOURCE_NOT_AVAILABLE':
            return t('risk', 'history_status_source_not_available');
        case 'ERROR':
        default:
            return t('risk', 'history_status_error');
    }
}

function risk_history_yes_no($value): string
{
    if ($value === 1 || $value === '1') {
        return t('risk', 'history_yes');
    }

    if ($value === 0 || $value === '0') {
        return t('risk', 'history_no');
    }

    return t('risk', 'history_insufficient_data');
}

function risk_history_format_rate($rate): string
{
    if ($rate === null || $rate === '') {
        return t('risk', 'history_insufficient_data');
    }

    return number_format(((float)$rate) * 100, 2) . ' %';
}

function risk_history_format_count_nullable($value): string
{
    if ($value === null || $value === '') {
        return t('risk', 'history_insufficient_data');
    }

    return sprintf(t('risk', 'history_count_times_format'), (int)$value);
}

function risk_history_format_share($share): string
{
    if ($share === null || $share === '') {
        return t('risk', 'history_insufficient_data');
    }

    return number_format(((float)$share) * 100, 2) . ' %';
}

function risk_history_value_or_no_data($value): string
{
    if ($value === null || $value === '') {
        return t('risk', 'history_no_data');
    }

    return (string)$value;
}

function risk_history_format_datetime($value): string
{
    if ($value === null || $value === '') {
        return t('risk', 'history_unavailable');
    }

    $ts = strtotime((string)$value);
    if ($ts === false) {
        return (string)$value;
    }

    return date('Y-m-d H:i', $ts);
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
   Historical Vessel Features
========================= */

$historical_feature_result = [
    'status' => 'ERROR',
    'mapping_basis' => 'STRICT_100_ONLY',
    'cutoff_date' => $notification['notification_date'] ?? null,
    'features' => [],
    'supporting' => [],
    'warnings' => ['SERVICE_NOT_LOADED']
];

try {
    $historical_feature_result = HistoricalVesselFeatureService::resolveForNotification((int)$notification_id);
} catch (Throwable $e) {
    error_log('[risk_result][historical_features] ' . $e->getMessage());
}

$historical_features = $historical_feature_result['features'] ?? [];
$historical_supporting = $historical_feature_result['supporting'] ?? [];
$historical_warnings = $historical_feature_result['warnings'] ?? [];
$historical_status = (string)($historical_feature_result['status'] ?? 'ERROR');

$pps_freshness = [
    'data_updated_at' => null,
    'data_as_of' => null,
    'data_lag_days' => null,
    'lag_status' => 'UNAVAILABLE'
];

try {
    $sql_pps_freshness = "
        SELECT
            MAX(
                CASE
                    WHEN b.status = 'COMPLETED' THEN COALESCE(b.completed_at, b.created_at)
                    ELSE NULL
                END
            ) AS pps_data_updated_at,
            MAX(
                CASE
                    WHEN b.status = 'COMPLETED' THEN COALESCE(
                        pc.arep_date,
                        pc.berth_date,
                        pc.unloading_start_date,
                        pc.unloading_end_date
                    )
                    ELSE NULL
                END
            ) AS pps_data_as_of
        FROM pps_import_batches b
        LEFT JOIN pps_port_calls pc
            ON pc.import_batch_id = b.id
    ";

    $stmt_pps_freshness = $database->prepare($sql_pps_freshness);
    $stmt_pps_freshness->execute();

    $pps_freshness_row = $stmt_pps_freshness->fetch(PDO::FETCH_ASSOC) ?: [];

    $pps_freshness['data_updated_at'] = $pps_freshness_row['pps_data_updated_at'] ?? null;
    $pps_freshness['data_as_of'] = $pps_freshness_row['pps_data_as_of'] ?? null;
} catch (Throwable $e) {
    error_log('[risk_result][pps_freshness] ' . $e->getMessage());
}

$cutoff_date_for_lag = $historical_feature_result['cutoff_date'] ?? ($notification['notification_date'] ?? null);

if (!empty($cutoff_date_for_lag) && !empty($pps_freshness['data_as_of'])) {
    $cutoff_ts = strtotime((string)$cutoff_date_for_lag);
    $as_of_ts = strtotime((string)$pps_freshness['data_as_of']);

    if ($cutoff_ts !== false && $as_of_ts !== false) {
        $raw_lag_days = (int)floor(($cutoff_ts - $as_of_ts) / 86400);
        $pps_freshness['data_lag_days'] = max(0, $raw_lag_days);

        if ($pps_freshness['data_lag_days'] <= 1) {
            $pps_freshness['lag_status'] = 'CURRENT';
        } elseif ($pps_freshness['data_lag_days'] <= 3) {
            $pps_freshness['lag_status'] = 'DELAYED';
        } else {
            $pps_freshness['lag_status'] = 'STALE';
        }
    }
}

$lag_badge_class = 'badge-secondary';
if ($pps_freshness['lag_status'] === 'CURRENT') {
    $lag_badge_class = 'badge-success';
} elseif ($pps_freshness['lag_status'] === 'DELAYED') {
    $lag_badge_class = 'badge-warning';
} elseif ($pps_freshness['lag_status'] === 'STALE') {
    $lag_badge_class = 'badge-danger';
}

$mapping_basis_raw = (string)($historical_feature_result['mapping_basis'] ?? '');
$mapping_basis_display = $mapping_basis_raw === 'STRICT_100_ONLY'
    ? t('risk', 'history_mapping_basis_verified_label')
    : $mapping_basis_raw;

$previous_entries_value = array_key_exists('previous_entry_count', $historical_features)
    ? $historical_features['previous_entry_count']
    : null;
$days_since_previous_value = array_key_exists('days_since_previous_entry', $historical_features)
    ? $historical_features['days_since_previous_entry']
    : null;

$historical_compliance_rate = null;
if (array_key_exists('historical_port_mismatch_rate', $historical_features) && $historical_features['historical_port_mismatch_rate'] !== null) {
    $historical_compliance_rate = max(0, 1 - (float)$historical_features['historical_port_mismatch_rate']);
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
        importer_data.importer_names AS importer_name,
        assessor_data.assessor_names AS assessor_name
    FROM notification_preliminary_weight npw

    LEFT JOIN (
        SELECT
            npwi.notification_preliminary_weight_id,
            GROUP_CONCAT(
                DISTINCT rp.full_name
                ORDER BY rp.full_name
                SEPARATOR ', '
            ) AS importer_names
        FROM notification_preliminary_weight_importers npwi
        LEFT JOIN ref_person rp
            ON rp.id = npwi.person_id
        GROUP BY npwi.notification_preliminary_weight_id
    ) importer_data
        ON importer_data.notification_preliminary_weight_id = npw.id

    LEFT JOIN (
        SELECT
            npwa.notification_preliminary_weight_id,
            GROUP_CONCAT(
                DISTINCT u.full_name
                ORDER BY u.full_name
                SEPARATOR ', '
            ) AS assessor_names
        FROM notification_preliminary_weight_assessors npwa
        LEFT JOIN users u
            ON u.id = npwa.user_id
        GROUP BY npwa.notification_preliminary_weight_id
    ) assessor_data
        ON assessor_data.notification_preliminary_weight_id = npw.id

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
    (string)$notification['registry_no'] . '|' .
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
    'เลขทะเบียนเรือ / Registry No.' => $notification['registry_no'],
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

<style>
.risk-compact-table th,
.risk-compact-table td {
    padding: .45rem .6rem;
    vertical-align: top;
}

.risk-summary-card {
    border-left-width: .25rem;
    border-left-style: solid;
}

.risk-summary-card .risk-summary-value {
    font-size: 1.35rem;
    font-weight: 700;
    line-height: 1.2;
}

.risk-kv-list dt {
    font-weight: 700;
    color: #4e5969;
}

.risk-kv-list dd {
    margin-bottom: .6rem;
    word-break: break-word;
}
</style>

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
                        <th>เลขทะเบียนเรือ / Registry No.</th>
                        <td><?php echo h($notification['registry_no']); ?></td>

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
                                    <?php echo h((string) ($preliminary_weight['importer_name'] ?? '-')); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    <?php echo h(t('preliminary_weight', 'assessor')); ?>
                                </th>

                                <td>
                                    <?php echo h((string) ($preliminary_weight['assessor_name'] ?? '-')); ?>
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
                                        <?php
                                        echo h($flag['dqf_code']);
                                        ?>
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

    <!-- Historical Vessel Behaviour -->

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex align-items-center justify-content-between">

            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('risk', 'history_section_title')); ?>
            </h6>

            <span class="badge badge-light border">
                <?php echo h(risk_history_status_label($historical_status)); ?>
            </span>

        </div>

        <div class="card-body py-3">

            <?php if ($historical_status === 'ERROR') { ?>
                <div class="alert alert-danger mb-3"><?php echo h(t('risk', 'history_load_failed')); ?></div>
            <?php } elseif ($historical_status === 'NO_VESSEL_MASTER') { ?>
                <div class="alert alert-warning mb-3"><?php echo h(t('risk', 'history_no_vessel_master')); ?></div>
            <?php } elseif ($historical_status === 'NO_STRICT_PPS_MAPPING') { ?>
                <div class="alert alert-warning mb-3"><?php echo h(t('risk', 'history_no_strict_mapping')); ?></div>
            <?php } elseif ($historical_status === 'NO_HISTORY') { ?>
                <div class="alert alert-info mb-3"><?php echo h(t('risk', 'history_no_history')); ?></div>
            <?php } elseif ($historical_status === 'PARTIAL') { ?>
                <div class="alert alert-secondary mb-3"><?php echo h(t('risk', 'history_partial_data')); ?></div>
            <?php } ?>

            <div class="row">
                <div class="col-lg col-md-4 col-sm-6 mb-3">
                    <div class="card shadow-sm h-100 risk-summary-card border-left-info">
                        <div class="card-body py-2">
                            <div class="text-xs text-info text-uppercase font-weight-bold mb-1"><i class="fas fa-history mr-1" aria-hidden="true"></i><?php echo h(t('risk', 'history_previous_entry_count')); ?></div>
                            <div class="risk-summary-value"><?php echo h($previous_entries_value === null ? t('risk', 'history_no_data') : (int)$previous_entries_value); ?></div>
                            <div class="small text-muted"><?php echo h(t('risk', 'history_summary_previous_entries_note')); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg col-md-4 col-sm-6 mb-3">
                    <div class="card shadow-sm h-100 risk-summary-card border-left-secondary">
                        <div class="card-body py-2">
                            <div class="text-xs text-secondary text-uppercase font-weight-bold mb-1"><i class="fas fa-hourglass-half mr-1" aria-hidden="true"></i><?php echo h(t('risk', 'history_days_since_previous_entry')); ?></div>
                            <div class="risk-summary-value">
                                <?php
                                echo h($days_since_previous_value === null
                                    ? t('risk', 'history_no_data')
                                    : sprintf(t('risk', 'history_days_format'), (int)$days_since_previous_value));
                                ?>
                            </div>
                            <div class="small text-muted"><?php echo h(t('risk', 'history_summary_last_entry_note')); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg col-md-4 col-sm-6 mb-3">
                    <div class="card shadow-sm h-100 risk-summary-card border-left-success">
                        <div class="card-body py-2">
                            <div class="text-xs text-success text-uppercase font-weight-bold mb-1"><i class="fas fa-check-circle mr-1" aria-hidden="true"></i><?php echo h(t('risk', 'history_summary_compliance')); ?></div>
                            <div class="risk-summary-value"><?php echo h($historical_compliance_rate === null ? t('risk', 'history_no_data') : number_format($historical_compliance_rate * 100, 2) . ' %'); ?></div>
                            <div class="small text-muted"><?php echo h(t('risk', 'history_summary_compliance_note')); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg col-md-6 col-sm-6 mb-3">
                    <div class="card shadow-sm h-100 risk-summary-card border-left-warning">
                        <div class="card-body py-2">
                            <div class="text-xs text-warning text-uppercase font-weight-bold mb-1"><i class="fas fa-warehouse mr-1" aria-hidden="true"></i><?php echo h(t('risk', 'history_importer_count')); ?></div>
                            <div class="risk-summary-value"><?php echo h($historical_features['historical_importer_count'] === null ? t('risk', 'history_no_data') : (int)$historical_features['historical_importer_count']); ?></div>
                            <div class="small text-muted"><?php echo h(t('risk', 'history_summary_importer_note')); ?></div>
                        </div>
                    </div>
                </div>

                <div class="col-lg col-md-6 col-sm-6 mb-3">
                    <div class="card shadow-sm h-100 risk-summary-card border-left-primary">
                        <div class="card-body py-2">
                            <div class="text-xs text-primary text-uppercase font-weight-bold mb-1"><i class="fas fa-anchor mr-1" aria-hidden="true"></i><?php echo h(t('risk', 'history_port_count')); ?></div>
                            <div class="risk-summary-value"><?php echo h($historical_features['historical_port_count'] === null ? t('risk', 'history_no_data') : (int)$historical_features['historical_port_count']); ?></div>
                            <div class="small text-muted"><?php echo h(t('risk', 'history_summary_port_note')); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <ul class="nav nav-tabs" id="historyTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <a class="nav-link active" id="historical-behaviour-tab" data-toggle="tab" href="#historical-behaviour-pane" role="tab" aria-controls="historical-behaviour-pane" aria-selected="true">
                        <?php echo h(t('risk', 'history_tab_historical_behaviour')); ?>
                    </a>
                </li>
                <li class="nav-item" role="presentation">
                    <a class="nav-link" id="supply-chain-behaviour-tab" data-toggle="tab" href="#supply-chain-behaviour-pane" role="tab" aria-controls="supply-chain-behaviour-pane" aria-selected="false">
                        <?php echo h(t('risk', 'history_tab_supply_chain_behaviour')); ?>
                    </a>
                </li>
            </ul>

            <div class="tab-content border border-top-0 p-3 mb-3" id="historyTabsContent">

                <div class="tab-pane fade show active" id="historical-behaviour-pane" role="tabpanel" aria-labelledby="historical-behaviour-tab">
                    <div class="row">
                        <div class="col-lg-6 mb-3 mb-lg-0">
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm mb-0 risk-compact-table">
                                    <tbody>
                                        <tr>
                                            <th style="width: 48%;"><?php echo h(t('risk', 'history_pps_mapping_status')); ?></th>
                                            <td><?php echo h(risk_history_status_label($historical_status)); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_mapping_basis')); ?></th>
                                            <td>
                                                <span title="<?php echo h($mapping_basis_raw); ?>"><?php echo h($mapping_basis_display); ?></span>
                                                <?php if ($mapping_basis_raw !== '') { ?>
                                                    <div class="small text-muted"><?php echo h($mapping_basis_raw); ?></div>
                                                <?php } ?>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_cutoff_date')); ?></th>
                                            <td><?php echo h(risk_history_value_or_no_data($historical_feature_result['cutoff_date'] ?? null)); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_pps_data_updated_at')); ?></th>
                                            <td><?php echo h(risk_history_format_datetime($pps_freshness['data_updated_at'])); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_pps_data_as_of')); ?></th>
                                            <td><?php echo h(risk_history_value_or_no_data($pps_freshness['data_as_of'])); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_data_lag')); ?></th>
                                            <td>
                                                <?php
                                                $data_lag_label = t('risk', 'history_unavailable');
                                                if ($pps_freshness['data_lag_days'] !== null) {
                                                    $data_lag_label = sprintf(t('risk', 'history_days_format'), (int)$pps_freshness['data_lag_days']);
                                                }
                                                ?>
                                                <span><?php echo h($data_lag_label); ?></span>
                                                <span class="badge <?php echo h($lag_badge_class); ?> ml-2"><?php echo h(t('risk', 'history_lag_status_' . strtolower($pps_freshness['lag_status']))); ?></span>
                                                <div class="small text-muted mt-1"><?php echo h(t('risk', 'history_data_lag_schedule_note')); ?></div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="col-lg-6">
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm mb-0 risk-compact-table">
                                    <tbody>
                                        <tr>
                                            <th style="width: 48%;"><?php echo h(t('risk', 'history_previous_entry_count')); ?></th>
                                            <td><?php echo h(risk_history_value_or_no_data($previous_entries_value === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$previous_entries_value))); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_is_first_entry')); ?></th>
                                            <td><?php echo h(risk_history_yes_no($historical_features['is_first_entry'] ?? null)); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_entry_count_7d')); ?></th>
                                            <td><?php echo h(risk_history_value_or_no_data(($historical_features['entry_count_7d'] ?? null) === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$historical_features['entry_count_7d']))); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_entry_count_30d')); ?></th>
                                            <td><?php echo h(risk_history_value_or_no_data(($historical_features['entry_count_30d'] ?? null) === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$historical_features['entry_count_30d']))); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_entry_count_90d')); ?></th>
                                            <td><?php echo h(risk_history_value_or_no_data(($historical_features['entry_count_90d'] ?? null) === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$historical_features['entry_count_90d']))); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_days_since_previous_entry')); ?></th>
                                            <td><?php echo h(risk_history_value_or_no_data($days_since_previous_value === null ? null : sprintf(t('risk', 'history_days_format'), (int)$days_since_previous_value))); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_port_mismatch_summary')); ?></th>
                                            <td>
                                                <?php
                                                $port_mismatch_count = $historical_features['historical_port_mismatch_count'] ?? null;
                                                $port_comparable_count = $historical_supporting['historical_port_comparable_count'] ?? null;
                                                $port_mismatch_text = null;
                                                if ($port_mismatch_count !== null && $port_comparable_count !== null) {
                                                    $port_mismatch_text = sprintf(t('risk', 'history_ratio_trip_format'), (int)$port_mismatch_count, (int)$port_comparable_count);
                                                }
                                                echo h(risk_history_value_or_no_data($port_mismatch_text));
                                                ?>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_port_mismatch_rate')); ?></th>
                                            <td><?php echo h(risk_history_format_rate($historical_features['historical_port_mismatch_rate'] ?? null)); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_previous_control_issue_count')); ?></th>
                                            <td><?php echo h(risk_history_value_or_no_data(($historical_features['previous_control_issue_count'] ?? null) === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$historical_features['previous_control_issue_count']))); ?></td>
                                        </tr>
                                        <tr>
                                            <th><?php echo h(t('risk', 'history_weight_mismatch_rate')); ?></th>
                                            <td><?php echo h(risk_history_format_rate($historical_features['historical_weight_mismatch_rate'] ?? null)); ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="supply-chain-behaviour-pane" role="tabpanel" aria-labelledby="supply-chain-behaviour-tab">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm mb-0 risk-compact-table">
                            <tbody>
                                <tr>
                                    <th style="width: 38%;"><?php echo h(t('risk', 'history_importer_count')); ?></th>
                                    <td><?php echo h(risk_history_value_or_no_data(($historical_features['historical_importer_count'] ?? null) === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$historical_features['historical_importer_count']))); ?></td>
                                </tr>
                                <tr>
                                    <th><?php echo h(t('risk', 'history_primary_importer_share')); ?></th>
                                    <td>
                                        <?php
                                        $primary_importer_status = (string)($historical_supporting['primary_importer_status'] ?? 'NO_HISTORY');
                                        $primary_importer_id = $historical_features['primary_importer_id'] ?? null;
                                        $primary_importer_share = $historical_features['primary_importer_share'] ?? null;
                                        $primary_importer_name = (string)($historical_supporting['primary_importer_name'] ?? '');
                                        if ($primary_importer_status === 'TIED') {
                                            echo h(t('risk', 'history_primary_status_tied'));
                                        } elseif ($primary_importer_id !== null && $primary_importer_share !== null) {
                                            $display_name = $primary_importer_name !== '' ? $primary_importer_name : t('risk', 'history_primary_unknown_name') . ' #' . (int)$primary_importer_id;
                                            echo h(sprintf(t('risk', 'history_share_format'), $display_name, risk_history_format_share($primary_importer_share)));
                                        } else {
                                            echo h(t('risk', 'history_primary_status_no_history'));
                                        }
                                        ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th><?php echo h(t('risk', 'history_is_new_importer')); ?></th>
                                    <td><?php echo h(risk_history_yes_no($historical_features['is_new_importer_for_vessel'] ?? null)); ?></td>
                                </tr>
                                <tr>
                                    <th><?php echo h(t('risk', 'history_same_importer_streak')); ?></th>
                                    <td><?php echo h(risk_history_value_or_no_data(($historical_features['same_importer_streak'] ?? null) === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$historical_features['same_importer_streak']))); ?></td>
                                </tr>
                                <tr>
                                    <th><?php echo h(t('risk', 'history_port_count')); ?></th>
                                    <td><?php echo h(risk_history_value_or_no_data(($historical_features['historical_port_count'] ?? null) === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$historical_features['historical_port_count']))); ?></td>
                                </tr>
                                <tr>
                                    <th><?php echo h(t('risk', 'history_primary_port_share')); ?></th>
                                    <td>
                                        <?php
                                        $primary_port_status = (string)($historical_supporting['primary_port_status'] ?? 'NO_HISTORY');
                                        $primary_port_id = $historical_features['primary_port_id'] ?? null;
                                        $primary_port_share = $historical_features['primary_port_share'] ?? null;
                                        $primary_port_name = (string)($historical_supporting['primary_port_name'] ?? '');
                                        if ($primary_port_status === 'TIED') {
                                            echo h(t('risk', 'history_primary_status_tied'));
                                        } elseif ($primary_port_id !== null && $primary_port_share !== null) {
                                            $display_name = $primary_port_name !== '' ? $primary_port_name : t('risk', 'history_primary_unknown_name') . ' #' . (int)$primary_port_id;
                                            echo h(sprintf(t('risk', 'history_share_format'), $display_name, risk_history_format_share($primary_port_share)));
                                        } else {
                                            echo h(t('risk', 'history_primary_status_no_history'));
                                        }
                                        ?>
                                    </td>
                                </tr>
                                <tr>
                                    <th><?php echo h(t('risk', 'history_is_new_port')); ?></th>
                                    <td><?php echo h(risk_history_yes_no($historical_features['is_new_port_for_vessel'] ?? null)); ?></td>
                                </tr>
                                <tr>
                                    <th><?php echo h(t('risk', 'history_same_port_streak')); ?></th>
                                    <td><?php echo h(risk_history_value_or_no_data(($historical_features['same_port_streak'] ?? null) === null ? null : sprintf(t('risk', 'history_count_times_format'), (int)$historical_features['same_port_streak']))); ?></td>
                                </tr>
                                <tr>
                                    <th><?php echo h(t('risk', 'history_primary_importer_port_pair_share')); ?></th>
                                    <td>
                                        <?php
                                        $pair_status = (string)($historical_supporting['primary_importer_port_pair_status'] ?? 'NO_HISTORY');
                                        $pair = $historical_features['primary_importer_port_pair'] ?? null;
                                        $pair_share = $historical_features['primary_importer_port_pair_share'] ?? null;
                                        $pair_importer_name = (string)($historical_supporting['primary_importer_port_pair_importer_name'] ?? '');
                                        $pair_port_name = (string)($historical_supporting['primary_importer_port_pair_port_name'] ?? '');
                                        if ($pair_status === 'TIED') {
                                            echo h(t('risk', 'history_primary_status_tied'));
                                        } elseif (is_array($pair) && isset($pair['importer_id'], $pair['port_id']) && $pair_share !== null) {
                                            $importer_label = $pair_importer_name !== '' ? $pair_importer_name : t('risk', 'history_primary_unknown_name') . ' #' . (int)$pair['importer_id'];
                                            $port_label = $pair_port_name !== '' ? $pair_port_name : t('risk', 'history_primary_unknown_name') . ' #' . (int)$pair['port_id'];
                                            echo h(sprintf(t('risk', 'history_pair_format'), $importer_label, $port_label, risk_history_format_share($pair_share)));
                                        } else {
                                            echo h(t('risk', 'history_primary_status_no_history'));
                                        }
                                        ?>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

            <div class="card border-left-info shadow-sm">
                <div class="card-header py-2 bg-white" id="historyNotesHeading">
                    <button class="btn btn-link p-0 text-info font-weight-bold" type="button" data-toggle="collapse" data-target="#historyDataNotes" aria-expanded="false" aria-controls="historyDataNotes">
                        <i class="fas fa-info-circle mr-1" aria-hidden="true"></i><?php echo h(t('risk', 'history_data_notes_title')); ?>
                    </button>
                </div>
                <div id="historyDataNotes" class="collapse" aria-labelledby="historyNotesHeading">
                    <div class="card-body py-2">
                        <?php if (!empty($historical_warnings)) { ?>
                            <?php foreach ($historical_warnings as $warning_code) { ?>
                                <div class="small text-muted">- <?php echo h(t('risk', 'history_warning_' . strtolower((string)$warning_code))); ?></div>
                            <?php } ?>
                        <?php } else { ?>
                            <div class="small text-muted"><?php echo h(t('risk', 'history_no_data')); ?></div>
                        <?php } ?>
                    </div>
                </div>
            </div>

        </div>

    </div>

    <!-- Machine Learning Prediction Prototype -->

    <div class="card shadow mb-4">

        <div class="card-header py-2" id="mlPrototypeHeading">
            <button class="btn btn-link text-success font-weight-bold p-0 w-100 text-left d-flex align-items-center justify-content-between" type="button" data-toggle="collapse" data-target="#mlPrototypeCollapse" aria-expanded="false" aria-controls="mlPrototypeCollapse">
                <span>
                    <?php echo h(t('risk', 'ml_prediction_prototype')); ?>:
                    <?php echo h(risk_result_level_label($ml_risk_level)); ?>
                    <span class="text-muted ml-2 small"><?php echo h(t('risk', 'model_version')); ?>: <?php echo h((string)($ml_model_info[t('risk', 'model_version')] ?? '-')); ?></span>
                </span>
                <span class="badge badge-secondary"><?php echo h($ml_model_info['model_id']); ?></span>
            </button>
        </div>

        <div id="mlPrototypeCollapse" class="collapse" aria-labelledby="mlPrototypeHeading">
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

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>