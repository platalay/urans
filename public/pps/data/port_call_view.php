<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$page_title = t('pps', 'port_call_detail_title');
$show_top_search = false;
$show_notifications = true;

$port_call_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($port_call_id === false || $port_call_id === null || $port_call_id <= 0) {
    $port_call_id = 0;
}

$port_call = null;
$catch_items = [];
$summary = [
    'item_count' => 0,
    'total_quantity_kg' => 0.0,
    'total_value_amount' => 0.0
];

function pps_display_text($value): string
{
    if ($value === null || trim((string) $value) === '') {
        return '-';
    }

    return h((string) $value);
}

function pps_display_number($value, int $decimals = 0): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    return number_format((float) $value, $decimals);
}

function pps_display_quantity($value): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    $number = (float) $value;
    $decimals = (fmod($number, 1.0) === 0.0) ? 0 : 2;

    return number_format($number, $decimals);
}

function pps_display_bool_text($value): string
{
    if ($value === null || $value === '') {
        return h(t('pps', 'not_specified'));
    }

    if ((string) $value === '1') {
        return h(t('pps', 'yes_text'));
    }

    if ((string) $value === '0') {
        return h(t('pps', 'no_text'));
    }

    return h(t('pps', 'not_specified'));
}

function pps_display_bool_with_labels($value, string $true_label, string $false_label): string
{
    if ($value === null || $value === '') {
        return h(t('pps', 'not_specified'));
    }

    if ((string) $value === '1') {
        return h($true_label);
    }

    if ((string) $value === '0') {
        return h($false_label);
    }

    return h(t('pps', 'not_specified'));
}

if ($port_call_id > 0) {
    global $database;

    try {
        $sql_port_call = "
            SELECT
                id,
                import_batch_id,
                source_row_no,
                eta_at,
                arep_date,
                noti_no,
                pir_no,
                inspection_office,
                psm_port,
                post_inspection_port,
                vessel_name,
                vessel_registration_no,
                vessel_flag,
                vessel_type,
                gross_tonnage,
                imo_no,
                call_sign,
                vessel_owner,
                last_port,
                last_port_state,
                last_port_date,
                berth_date,
                departure_date,
                movement_type,
                has_cargo,
                will_unload,
                berth_decision,
                berth_decision_reason,
                pir_decision,
                unloading_denial_reason,
                officer_findings,
                unloading_start_date,
                unloading_end_date,
                source_key,
                created_at,
                updated_at
            FROM pps_port_calls
            WHERE id = :id
            LIMIT 1
        ";

        $stmt_port_call = $database->prepare($sql_port_call);
        $stmt_port_call->bindValue(':id', $port_call_id, PDO::PARAM_INT);
        $stmt_port_call->execute();

        $port_call = $stmt_port_call->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($port_call !== null) {
            $sql_items = "
                SELECT
                    id,
                    line_no,
                    fishery_product,
                    species_name,
                    quantity_kg,
                    value_amount,
                    source_row_no
                FROM pps_catch_items
                WHERE port_call_id = :port_call_id
                ORDER BY line_no ASC, id ASC
            ";

            $stmt_items = $database->prepare($sql_items);
            $stmt_items->bindValue(':port_call_id', $port_call_id, PDO::PARAM_INT);
            $stmt_items->execute();

            $catch_items = $stmt_items->fetchAll(PDO::FETCH_ASSOC) ?: [];

            $summary['item_count'] = count($catch_items);

            foreach ($catch_items as $item) {
                $summary['total_quantity_kg'] += (float) ($item['quantity_kg'] ?? 0);
                $summary['total_value_amount'] += (float) ($item['value_amount'] ?? 0);
            }
        }
    } catch (Throwable $exception) {
        error_log('[PPS_PORT_CALL_VIEW] ' . $exception->getMessage());
        $port_call = null;
        $catch_items = [];
    }
}

?>

<?php include(SHARED_PATH . '/header.php'); ?>
<?php include(SHARED_PATH . '/sidebar.php'); ?>
<?php include(SHARED_PATH . '/topbar.php'); ?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?= h(t('pps', 'port_call_detail_title')); ?></h1>
            <p class="mb-0 text-muted"><?= h(t('pps', 'port_call_detail_description')); ?></p>
        </div>

        <div class="d-flex align-items-center">
            <a href="<?= url_for('/pps/data/port_calls.php'); ?>" class="btn btn-secondary btn-sm shadow-sm mr-2">
                <i class="fas fa-arrow-left fa-sm mr-1"></i>
                <?= h(t('pps', 'back_to_port_calls')); ?>
            </a>
            <a href="<?= url_for('/pps/data/catch_items.php'); ?>" class="btn btn-outline-primary btn-sm shadow-sm">
                <i class="fas fa-list fa-sm mr-1"></i>
                <?= h(t('pps', 'catch_items_title')); ?>
            </a>
        </div>
    </div>

    <?php if ($port_call === null): ?>

        <div class="card shadow mb-4">
            <div class="card-body">
                <div class="alert alert-warning mb-0">
                    <?= h(t('pps', 'port_call_not_found')); ?>
                </div>
            </div>
        </div>

    <?php else: ?>

        <div class="row">
            <div class="col-xl-4 col-md-6 mb-4">
                <div class="card border-left-primary shadow h-100 py-2">
                    <div class="card-body py-2">
                        <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                            <?= h(t('pps', 'item_count')); ?>
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?= number_format((int) $summary['item_count']); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4 col-md-6 mb-4">
                <div class="card border-left-success shadow h-100 py-2">
                    <div class="card-body py-2">
                        <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                            <?= h(t('pps', 'total_quantity')); ?> (kg)
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?= pps_display_quantity($summary['total_quantity_kg']); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-xl-4 col-md-6 mb-4">
                <div class="card border-left-info shadow h-100 py-2">
                    <div class="card-body py-2">
                        <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                            <?= h(t('pps', 'total_value_amount')); ?>
                        </div>
                        <div class="h5 mb-0 font-weight-bold text-gray-800">
                            <?= pps_display_number($summary['total_value_amount']); ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'port_call_section_entry')); ?></h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr><th width="30%"><?= h(t('pps', 'eta')); ?></th><td><?= pps_display_text($port_call['eta_at'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'arep_date')); ?></th><td><?= pps_display_text($port_call['arep_date'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'noti_no')); ?></th><td><?= pps_display_text($port_call['noti_no'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'pir_no')); ?></th><td><?= pps_display_text($port_call['pir_no'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'inspection_office')); ?></th><td><?= pps_display_text($port_call['inspection_office'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'psm_port')); ?></th><td><?= pps_display_text($port_call['psm_port'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'post_inspection_port')); ?></th><td><?= pps_display_text($port_call['post_inspection_port'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'has_cargo')); ?></th><td><?= pps_display_bool_with_labels($port_call['has_cargo'] ?? null, t('pps', 'yes_cargo'), t('pps', 'no_cargo')); ?></td></tr>
                            <tr><th><?= h(t('pps', 'will_unload')); ?></th><td><?= pps_display_bool_text($port_call['will_unload'] ?? null); ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'port_call_section_vessel')); ?></h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr><th width="30%"><?= h(t('pps', 'vessel_name')); ?></th><td><?= pps_display_text($port_call['vessel_name'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'vessel_registration_no')); ?></th><td><?= pps_display_text($port_call['vessel_registration_no'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'vessel_flag')); ?></th><td><?= pps_display_text($port_call['vessel_flag'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'vessel_type')); ?></th><td><?= pps_display_text($port_call['vessel_type'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'gross_tonnage')); ?></th><td><?= pps_display_text($port_call['gross_tonnage'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'imo_no')); ?></th><td><?= pps_display_text($port_call['imo_no'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'call_sign')); ?></th><td><?= pps_display_text($port_call['call_sign'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'vessel_owner')); ?></th><td><?= pps_display_text($port_call['vessel_owner'] ?? null); ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'port_call_section_journey')); ?></h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr><th width="30%"><?= h(t('pps', 'last_port')); ?></th><td><?= pps_display_text($port_call['last_port'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'last_port_state')); ?></th><td><?= pps_display_text($port_call['last_port_state'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'last_port_date')); ?></th><td><?= pps_display_text($port_call['last_port_date'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'berth_date')); ?></th><td><?= pps_display_text($port_call['berth_date'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'departure_date')); ?></th><td><?= pps_display_text($port_call['departure_date'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'movement_type')); ?></th><td><?= pps_display_text($port_call['movement_type'] ?? null); ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'port_call_section_decision')); ?></h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr><th width="30%"><?= h(t('pps', 'berth_decision')); ?></th><td><?= pps_display_text($port_call['berth_decision'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'berth_decision_reason')); ?></th><td><?= pps_display_text($port_call['berth_decision_reason'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'pir_decision')); ?></th><td><?= pps_display_text($port_call['pir_decision'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'unloading_denial_reason')); ?></th><td><?= pps_display_text($port_call['unloading_denial_reason'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'officer_findings')); ?></th><td><?= pps_display_text($port_call['officer_findings'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'unloading_start_date')); ?></th><td><?= pps_display_text($port_call['unloading_start_date'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'unloading_end_date')); ?></th><td><?= pps_display_text($port_call['unloading_end_date'] ?? null); ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'port_call_section_system')); ?></h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0">
                        <tbody>
                            <tr><th width="30%"><?= h(t('pps', 'import_batch_id')); ?></th><td><?= pps_display_number($port_call['import_batch_id'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'source_row_no')); ?></th><td><?= pps_display_number($port_call['source_row_no'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'source_key')); ?></th><td><?= pps_display_text($port_call['source_key'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'created_at')); ?></th><td><?= pps_display_text($port_call['created_at'] ?? null); ?></td></tr>
                            <tr><th><?= h(t('pps', 'updated_at')); ?></th><td><?= pps_display_text($port_call['updated_at'] ?? null); ?></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'catch_items_title')); ?></h6>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm mb-0">
                        <thead>
                            <tr>
                                <th><?= h(t('pps', 'sequence')); ?></th>
                                <th><?= h(t('pps', 'fishery_product')); ?></th>
                                <th><?= h(t('pps', 'species_name')); ?></th>
                                <th><?= h(t('pps', 'quantity_kg')); ?></th>
                                <th><?= h(t('pps', 'value_amount')); ?></th>
                                <th><?= h(t('pps', 'source_row_no')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($catch_items)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted">
                                        <?= h(t('pps', 'no_data')); ?>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php $index = 1; ?>
                                <?php foreach ($catch_items as $item): ?>
                                    <tr>
                                        <td class="text-right"><?= $index; ?></td>
                                        <td><?= pps_display_text($item['fishery_product'] ?? null); ?></td>
                                        <td><?= pps_display_text($item['species_name'] ?? null); ?></td>
                                        <td class="text-right"><?= pps_display_quantity($item['quantity_kg'] ?? null); ?></td>
                                        <td class="text-right"><?= pps_display_number($item['value_amount'] ?? null); ?></td>
                                        <td class="text-right"><?= pps_display_number($item['source_row_no'] ?? null); ?></td>
                                    </tr>
                                    <?php $index++; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php endif; ?>

</div>

<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>
