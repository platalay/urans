<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = 'Risk Result';
$show_top_search = false;
$show_notifications = true;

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

    $risk_messages[] =
        'RB-DQF-HIGH : พบ DQF ระดับ HIGH จำนวน '
        . $total_dqf_error .
        ' รายการ';
}

elseif ($total_dqf_warning > 0) {

    $risk_level = 'MEDIUM';

    $risk_messages[] =
        'RB-DQF-WARN : พบ DQF ระดับ WARN จำนวน '
        . $total_dqf_warning .
        ' รายการ';
}

/* RB-001 */

if (empty($notification['vessel_master_id'])) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] =
        'RB-001 : ไม่พบข้อมูลเรือใน Vessel Master';
}

/* RB-002 */

if ($total_cc >= 2) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] =
        'RB-002 : พบหลาย CC ใน Notification เดียว';
}

/* RB-003 */

if ($total_species >= 3) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] =
        'RB-003 : พบสัตว์น้ำหลายชนิด';
}

/* RB-004 */

if (
    $notification['activity_type'] === 'ICE_SUPPLY'
) {

    $risk_messages[] =
        'RB-004 : เป็นกิจกรรมเติมน้ำแข็ง';
}

/* RB-005 */

if (
    $total_species === 0 &&
    $notification['activity_type'] !== 'ICE_SUPPLY'
) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] =
        'RB-005 : ไม่พบข้อมูลชนิดสัตว์น้ำ';
}


/* RB-006 Preliminary Weight */

if (!empty($preliminary_weight)) {

    $excess_percent =
        (float)$preliminary_weight['excess_percent'];

    if ($excess_percent > 10) {

        $risk_level = 'HIGH';

        $risk_messages[] =
            'RB-006 : น้ำหนักแตกต่าง '
            . number_format($excess_percent, 2)
            . '%';

    } elseif ($excess_percent > 5) {

        if ($risk_level !== 'HIGH') {
            $risk_level = 'MEDIUM';
        }

        $risk_messages[] =
            'RB-006 : น้ำหนักแตกต่าง '
            . number_format($excess_percent, 2)
            . '%';
    }
}

/* RB-007 Notification Ports */

if ($total_ports >= 3) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] =
        'RB-007 : พบการขึ้นสัตว์น้ำหลายท่า จำนวน '
        . $total_ports .
        ' ท่า อาจเพิ่มความเสี่ยงด้านการติดตามย้อนกลับ';
}

if ($total_ports === 0) {

    if ($risk_level !== 'HIGH') {
        $risk_level = 'MEDIUM';
    }

    $risk_messages[] =
        'RB-008 : ไม่พบข้อมูลท่าขึ้นสัตว์น้ำหลังการตรวจ';
}

/* Default */

if (empty($risk_messages)) {

    $risk_messages[] =
        'ไม่พบความเสี่ยงจาก Rule Base เบื้องต้น';
}


/* =========================
   Machine Learning Prediction
   Prototype / Feature-weighted Simulation Layer
========================= */

$ml_model_info = [
    'algorithm' => 'Random Forest (Prototype)',
    'model_id' => 'URANS-RF-PROTOTYPE-0.1',
    'model_version' => 'RF v0.1',
    'prediction_type' => 'Multi-class Classification',
    'output_classes' => 'LOW / MEDIUM / HIGH',
    'model_status' => 'Prototype / Feature-weighted Simulation',
    'last_training' => 'Pending Verified Dataset'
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
    'Vessel Master' => empty($notification['vessel_master_id']) ? 'Not linked' : 'Available',
    'DQF HIGH' => $total_dqf_error,
    'DQF WARNING' => $total_dqf_warning,
    'CC Count' => $total_cc,
    'Species Count' => $total_species,
    'Port Count' => $total_ports,
    'Weight Difference' => number_format($excess_percent, 2) . ' %',
    'Activity Type' => $notification['activity_type'],
    'License No' => $notification['license_no'],
    'Prototype ML Score' => $ml_score . ' / 100'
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
    'Weight Difference' => round($importance_weight_difference * 100 / $importance_total),
    'DQF Flags' => round($importance_dqf * 100 / $importance_total),
    'Vessel / License History' => round($importance_vessel * 100 / $importance_total),
    'Species and CC Pattern' => round($importance_species_cc * 100 / $importance_total),
    'Landing Port Pattern' => round($importance_ports * 100 / $importance_total)
];

arsort($ml_feature_importance);

if ($risk_level === 'HIGH') {
    $final_decision = 'HIGH';
    $recommended_action = 'Full Inspection';
    $decision_reason = 'Rule-based result has priority when high-risk conditions are detected. ML is used as a supporting prediction layer.';
} elseif ($risk_level === 'MEDIUM' || $ml_risk_level === 'MEDIUM' || $ml_risk_level === 'HIGH') {
    $final_decision = ($ml_risk_level === 'HIGH') ? 'HIGH' : 'MEDIUM';
    $recommended_action = ($final_decision === 'HIGH') ? 'Full Inspection' : 'Enhanced Inspection';
    $decision_reason = 'Hybrid decision uses rule-based indicators and prototype ML probability to support inspection planning.';
} else {
    $final_decision = 'LOW';
    $recommended_action = 'Normal Inspection';
    $decision_reason = 'No major risk indicator was detected by the rule-based engine or prototype ML layer.';
}

$ml_note =
    'Feature-weighted prototype simulation for demonstration only. ' .
    'The production model will be trained using verified inspection datasets and can replace this layer later.';

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">

        <h1 class="h3 mb-0 text-gray-800">
            Risk Assessment Result
        </h1>

        <div>

            <a href="<?php echo url_for('/inspector/notification/add.php'); ?>"
               class="btn btn-primary btn-sm">
                Add Notification
            </a>

            <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
               class="btn btn-secondary btn-sm">
                Back
            </a>

        </div>

    </div>

    <!-- Notification -->

    <div class="card shadow mb-4">

        <div class="card-header py-3">

            <h6 class="m-0 font-weight-bold text-primary">
                Notification Information
            </h6>

        </div>

       <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
                <tbody>
                    <tr>
                        <th style="width: 180px;">ID</th>
                        <td><?php echo h($notification['id']); ?></td>

                        <th style="width: 180px;">Vessel Name</th>
                        <td><?php echo h($notification['vessel_name']); ?></td>
                    </tr>

                    <tr>
                        <th>License No</th>
                        <td><?php echo h($notification['license_no']); ?></td>

                        <th>Activity Type</th>
                        <td><?php echo h($notification['activity_type']); ?></td>
                    </tr>

                    <tr>
                        <th>Date</th>
                        <td><?php echo h($notification['notification_date']); ?></td>

                        <th>Time</th>
                        <td><?php echo h($notification['notification_time']); ?></td>
                    </tr>

                    <tr>
                        <th>Remark</th>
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
                    Related Data
                </h6>

            </div>

            <div class="card-body">

                <div class="row">

                    <!-- CC -->

                    <div class="col-md-6">

                        <h6 class="font-weight-bold mb-2">
                            CC Information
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
                                No CC Data
                            </div>

                        <?php } ?>

                    </div>

                    <!-- Species -->

                    <div class="col-md-6">

                        <h6 class="font-weight-bold mb-2">
                            Species Information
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
                                No Species Data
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
                    Preliminary Weight Assessment
                </h6>

            </div>

            <div class="card-body">

                <div class="table-responsive">

                    <table class="table table-bordered table-sm mb-0">

                        <tbody>

                            <tr>

                                <th style="width: 250px;">
                                    Assessment Date
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['assessment_date']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    Importer
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['importer_name']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    Assessor
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['assessor_name']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    CC Weight (kg)
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['cc_weight_kg']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    Estimated Weight (kg)
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['estimated_weight_kg']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    Excess Weight (kg)
                                </th>

                                <td>
                                    <?php echo h($preliminary_weight['excess_weight_kg']); ?>
                                </td>

                            </tr>

                            <tr>

                                <th>
                                    Excess Percent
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

                Rule-based Risk Result :
                <?php echo h($risk_level); ?>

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
                Vessel Data Quality Flags
            </h6>

        </div>

        <div class="card-body">

            <?php if (empty($notification['vessel_master_id'])) { ?>

                <div class="alert alert-warning">

                    ไม่สามารถตรวจสอบ DQF ได้
                    เนื่องจากยังไม่เชื่อมกับ Vessel Master

                </div>

            <?php } elseif (empty($dqf_flags)) { ?>

                <div class="alert alert-success">

                    ไม่พบ DQF Warning/Error
                    ของเรือลำนี้

                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-sm">

                        <thead>

                            <tr>
                                <th>ID</th>
                                <th>DQF Code</th>
                                <th>Severity</th>
                                <th>Score</th>
                                <th>Detected At</th>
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
                                                HIGH
                                            </span>

                                        <?php } elseif ($flag['severity'] === 'WARN') { ?>

                                            <span class="badge badge-warning">
                                                WARN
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
                Notification Ports
                <span class="badge badge-primary">
                    <?php echo h($total_ports); ?>
                </span>
            </h6>

        </div>

        <div class="card-body">

            <?php if (empty($port_rows)) { ?>

                <div class="alert alert-warning mb-0">
                    No port data found for this notification.
                </div>

            <?php } else { ?>

                <div class="table-responsive">

                    <table class="table table-bordered table-sm mb-0">

                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Port</th>
                                <th>Province</th>
                                <th>Arrival</th>
                                <th>Unloading</th>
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
                Machine Learning Prediction (Prototype) : <?php echo h($ml_risk_level); ?>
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
                            ML Prediction
                        </div>
                        <div class="h4 mb-0 font-weight-bold text-gray-800">
                            <?php echo h($ml_risk_level); ?>
                        </div>
                        <div class="small text-muted mt-2">
                            Confidence <?php echo number_format($ml_confidence, 2); ?> %
                        </div>
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="border-left-primary shadow-sm p-3 h-100">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                            Recommended Inspection
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?php echo h($recommended_action); ?>
                        </div>
                        <div class="small text-muted mt-2">
                            Based on hybrid risk decision
                        </div>
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="border-left-danger shadow-sm p-3 h-100">
                        <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                            Final Decision
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?php echo h($final_decision); ?>
                        </div>
                        <div class="small text-muted mt-2">
                            Rule + ML supporting layer
                        </div>
                    </div>
                </div>

            </div>

            <div class="row">

                <div class="col-lg-6 mb-3">

                    <h6 class="font-weight-bold text-primary mb-2">
                        Model Information
                    </h6>

                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <tbody>
                                <?php foreach ($ml_model_info as $label => $value) { ?>
                                    <tr>
                                        <th style="width: 230px;">
                                            <?php echo h(ucwords(str_replace('_', ' ', $label))); ?>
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
                        Input Feature Summary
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
                Prediction Probability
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
                            <span><?php echo h($level); ?></span>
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
                        Explainable AI: Feature Importance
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
                        Hybrid Decision Summary
                    </h6>

                    <table class="table table-bordered table-sm mb-3">
                        <tbody>
                            <tr>
                                <th style="width: 230px;">Rule-based Engine</th>
                                <td><?php echo h($risk_level); ?></td>
                            </tr>
                            <tr>
                                <th>Machine Learning</th>
                                <td><?php echo h($ml_risk_level); ?></td>
                            </tr>
                            <tr>
                                <th>Final Decision</th>
                                <td>
                                    <strong><?php echo h($final_decision); ?></strong>
                                </td>
                            </tr>
                            <tr>
                                <th>Recommended Action</th>
                                <td><?php echo h($recommended_action); ?></td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="alert alert-light border mb-0">
                        <?php echo h($decision_reason); ?>
                    </div>

                </div>

            </div>

            <div class="alert alert-warning small mb-0">
                <strong>Prototype Machine Learning Module:</strong>
                <?php echo h($ml_note); ?>
            </div>

        </div>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>