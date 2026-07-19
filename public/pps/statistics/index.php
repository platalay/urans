<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$page_title = t('pps', 'statistics_title');
$show_top_search = false;
$show_notifications = true;

global $database;

$totals = [
    'total_port_calls' => 0,
    'total_catch_items' => 0,
    'unique_vessels' => 0,
    'total_quantity' => 0.0,
];

$quality_rows = [];
$top_flag_states = [];
$top_species = [];
$load_error = false;

function pps_percentage($count, $total)
{
    if ((int) $total <= 0) {
        return 0;
    }

    return round(((int) $count / (int) $total) * 100, 2);
}

function pps_quality_badge_class($percentage)
{
    if ($percentage == 0) {
        return 'badge-success';
    }

    if ($percentage <= 5) {
        return 'badge-info';
    }

    if ($percentage <= 20) {
        return 'badge-warning';
    }

    return 'badge-danger';
}

function pps_quality_level_key($percentage)
{
    if ($percentage == 0) {
        return 'quality_none';
    }

    if ($percentage <= 5) {
        return 'quality_low';
    }

    if ($percentage <= 20) {
        return 'quality_medium';
    }

    return 'quality_high';
}

try {
    $stmt = $database->query('SELECT COUNT(*) FROM pps_port_calls');
    $totals['total_port_calls'] = (int) $stmt->fetchColumn();

    $stmt = $database->query('SELECT COUNT(*) FROM pps_catch_items');
    $totals['total_catch_items'] = (int) $stmt->fetchColumn();

    $stmt = $database->query(
        "SELECT COUNT(DISTINCT vessel_name)
         FROM pps_port_calls
         WHERE vessel_name IS NOT NULL
           AND TRIM(vessel_name) <> ''"
    );
    $totals['unique_vessels'] = (int) $stmt->fetchColumn();

    $stmt = $database->query(
        'SELECT COALESCE(SUM(quantity_kg), 0) FROM pps_catch_items'
    );
    $totals['total_quantity'] = (float) $stmt->fetchColumn();

    $port_call_metrics = [
        'missing_noti_no' =>
            "SELECT COUNT(*)
             FROM pps_port_calls
             WHERE noti_no IS NULL OR TRIM(noti_no) = ''",
        'missing_pir_no' =>
            "SELECT COUNT(*)
             FROM pps_port_calls
             WHERE pir_no IS NULL OR TRIM(pir_no) = ''",
        'missing_noti_and_pir' =>
            "SELECT COUNT(*)
             FROM pps_port_calls
             WHERE (noti_no IS NULL OR TRIM(noti_no) = '')
               AND (pir_no IS NULL OR TRIM(pir_no) = '')",
        'missing_vessel_name' =>
            "SELECT COUNT(*)
             FROM pps_port_calls
             WHERE vessel_name IS NULL OR TRIM(vessel_name) = ''",
        'missing_imo_no' =>
            "SELECT COUNT(*)
             FROM pps_port_calls
             WHERE imo_no IS NULL OR TRIM(imo_no) = ''",
        'missing_call_sign' =>
            "SELECT COUNT(*)
             FROM pps_port_calls
             WHERE call_sign IS NULL OR TRIM(call_sign) = ''",
        'missing_vessel_flag' =>
            "SELECT COUNT(*)
             FROM pps_port_calls
             WHERE vessel_flag IS NULL OR TRIM(vessel_flag) = ''",
        'missing_last_port' =>
            "SELECT COUNT(*)
             FROM pps_port_calls
             WHERE last_port IS NULL OR TRIM(last_port) = ''",
        'duplicate_noti_no' =>
            "SELECT COUNT(*)
             FROM (
                 SELECT TRIM(noti_no)
                 FROM pps_port_calls
                 WHERE noti_no IS NOT NULL
                   AND TRIM(noti_no) <> ''
                 GROUP BY TRIM(noti_no)
                 HAVING COUNT(*) > 1
             ) x",
        'duplicate_pir_no' =>
            "SELECT COUNT(*)
             FROM (
                 SELECT TRIM(pir_no)
                 FROM pps_port_calls
                 WHERE pir_no IS NOT NULL
                   AND TRIM(pir_no) <> ''
                 GROUP BY TRIM(pir_no)
                 HAVING COUNT(*) > 1
             ) x",
    ];

    foreach ($port_call_metrics as $key => $sql) {
        $stmt = $database->query($sql);
        $count = (int) $stmt->fetchColumn();
        $percentage = pps_percentage($count, $totals['total_port_calls']);

        $quality_rows[] = [
            'metric_key' => $key,
            'group_key' => 'port_call_group',
            'count' => $count,
            'percentage' => $percentage,
            'badge_class' => pps_quality_badge_class($percentage),
            'level_key' => pps_quality_level_key($percentage),
        ];
    }

    $catch_item_metrics = [
        'missing_species_name' =>
            "SELECT COUNT(*)
             FROM pps_catch_items
             WHERE species_name IS NULL OR TRIM(species_name) = ''",
        'zero_quantity' =>
            'SELECT COUNT(*) FROM pps_catch_items WHERE quantity_kg = 0',
        'negative_quantity' =>
            'SELECT COUNT(*) FROM pps_catch_items WHERE quantity_kg < 0',
    ];

    foreach ($catch_item_metrics as $key => $sql) {
        $stmt = $database->query($sql);
        $count = (int) $stmt->fetchColumn();
        $percentage = pps_percentage($count, $totals['total_catch_items']);

        $quality_rows[] = [
            'metric_key' => $key,
            'group_key' => 'catch_item_group',
            'count' => $count,
            'percentage' => $percentage,
            'badge_class' => pps_quality_badge_class($percentage),
            'level_key' => pps_quality_level_key($percentage),
        ];
    }

    $stmt = $database->query(
        "SELECT
            vessel_flag,
            COUNT(*) AS total
         FROM pps_port_calls
         WHERE vessel_flag IS NOT NULL
           AND TRIM(vessel_flag) <> ''
         GROUP BY vessel_flag
         ORDER BY total DESC
         LIMIT 10"
    );
    $top_flag_states = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $stmt = $database->query(
        "SELECT
            species_name,
            COUNT(*) AS item_count,
            COALESCE(SUM(quantity_kg), 0) AS total_quantity
         FROM pps_catch_items
         WHERE species_name IS NOT NULL
           AND TRIM(species_name) <> ''
         GROUP BY species_name
         ORDER BY total_quantity DESC
         LIMIT 10"
    );
    $top_species = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    error_log($e->getMessage());
    $load_error = true;
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800">
                <?= h(t('pps', 'statistics_title')); ?>
            </h1>

            <p class="mb-0 text-muted">
                <?= h(t('pps', 'statistics_description')); ?>
            </p>
        </div>
    </div>

    <?php if ($load_error) { ?>
        <div class="alert alert-danger">
            <?= h(t('pps', 'statistics_load_failed')); ?>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?= h(t('pps', 'data_overview')); ?>
            </h6>
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-primary h-100 py-2">
                        <div class="card-body py-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                <?= h(t('pps', 'total_port_calls')); ?>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= number_format((int) $totals['total_port_calls']); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-success h-100 py-2">
                        <div class="card-body py-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                <?= h(t('pps', 'total_catch_items')); ?>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= number_format((int) $totals['total_catch_items']); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-info h-100 py-2">
                        <div class="card-body py-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                <?= h(t('pps', 'unique_vessels')); ?>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= number_format((int) $totals['unique_vessels']); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card border-left-warning h-100 py-2">
                        <div class="card-body py-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                <?= h(t('pps', 'total_quantity')); ?>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?= number_format((float) $totals['total_quantity'], 2); ?>
                            </div>
                            <div class="small text-muted mt-1">
                                <?= h(t('pps', 'kilograms')); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?= h(t('pps', 'data_quality')); ?>
            </h6>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover mb-0">
                    <thead>
                        <tr>
                            <th><?= h(t('pps', 'quality_metric')); ?></th>
                            <th><?= h(t('pps', 'data_group')); ?></th>
                            <th class="text-right"><?= h(t('pps', 'count')); ?></th>
                            <th class="text-right"><?= h(t('pps', 'percentage')); ?></th>
                            <th><?= h(t('pps', 'quality_level')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($quality_rows)) { ?>
                            <tr>
                                <td colspan="5" class="text-center text-muted">
                                    <?= h(t('pps', 'no_data')); ?>
                                </td>
                            </tr>
                        <?php } else { ?>
                            <?php foreach ($quality_rows as $row) { ?>
                                <tr>
                                    <td><?= h(t('pps', $row['metric_key'])); ?></td>
                                    <td><?= h(t('pps', $row['group_key'])); ?></td>
                                    <td class="text-right"><?= number_format((int) $row['count']); ?></td>
                                    <td class="text-right">
                                        <span class="badge <?= h($row['badge_class']); ?>">
                                            <?= number_format((float) $row['percentage'], 2); ?>%
                                        </span>
                                    </td>
                                    <td>
                                        <?= h(t('pps', $row['level_key'])); ?>
                                    </td>
                                </tr>
                            <?php } ?>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?= h(t('pps', 'basic_statistics')); ?>
            </h6>
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-lg-6 mb-4">
                    <h6 class="font-weight-bold text-primary mb-3">
                        <?= h(t('pps', 'top_flag_states')); ?>
                    </h6>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0">
                            <thead>
                                <tr>
                                    <th><?= h(t('pps', 'rank')); ?></th>
                                    <th><?= h(t('pps', 'name')); ?></th>
                                    <th class="text-right"><?= h(t('pps', 'count')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($top_flag_states)) { ?>
                                    <tr>
                                        <td colspan="3" class="text-center text-muted">
                                            <?= h(t('pps', 'no_data')); ?>
                                        </td>
                                    </tr>
                                <?php } else { ?>
                                    <?php foreach ($top_flag_states as $index => $row) { ?>
                                        <tr>
                                            <td><?= number_format($index + 1); ?></td>
                                            <td><?= h($row['vessel_flag']); ?></td>
                                            <td class="text-right"><?= number_format((int) $row['total']); ?></td>
                                        </tr>
                                    <?php } ?>
                                <?php } ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="col-lg-6 mb-4">
                    <h6 class="font-weight-bold text-primary mb-3">
                        <?= h(t('pps', 'top_species')); ?>
                    </h6>

                    <div class="table-responsive">
                        <table class="table table-bordered table-hover mb-0">
                            <thead>
                                <tr>
                                    <th><?= h(t('pps', 'rank')); ?></th>
                                    <th><?= h(t('pps', 'name')); ?></th>
                                    <th class="text-right"><?= h(t('pps', 'item_count')); ?></th>
                                    <th class="text-right"><?= h(t('pps', 'total_quantity')); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($top_species)) { ?>
                                    <tr>
                                        <td colspan="4" class="text-center text-muted">
                                            <?= h(t('pps', 'no_data')); ?>
                                        </td>
                                    </tr>
                                <?php } else { ?>
                                    <?php foreach ($top_species as $index => $row) { ?>
                                        <tr>
                                            <td><?= number_format($index + 1); ?></td>
                                            <td><?= h($row['species_name']); ?></td>
                                            <td class="text-right"><?= number_format((int) $row['item_count']); ?></td>
                                            <td class="text-right">
                                                <?= number_format((float) $row['total_quantity'], 2); ?>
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
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>