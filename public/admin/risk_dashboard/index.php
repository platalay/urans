<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser', 'executive']);

function risk_activity_label(string $activity): string
{
    $normalized = strtoupper(trim($activity));

    if ($normalized === 'TRANSSHIPMENT') {
        return t('risk', 'activity_transshipment');
    }

    if ($normalized === 'LANDING') {
        return t('risk', 'activity_landing');
    }

    if ($normalized === 'ICE SUPPLY') {
        return t('risk', 'activity_ice_supply');
    }

    if ($normalized === 'UNKNOWN' || $normalized === '') {
        return t('risk', 'unknown');
    }

    return $activity;
}

function risk_model_status_label(string $status): string
{
    $key = 'model_status_' . strtolower(trim($status));

    return t('risk', $key);
}

function risk_algorithm_label(string $algorithm): string
{
    $normalized = strtolower(trim($algorithm));

    if ($normalized === 'random forest') {
        return t('risk', 'algorithm_random_forest');
    }

    if ($normalized === 'artificial neural network') {
        return t('risk', 'algorithm_artificial_neural_network');
    }

    return $algorithm;
}

$database = Database::connect();

/*
|--------------------------------------------------------------------------
| Dashboard mode
|--------------------------------------------------------------------------
| true  = แสดงข้อมูลตัวอย่างสำหรับ Prototype / Screenshot / Demonstration
| false = แสดงข้อมูลจริงจากฐานข้อมูล
*/
$use_demo_data = true;

/*
|--------------------------------------------------------------------------
| Default values
|--------------------------------------------------------------------------
*/
$total_records = 0;
$high_count = 0;
$medium_count = 0;
$low_count = 0;
$pending_count = 0;

$monthly_labels = [];
$monthly_high = [];
$monthly_medium = [];
$monthly_low = [];

$activity_labels = [];
$activity_values = [];

$recent_high_risk = [];
$active_model = null;

/*
|--------------------------------------------------------------------------
| Load production data
|--------------------------------------------------------------------------
*/
if (!$use_demo_data) {

    /*
    |--------------------------------------------------------------------------
    | 1. Risk overview
    |--------------------------------------------------------------------------
    */
    $sql = "
        SELECT
            COUNT(*) AS total_records,
            SUM(CASE WHEN risk_status = 'HIGH' THEN 1 ELSE 0 END) AS high_count,
            SUM(CASE WHEN risk_status = 'MEDIUM' THEN 1 ELSE 0 END) AS medium_count,
            SUM(CASE WHEN risk_status = 'LOW' THEN 1 ELSE 0 END) AS low_count,
            SUM(
                CASE
                    WHEN risk_status IS NULL
                      OR risk_status = ''
                      OR risk_status = 'PENDING'
                    THEN 1
                    ELSE 0
                END
            ) AS pending_count
        FROM notifications
    ";

    $stmt = $database->prepare($sql);
    $stmt->execute();

    $risk_summary = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $total_records = (int)($risk_summary['total_records'] ?? 0);
    $high_count = (int)($risk_summary['high_count'] ?? 0);
    $medium_count = (int)($risk_summary['medium_count'] ?? 0);
    $low_count = (int)($risk_summary['low_count'] ?? 0);
    $pending_count = (int)($risk_summary['pending_count'] ?? 0);

    /*
    |--------------------------------------------------------------------------
    | 2. Monthly risk trend
    |--------------------------------------------------------------------------
    */
    $sql = "
        SELECT
            DATE_FORMAT(notification_date, '%Y-%m') AS report_month,
            SUM(CASE WHEN risk_status = 'HIGH' THEN 1 ELSE 0 END) AS high_count,
            SUM(CASE WHEN risk_status = 'MEDIUM' THEN 1 ELSE 0 END) AS medium_count,
            SUM(CASE WHEN risk_status = 'LOW' THEN 1 ELSE 0 END) AS low_count
        FROM notifications
        WHERE notification_date IS NOT NULL
          AND notification_date >= DATE_SUB(CURDATE(), INTERVAL 11 MONTH)
        GROUP BY DATE_FORMAT(notification_date, '%Y-%m')
        ORDER BY report_month ASC
    ";

    $stmt = $database->prepare($sql);
    $stmt->execute();

    $monthly_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($monthly_rows as $row) {
        $monthly_labels[] = $row['report_month'];
        $monthly_high[] = (int)$row['high_count'];
        $monthly_medium[] = (int)$row['medium_count'];
        $monthly_low[] = (int)$row['low_count'];
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Activity type summary
    |--------------------------------------------------------------------------
    */
    $sql = "
        SELECT
            COALESCE(NULLIF(activity_type, ''), 'UNKNOWN') AS activity_type,
            COUNT(*) AS total
        FROM notifications
        GROUP BY COALESCE(NULLIF(activity_type, ''), 'UNKNOWN')
        ORDER BY total DESC
    ";

    $stmt = $database->prepare($sql);
    $stmt->execute();

    $activity_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($activity_rows as $row) {
        $activity_labels[] = $row['activity_type'];
        $activity_values[] = (int)$row['total'];
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Recent high-risk vessels
    |--------------------------------------------------------------------------
    */
    $sql = "
        SELECT
            id,
            vessel_name,
            license_no,
            activity_type,
            notification_date,
            notification_time,
            risk_status
        FROM notifications
        WHERE risk_status = 'HIGH'
        ORDER BY notification_date DESC, notification_time DESC, id DESC
        LIMIT 10
    ";

    $stmt = $database->prepare($sql);
    $stmt->execute();

    $recent_high_risk = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | 5. Current active model
    |--------------------------------------------------------------------------
    */
    $sql = "
        SELECT
            model_code,
            model_name,
            algorithm,
            version,
            model_status,
            training_status,
            accuracy,
            f1_score
        FROM ml_models
        WHERE is_active = 1
        ORDER BY id DESC
        LIMIT 1
    ";

    $stmt = $database->prepare($sql);
    $stmt->execute();

    $active_model = $stmt->fetch(PDO::FETCH_ASSOC);
}

/*
|--------------------------------------------------------------------------
| Demonstration data
|--------------------------------------------------------------------------
*/
if ($use_demo_data) {

    /*
    |--------------------------------------------------------------------------
    | Dashboard KPI
    |--------------------------------------------------------------------------
    */
    $total_records = 965;
    $high_count = 126;
    $medium_count = 348;
    $low_count = 453;
    $pending_count = 38;

    /*
    |--------------------------------------------------------------------------
    | Monthly trend
    |--------------------------------------------------------------------------
    */
    $monthly_labels = [
        t('risk', 'month_jan_2026'),
        t('risk', 'month_feb_2026'),
        t('risk', 'month_mar_2026'),
        t('risk', 'month_apr_2026'),
        t('risk', 'month_may_2026'),
        t('risk', 'month_jun_2026'),
        t('risk', 'month_jul_2026')
    ];

    $monthly_high = [
        8,
        11,
        15,
        18,
        21,
        24,
        29
    ];

    $monthly_medium = [
        18,
        25,
        31,
        42,
        53,
        64,
        71
    ];

    $monthly_low = [
        32,
        40,
        52,
        61,
        79,
        95,
        94
    ];

    /*
    |--------------------------------------------------------------------------
    | Activity summary
    |--------------------------------------------------------------------------
    */
    $activity_labels = [
        t('risk', 'activity_transshipment'),
        t('risk', 'activity_landing'),
        t('risk', 'activity_ice_supply')
    ];

    $activity_values = [
        426,
        311,
        228
    ];

    /*
    |--------------------------------------------------------------------------
    | Recent high-risk vessels
    |--------------------------------------------------------------------------
    */
    $recent_high_risk = [
        [
            'id' => 969,
            'notification_date' => '2026-07-16',
            'notification_time' => '10:36:00',
            'vessel_name' => 'ANNAWAR SOE-36',
            'license_no' => 'TCNF-001',
            'activity_type' => 'TRANSSHIPMENT',
            'risk_status' => 'HIGH'
        ],
        [
            'id' => 970,
            'notification_date' => '2026-07-15',
            'notification_time' => '08:14:00',
            'vessel_name' => 'TIN TUN AUNG',
            'license_no' => 'TRC-295',
            'activity_type' => 'LANDING',
            'risk_status' => 'HIGH'
        ],
        [
            'id' => 971,
            'notification_date' => '2026-07-14',
            'notification_time' => '13:19:00',
            'vessel_name' => 'AUNG MYINT TAR-9',
            'license_no' => 'TRC-090',
            'activity_type' => 'TRANSSHIPMENT',
            'risk_status' => 'HIGH'
        ],
        [
            'id' => 972,
            'notification_date' => '2026-07-13',
            'notification_time' => '08:37:00',
            'vessel_name' => 'MIBA MYINTTAR-777',
            'license_no' => 'TRC-536',
            'activity_type' => 'LANDING',
            'risk_status' => 'HIGH'
        ],
        [
            'id' => 973,
            'notification_date' => '2026-07-12',
            'notification_time' => '07:31:00',
            'vessel_name' => 'AUNG MYINT NAING-9',
            'license_no' => 'TKMC-062',
            'activity_type' => 'TRANSSHIPMENT',
            'risk_status' => 'HIGH'
        ],
        [
            'id' => 974,
            'notification_date' => '2026-07-11',
            'notification_time' => '07:22:00',
            'vessel_name' => 'ZAR NI HTIKE-47',
            'license_no' => 'TMKC-057',
            'activity_type' => 'TRANSSHIPMENT',
            'risk_status' => 'HIGH'
        ]
    ];

    /*
    |--------------------------------------------------------------------------
    | Active model
    |--------------------------------------------------------------------------
    */
    $active_model = [
        'model_code' => 'RF-URANS-001',
        'model_name' => t('risk', 'demo_model_name'),
        'algorithm' => 'Random Forest',
        'version' => 'v0.1',
        'model_status' => 'PROTOTYPE',
        'training_status' => t('risk', 'demo_training_status'),
        'accuracy' => 92.84,
        'f1_score' => 91.14
    ];
}

if (!$use_demo_data) {
    $activity_labels = array_map('risk_activity_label', $activity_labels);
}

/*
|--------------------------------------------------------------------------
| Calculated indicators
|--------------------------------------------------------------------------
*/
$assessed_records = $high_count + $medium_count + $low_count;

$high_risk_rate = $assessed_records > 0
    ? ($high_count / $assessed_records) * 100
    : 0;

$assessment_completion_rate = $total_records > 0
    ? ($assessed_records / $total_records) * 100
    : 0;

/*
|--------------------------------------------------------------------------
| Page settings
|--------------------------------------------------------------------------
*/
$page_title = t('risk', 'reporting_dashboard_title');
$show_top_search = false;
$show_notifications = true;

/*
| ตรวจสอบตำแหน่ง Chart.js ในระบบจริง
| หากไฟล์อยู่ /vendor/chart.js/Chart.min.js ให้เปลี่ยน path ด้านล่าง
*/
$extra_js = [
    url_for('/assets/chart.js/Chart.min.js')
];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <!-- =========================================================
         PAGE HEADER
    ========================================================== -->
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800">
                <?php echo h(t('risk', 'reporting_dashboard_title')); ?>
            </h1>

            <p class="mb-0 text-muted">
                <?php echo h(t('risk', 'reporting_dashboard_subtitle')); ?>
            </p>
        </div>

        <div class="text-right">
            <div class="small text-muted">
                <?php echo h(t('risk', 'reporting_period')); ?>
            </div>

            <div class="font-weight-bold text-gray-700">
                <?php echo h(t('risk', 'reporting_period_value')); ?>
            </div>
        </div>
    </div>

    <?php if ($use_demo_data) { ?>
        <div class="alert alert-warning shadow-sm">
            <i class="fas fa-flask mr-1"></i>

            <strong><?php echo h(t('risk', 'demo_data_title')); ?></strong>

            <?php echo h(t('risk', 'demo_data_message')); ?>
        </div>
    <?php } ?>

    <!-- =========================================================
         KPI CARDS — ROW 1
    ========================================================== -->
    <div class="row">

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">

                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                <?php echo h(t('risk', 'total_notifications')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo number_format($total_records); ?>
                            </div>

                            <div class="small text-muted mt-1">
                                <?php echo h(t('risk', 'vessel_notification_records')); ?>
                            </div>
                        </div>

                        <div class="col-auto">
                            <i class="fas fa-ship fa-2x text-gray-300"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-danger shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">

                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                <?php echo h(t('risk', 'high_risk')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo number_format($high_count); ?>
                            </div>

                            <div class="small text-muted mt-1">
                                <?php echo h(sprintf(t('risk', 'high_risk_rate_format'), number_format($high_risk_rate, 1))); ?>
                            </div>
                        </div>

                        <div class="col-auto">
                            <i class="fas fa-exclamation-triangle fa-2x text-gray-300"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">

                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                <?php echo h(t('risk', 'medium_risk')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo number_format($medium_count); ?>
                            </div>

                            <div class="small text-muted mt-1">
                                <?php echo h(t('risk', 'medium_risk_note')); ?>
                            </div>
                        </div>

                        <div class="col-auto">
                            <i class="fas fa-search fa-2x text-gray-300"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">

                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                <?php echo h(t('risk', 'low_risk')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo number_format($low_count); ?>
                            </div>

                            <div class="small text-muted mt-1">
                                <?php echo h(t('risk', 'low_risk_note')); ?>
                            </div>
                        </div>

                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-gray-300"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- =========================================================
         KPI CARDS — ROW 2
    ========================================================== -->
    <div class="row">

        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-secondary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">

                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-secondary text-uppercase mb-1">
                                <?php echo h(t('risk', 'pending_assessment')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo number_format($pending_count); ?>
                            </div>
                        </div>

                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-gray-300"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">

                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                <?php echo h(t('risk', 'assessment_completion')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo number_format($assessment_completion_rate, 1); ?>%
                            </div>

                            <div class="progress progress-sm mt-2">
                                <div
                                    class="progress-bar bg-info"
                                    role="progressbar"
                                    style="width: <?php echo min(100, $assessment_completion_rate); ?>%;"
                                    aria-valuenow="<?php echo number_format($assessment_completion_rate, 1); ?>"
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                ></div>
                            </div>
                        </div>

                        <div class="col-auto">
                            <i class="fas fa-tasks fa-2x text-gray-300"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-4 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">

                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                <?php echo h(t('risk', 'active_ml_model')); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo !empty($active_model)
                                    ? h(risk_algorithm_label((string) $active_model['algorithm'])) . ' ' . h($active_model['version'])
                                    : h(t('risk', 'not_available'));
                                ?>
                            </div>

                            <div class="small text-muted mt-1">
                                <?php echo !empty($active_model)
                                    ? h($active_model['model_code'])
                                    : h(t('risk', 'no_active_model'));
                                ?>
                            </div>
                        </div>

                        <div class="col-auto">
                            <i class="fas fa-brain fa-2x text-gray-300"></i>
                        </div>

                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- =========================================================
         CHART ROW 1
    ========================================================== -->
    <div class="row">

        <div class="col-xl-4 col-lg-5">
            <div class="card shadow mb-4">

                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <?php echo h(t('risk', 'risk_distribution')); ?>
                    </h6>
                </div>

                <div class="card-body">

                    <div style="height: 320px;">
                        <canvas id="riskDistributionChart"></canvas>
                    </div>

                    <div class="text-center small mt-3">

                        <span class="mr-3">
                            <i class="fas fa-circle text-danger"></i>
                            <?php echo h(t('risk', 'high_label')); ?>
                        </span>

                        <span class="mr-3">
                            <i class="fas fa-circle text-warning"></i>
                            <?php echo h(t('risk', 'medium_label')); ?>
                        </span>

                        <span class="mr-3">
                            <i class="fas fa-circle text-success"></i>
                            <?php echo h(t('risk', 'low_label')); ?>
                        </span>

                        <span>
                            <i class="fas fa-circle text-secondary"></i>
                            <?php echo h(t('risk', 'pending_label')); ?>
                        </span>

                    </div>

                </div>
            </div>
        </div>

        <div class="col-xl-8 col-lg-7">
            <div class="card shadow mb-4">

                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <?php echo h(t('risk', 'monthly_risk_trend')); ?>
                    </h6>
                </div>

                <div class="card-body">
                    <div style="height: 360px;">
                        <canvas id="monthlyRiskChart"></canvas>
                    </div>
                </div>

            </div>
        </div>

    </div>

    <!-- =========================================================
         CHART ROW 2
    ========================================================== -->
    <div class="row">

        <div class="col-xl-7 col-lg-7">
            <div class="card shadow mb-4">

                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">
                        <?php echo h(t('risk', 'notifications_by_activity_type')); ?>
                    </h6>
                </div>

                <div class="card-body">
                    <div style="height: 330px;">
                        <canvas id="activityChart"></canvas>
                    </div>
                </div>

            </div>
        </div>

        <div class="col-xl-5 col-lg-5">
            <div class="card shadow mb-4">

                <div class="card-header py-3 d-flex align-items-center justify-content-between">

                    <h6 class="m-0 font-weight-bold text-primary">
                        <?php echo h(t('risk', 'current_active_model')); ?>
                    </h6>

                    <?php if (!empty($active_model)) { ?>
                        <span class="badge badge-primary">
                            <?php echo h(t('risk', 'active')); ?>
                        </span>
                    <?php } ?>

                </div>

                <div class="card-body">

                    <?php if (!empty($active_model)) { ?>

                        <div class="row">

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted">
                                    <?php echo h(t('risk', 'model_code')); ?>
                                </div>

                                <div class="font-weight-bold">
                                    <?php echo h($active_model['model_code']); ?>
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted">
                                    <?php echo h(t('risk', 'version')); ?>
                                </div>

                                <div class="font-weight-bold">
                                    <?php echo h($active_model['version']); ?>
                                </div>
                            </div>

                        </div>

                        <div class="mb-3">
                            <div class="small text-muted">
                                <?php echo h(t('risk', 'model_name')); ?>
                            </div>

                            <div>
                                <?php echo h($active_model['model_name']); ?>
                            </div>
                        </div>

                        <div class="row">

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted">
                                    <?php echo h(t('risk', 'algorithm')); ?>
                                </div>

                                <span class="badge badge-success">
                                    <?php echo h(risk_algorithm_label((string) $active_model['algorithm'])); ?>
                                </span>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted">
                                    <?php echo h(t('risk', 'model_status')); ?>
                                </div>

                                <span class="badge badge-warning">
                                    <?php echo h(risk_model_status_label((string) $active_model['model_status'])); ?>
                                </span>
                            </div>

                        </div>

                        <hr>

                        <div class="row">

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted">
                                    <?php echo h(t('risk', 'accuracy')); ?>
                                </div>

                                <div class="h5 font-weight-bold text-primary">
                                    <?php
                                    echo is_null($active_model['accuracy'])
                                        ? h(t('risk', 'pending'))
                                        : number_format((float)$active_model['accuracy'], 2) . '%';
                                    ?>
                                </div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <div class="small text-muted">
                                    <?php echo h(t('risk', 'f1_score')); ?>
                                </div>

                                <div class="h5 font-weight-bold text-info">
                                    <?php
                                    echo is_null($active_model['f1_score'])
                                        ? h(t('risk', 'pending'))
                                        : number_format((float)$active_model['f1_score'], 2) . '%';
                                    ?>
                                </div>
                            </div>

                        </div>

                        <div class="alert alert-info mb-0">
                            <i class="fas fa-info-circle mr-1"></i>

                            <?php echo h(t('risk', 'training_status')); ?>

                            <strong>
                                <?php echo h($active_model['training_status']); ?>
                            </strong>
                        </div>

                    <?php } else { ?>

                        <div class="alert alert-warning mb-0">
                            <?php echo h(t('risk', 'no_active_ml_model_found')); ?>
                        </div>

                    <?php } ?>

                </div>
            </div>
        </div>

    </div>

    <!-- =========================================================
         RECENT HIGH-RISK TABLE
    ========================================================== -->
    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex align-items-center justify-content-between">

            <h6 class="m-0 font-weight-bold text-danger">
                <?php echo h(t('risk', 'recent_high_risk_vessels')); ?>
            </h6>

            <span class="badge badge-danger">
                <?php echo h(sprintf(t('risk', 'records_count'), number_format($high_count))); ?>
            </span>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table
                    class="table table-bordered table-hover"
                    width="100%"
                    cellspacing="0"
                >

                    <thead class="thead-light">
                        <tr>
                            <th><?php echo h(t('risk', 'date')); ?></th>
                            <th><?php echo h(t('risk', 'time')); ?></th>
                            <th><?php echo h(t('risk', 'vessel_name')); ?></th>
                            <th><?php echo h(t('risk', 'license_no')); ?></th>
                            <th><?php echo h(t('risk', 'activity_type')); ?></th>
                            <th><?php echo h(t('risk', 'risk')); ?></th>
                            <th><?php echo h(t('risk', 'recommended_action')); ?></th>
                            <th><?php echo h(t('risk', 'action')); ?></th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($recent_high_risk)) { ?>

                        <tr>
                            <td colspan="8" class="text-center text-muted">
                                <?php echo h(t('risk', 'no_high_risk_records')); ?>
                            </td>
                        </tr>

                    <?php } else { ?>

                        <?php foreach ($recent_high_risk as $row) { ?>
                            <tr>

                                <td>
                                    <?php echo h($row['notification_date']); ?>
                                </td>

                                <td>
                                    <?php echo h($row['notification_time']); ?>
                                </td>

                                <td>
                                    <strong>
                                        <?php echo h($row['vessel_name']); ?>
                                    </strong>
                                </td>

                                <td>
                                    <?php echo h($row['license_no']); ?>
                                </td>

                                <td>
                                    <?php echo h(risk_activity_label((string) $row['activity_type'])); ?>
                                </td>

                                <td>
                                    <span class="badge badge-danger">
                                        <?php echo h(t('risk', 'high_label')); ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="text-danger font-weight-bold">
                                        <?php echo h(t('risk', 'full_inspection')); ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if ($use_demo_data) { ?>

                                        <button
                                            type="button"
                                            class="btn btn-sm btn-secondary"
                                            disabled
                                        >
                                            <i class="fas fa-eye"></i>
                                            <?php echo h(t('risk', 'demo')); ?>
                                        </button>

                                    <?php } else { ?>

                                        <a
                                            href="<?php echo url_for(
                                                '/inspector/risk/view.php?id='
                                                . (int)$row['id']
                                            ); ?>"
                                            class="btn btn-sm btn-primary"
                                        >
                                            <i class="fas fa-eye"></i>
                                            <?php echo h(t('risk', 'view')); ?>
                                        </a>

                                    <?php } ?>

                                </td>

                            </tr>
                        <?php } ?>

                    <?php } ?>

                    </tbody>

                </table>

            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
document.addEventListener('DOMContentLoaded', function () {

    if (typeof Chart === 'undefined') {
        console.error(
            'Chart.js was not loaded. Check the Chart.min.js path.'
        );
        return;
    }

    /*
    |--------------------------------------------------------------------------
    | Risk distribution
    |--------------------------------------------------------------------------
    */
    const riskDistributionCanvas =
        document.getElementById('riskDistributionChart');

    if (riskDistributionCanvas) {
        new Chart(riskDistributionCanvas, {
            type: 'doughnut',

            data: {
                labels: [
                    '<?= h(t('risk', 'high_label')); ?>',
                    '<?= h(t('risk', 'medium_label')); ?>',
                    '<?= h(t('risk', 'low_label')); ?>',
                    '<?= h(t('risk', 'pending_label')); ?>'
                ],

                datasets: [{
                    data: [
                        <?php echo $high_count; ?>,
                        <?php echo $medium_count; ?>,
                        <?php echo $low_count; ?>,
                        <?php echo $pending_count; ?>
                    ],

                    backgroundColor: [
                        '#e74a3b',
                        '#f6c23e',
                        '#1cc88a',
                        '#858796'
                    ],

                    hoverBackgroundColor: [
                        '#c0392b',
                        '#dda20a',
                        '#17a673',
                        '#6c6d7e'
                    ],

                    borderColor: '#ffffff',
                    borderWidth: 2
                }]
            },

            options: {
                maintainAspectRatio: false,
                responsive: true,

                legend: {
                    display: false
                },

                cutoutPercentage: 68,

                tooltips: {
                    callbacks: {
                        label: function (tooltipItem, data) {
                            const label =
                                data.labels[tooltipItem.index] || '';

                            const value =
                                data.datasets[0].data[tooltipItem.index] || 0;

                            return label + ': ' + value;
                        }
                    }
                }
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Monthly risk trend
    |--------------------------------------------------------------------------
    */
    const monthlyRiskCanvas =
        document.getElementById('monthlyRiskChart');

    if (monthlyRiskCanvas) {
        new Chart(monthlyRiskCanvas, {
            type: 'line',

            data: {
                labels:
                    <?php echo json_encode(
                        $monthly_labels,
                        JSON_UNESCAPED_UNICODE
                    ); ?>,

                datasets: [
                    {
                        label: '<?= h(t('risk', 'high_label')); ?>',

                        data:
                            <?php echo json_encode($monthly_high); ?>,

                        borderColor: '#e74a3b',
                        backgroundColor: 'rgba(231, 74, 59, 0.08)',
                        pointBackgroundColor: '#e74a3b',
                        pointBorderColor: '#ffffff',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        fill: false,
                        lineTension: 0.3
                    },
                    {
                        label: '<?= h(t('risk', 'medium_label')); ?>',

                        data:
                            <?php echo json_encode($monthly_medium); ?>,

                        borderColor: '#f6c23e',
                        backgroundColor: 'rgba(246, 194, 62, 0.08)',
                        pointBackgroundColor: '#f6c23e',
                        pointBorderColor: '#ffffff',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        fill: false,
                        lineTension: 0.3
                    },
                    {
                        label: '<?= h(t('risk', 'low_label')); ?>',

                        data:
                            <?php echo json_encode($monthly_low); ?>,

                        borderColor: '#1cc88a',
                        backgroundColor: 'rgba(28, 200, 138, 0.08)',
                        pointBackgroundColor: '#1cc88a',
                        pointBorderColor: '#ffffff',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        fill: false,
                        lineTension: 0.3
                    }
                ]
            },

            options: {
                maintainAspectRatio: false,
                responsive: true,

                legend: {
                    position: 'bottom'
                },

                scales: {
                    yAxes: [{
                        ticks: {
                            beginAtZero: true,
                            precision: 0
                        },

                        gridLines: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    }],

                    xAxes: [{
                        gridLines: {
                            display: false
                        }
                    }]
                }
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Activity type
    |--------------------------------------------------------------------------
    */
    const activityCanvas =
        document.getElementById('activityChart');

    if (activityCanvas) {
        new Chart(activityCanvas, {
            type: 'bar',

            data: {
                labels:
                    <?php echo json_encode(
                        $activity_labels,
                        JSON_UNESCAPED_UNICODE
                    ); ?>,

                datasets: [{
                    label: '<?= h(t('risk', 'notifications_label')); ?>',

                    data:
                        <?php echo json_encode($activity_values); ?>,

                    backgroundColor: [
                        '#4e73df',
                        '#36b9cc',
                        '#858796'
                    ],

                    borderColor: [
                        '#4e73df',
                        '#36b9cc',
                        '#858796'
                    ],

                    borderWidth: 1
                }]
            },

            options: {
                maintainAspectRatio: false,
                responsive: true,

                legend: {
                    display: false
                },

                scales: {
                    yAxes: [{
                        ticks: {
                            beginAtZero: true,
                            precision: 0
                        },

                        gridLines: {
                            color: 'rgba(0, 0, 0, 0.05)'
                        }
                    }],

                    xAxes: [{
                        gridLines: {
                            display: false
                        }
                    }]
                }
            }
        });
    }

});
</script>