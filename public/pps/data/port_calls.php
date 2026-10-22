<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$page_title = t('pps', 'port_calls_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/css/pps-data-tables.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js')
];

global $database;

$inspection_offices = [];
$vessel_flags = [];

try {
    $stmt = $database->query(
        "SELECT DISTINCT inspection_office
         FROM pps_port_calls
         WHERE inspection_office IS NOT NULL
           AND TRIM(inspection_office) <> ''
         ORDER BY inspection_office ASC"
    );
    $inspection_offices = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

    $stmt = $database->query(
        "SELECT DISTINCT vessel_flag
         FROM pps_port_calls
         WHERE vessel_flag IS NOT NULL
           AND TRIM(vessel_flag) <> ''
         ORDER BY vessel_flag ASC"
    );
    $vessel_flags = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
} catch (Throwable $exception) {
    error_log('[PPS_PORT_CALLS_PAGE] ' . $exception->getMessage());
}

$table_language = [
    'lengthMenu' => t('datatable', 'length_menu'),
    'zeroRecords' => t('datatable', 'zero_records'),
    'info' => t('datatable', 'info'),
    'infoEmpty' => t('datatable', 'info_empty'),
    'infoFiltered' => t('datatable', 'info_filtered'),
    'search' => t('datatable', 'search'),
    'paginate' => [
        'first' => t('datatable', 'first'),
        'last' => t('datatable', 'last'),
        'next' => t('datatable', 'next'),
        'previous' => t('datatable', 'previous')
    ]
];

$table_language_js = json_encode(
    $table_language,
    JSON_UNESCAPED_UNICODE
    | JSON_UNESCAPED_SLASHES
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
);

?>

<?php include(SHARED_PATH . '/header.php'); ?>
<?php include(SHARED_PATH . '/sidebar.php'); ?>
<?php include(SHARED_PATH . '/topbar.php'); ?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?= h(t('pps', 'port_calls_title')); ?></h1>
            <p class="mb-0 text-muted"><?= h(t('pps', 'port_calls_description')); ?></p>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'filter')); ?></h6>
        </div>

        <div class="card-body">
            <form id="port-calls-filter-form" onsubmit="return false;">
                <div class="form-row">
                    <div class="form-group col-md-2">
                        <label for="eta-from"><?= h(t('pps', 'eta_from')); ?></label>
                        <input type="date" class="form-control" id="eta-from" name="eta_from">
                    </div>

                    <div class="form-group col-md-2">
                        <label for="eta-to"><?= h(t('pps', 'eta_to')); ?></label>
                        <input type="date" class="form-control" id="eta-to" name="eta_to">
                    </div>

                    <div class="form-group col-md-2">
                        <label for="inspection-office"><?= h(t('pps', 'inspection_office')); ?></label>
                        <select class="form-control" id="inspection-office" name="inspection_office">
                            <option value=""><?= h(t('pps', 'filter_all')); ?></option>
                            <?php foreach ($inspection_offices as $office): ?>
                                <option value="<?= h($office); ?>"><?= h($office); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group col-md-2">
                        <label for="vessel-flag"><?= h(t('pps', 'vessel_flag')); ?></label>
                        <select class="form-control" id="vessel-flag" name="vessel_flag">
                            <option value=""><?= h(t('pps', 'filter_all')); ?></option>
                            <?php foreach ($vessel_flags as $flag): ?>
                                <option value="<?= h($flag); ?>"><?= h($flag); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group col-md-2">
                        <label for="has-cargo"><?= h(t('pps', 'has_cargo')); ?></label>
                        <select class="form-control" id="has-cargo" name="has_cargo">
                            <option value=""><?= h(t('pps', 'filter_all')); ?></option>
                            <option value="1"><?= h(t('pps', 'yes_cargo')); ?></option>
                            <option value="0"><?= h(t('pps', 'no_cargo')); ?></option>
                        </select>
                    </div>

                    <div class="form-group col-md-2">
                        <label for="will-unload"><?= h(t('pps', 'will_unload')); ?></label>
                        <select class="form-control" id="will-unload" name="will_unload">
                            <option value=""><?= h(t('pps', 'filter_all')); ?></option>
                            <option value="1"><?= h(t('pps', 'yes_text')); ?></option>
                            <option value="0"><?= h(t('pps', 'no_text')); ?></option>
                        </select>
                    </div>
                </div>

                <div class="d-flex flex-wrap">
                    <button type="button" class="btn btn-primary btn-sm mr-2 mb-2" id="search-filters-btn">
                        <i class="fas fa-search mr-1"></i>
                        <?= h(t('pps', 'search')); ?>
                    </button>

                    <button type="button" class="btn btn-secondary btn-sm mb-2" id="clear-filters-btn">
                        <i class="fas fa-undo mr-1"></i>
                        <?= h(t('pps', 'reset_filter')); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'port_calls_title')); ?></h6>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table data-internal-id-column="0" data-actions-column="17" class="table table-bordered table-hover table-sm w-100" id="port-calls-table" cellspacing="0">
                    <thead>
                        <tr>
                            <th><?= h(t('pps', 'sequence')); ?></th>
                            <th><?= h(t('pps', 'eta')); ?></th>
                            <th><?= h(t('pps', 'vessel_name')); ?></th>
                            <th><?= h(t('pps', 'vessel_registration_no')); ?></th>
                            <th><?= h(t('pps', 'vessel_flag')); ?></th>
                            <th><?= h(t('pps', 'noti_no')); ?></th>
                            <th><?= h(t('pps', 'pir_no')); ?></th>
                            <th><?= h(t('pps', 'inspection_office')); ?></th>
                            <th><?= h(t('pps', 'psm_port')); ?></th>
                            <th><?= h(t('pps', 'post_inspection_port')); ?></th>
                            <th><?= h(t('pps', 'berth_date')); ?></th>
                            <th><?= h(t('pps', 'departure_date')); ?></th>
                            <th><?= h(t('pps', 'has_cargo')); ?></th>
                            <th><?= h(t('pps', 'will_unload')); ?></th>
                            <th><?= h(t('pps', 'item_count')); ?></th>
                            <th><?= h(t('pps', 'total_quantity')); ?> (kg)</th>
                            <th><?= h(t('pps', 'total_value_amount')); ?></th>
                            <th><?= h(t('common', 'actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const tableLanguage = <?php echo $table_language_js; ?>;

    const $etaFrom = $('#eta-from');
    const $etaTo = $('#eta-to');
    const $inspectionOffice = $('#inspection-office');
    const $vesselFlag = $('#vessel-flag');
    const $hasCargo = $('#has-cargo');
    const $willUnload = $('#will-unload');

    const table = UransDataTables.create('#port-calls-table', {
        processing: true,
        serverSide: true,
        autoWidth: false,
        searchDelay: 400,
        ajax: {
            url: "<?php echo url_for('/pps/data/port_calls_data.php'); ?>",
            type: 'POST',
            data: function (request) {
                request.eta_from = $etaFrom.val();
                request.eta_to = $etaTo.val();
                request.inspection_office = $inspectionOffice.val();
                request.vessel_flag = $vesselFlag.val();
                request.has_cargo = $hasCargo.val();
                request.will_unload = $willUnload.val();
            }
        },
        order: [[1, 'desc'], [0, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        columns: [
            { data: 'sequence' },
            { data: 'eta_at' },
            { data: 'vessel_name' },
            { data: 'vessel_registration_no' },
            { data: 'vessel_flag' },
            { data: 'noti_no' },
            { data: 'pir_no' },
            { data: 'inspection_office' },
            { data: 'psm_port' },
            { data: 'post_inspection_port' },
            { data: 'berth_date' },
            { data: 'departure_date' },
            { data: 'has_cargo' },
            { data: 'will_unload' },
            { data: 'item_count' },
            { data: 'total_quantity_kg' },
            { data: 'total_value_amount' },
            { data: 'actions', orderable: false, searchable: false }
        ],
        columnDefs: [
            {
                targets: '_all',
                className: 'text-nowrap'
            },
            {
                targets: [0, 14, 15, 16],
                className: 'text-right'
            },
            {
                targets: [1, 10, 11],
                className: 'pps-data-date'
            },
            {
                targets: [2, 7, 8, 9],
                className: 'pps-data-description'
            },
            {
                targets: [3, 5, 6],
                className: 'pps-data-identifier'
            },
            {
                targets: [17],
                className: 'pps-data-actions'
            }
        ],
        language: tableLanguage
    });

    $('#search-filters-btn').on('click', function () {
        table.ajax.reload();
    });

    $('#clear-filters-btn').on('click', function () {
        $('#port-calls-filter-form')[0].reset();
        table.ajax.reload();
    });

});
</script>

<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>
