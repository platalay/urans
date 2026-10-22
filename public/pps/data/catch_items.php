<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin']);

$page_title = t('pps', 'catch_items_title');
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
            <h1 class="h3 mb-1 text-gray-800"><?= h(t('pps', 'catch_items_title')); ?></h1>
            <p class="mb-0 text-muted"><?= h(t('pps', 'catch_items_description')); ?></p>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'filter')); ?></h6>
        </div>

        <div class="card-body">
            <form id="catch-items-filter-form" onsubmit="return false;">
                <div class="form-row">
                    <div class="form-group col-md-2">
                        <label for="eta-from"><?= h(t('pps', 'eta_from')); ?></label>
                        <input type="date" class="form-control" id="eta-from" name="eta_from">
                    </div>

                    <div class="form-group col-md-2">
                        <label for="eta-to"><?= h(t('pps', 'eta_to')); ?></label>
                        <input type="date" class="form-control" id="eta-to" name="eta_to">
                    </div>

                    <div class="form-group col-md-3">
                        <label for="vessel-name"><?= h(t('pps', 'vessel_name')); ?></label>
                        <input type="text" class="form-control" id="vessel-name" name="vessel_name" maxlength="200">
                    </div>

                    <div class="form-group col-md-3">
                        <label for="species-name"><?= h(t('pps', 'species_name')); ?></label>
                        <input type="text" class="form-control" id="species-name" name="species_name" maxlength="200">
                    </div>

                    <div class="form-group col-md-2">
                        <label for="import-batch-id"><?= h(t('pps', 'import_batch_id')); ?></label>
                        <input type="number" min="1" step="1" class="form-control" id="import-batch-id" name="import_batch_id">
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
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('pps', 'catch_items_title')); ?></h6>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table data-internal-id-column="0" data-actions-column="12" class="table table-bordered table-hover table-sm w-100" id="catch-items-table" cellspacing="0">
                    <thead>
                        <tr>
                            <th><?= h(t('pps', 'sequence')); ?></th>
                            <th><?= h(t('pps', 'eta')); ?></th>
                            <th><?= h(t('pps', 'vessel_name')); ?></th>
                            <th><?= h(t('pps', 'vessel_registration_no')); ?></th>
                            <th><?= h(t('pps', 'noti_no')); ?></th>
                            <th><?= h(t('pps', 'pir_no')); ?></th>
                            <th><?= h(t('pps', 'line_no')); ?></th>
                            <th><?= h(t('pps', 'fishery_product')); ?></th>
                            <th><?= h(t('pps', 'species_name')); ?></th>
                            <th><?= h(t('pps', 'quantity_kg')); ?></th>
                            <th><?= h(t('pps', 'value_amount')); ?></th>
                            <th><?= h(t('pps', 'import_batch_id')); ?></th>
                            <th><?= h(t('pps', 'view_port_call')); ?></th>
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
    const $vesselName = $('#vessel-name');
    const $speciesName = $('#species-name');
    const $importBatchId = $('#import-batch-id');

    const table = UransDataTables.create('#catch-items-table', {
        processing: true,
        serverSide: true,
        autoWidth: false,
        searchDelay: 400,
        ajax: {
            url: "<?php echo url_for('/pps/data/catch_items_data.php'); ?>",
            type: 'POST',
            data: function (request) {
                request.eta_from = $etaFrom.val();
                request.eta_to = $etaTo.val();
                request.vessel_name = $vesselName.val();
                request.species_name = $speciesName.val();
                request.import_batch_id = $importBatchId.val();
            }
        },
        order: [[1, 'desc'], [6, 'asc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        columns: [
            { data: 'sequence' },
            { data: 'eta_at' },
            { data: 'vessel_name' },
            { data: 'vessel_registration_no' },
            { data: 'noti_no' },
            { data: 'pir_no' },
            { data: 'line_no' },
            { data: 'fishery_product' },
            { data: 'species_name' },
            { data: 'quantity_kg' },
            { data: 'value_amount' },
            { data: 'import_batch_id', visible: false },
            { data: 'actions', orderable: false, searchable: false }
        ],
        columnDefs: [
            {
                targets: [0, 6, 9, 10, 11],
                className: 'text-right'
            },
            {
                targets: '_all',
                className: 'text-nowrap'
            },
            {
                targets: [1],
                className: 'pps-data-date'
            },
            {
                targets: [2, 7, 8],
                className: 'pps-data-description'
            },
            {
                targets: [3, 4, 5],
                className: 'pps-data-identifier'
            },
            {
                targets: [12],
                className: 'pps-data-actions'
            }
        ],
        language: tableLanguage
    });

    $('#search-filters-btn').on('click', function () {
        table.ajax.reload();
    });

    $('#clear-filters-btn').on('click', function () {
        $('#catch-items-filter-form')[0].reset();
        table.ajax.reload();
    });

});
</script>

<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>
