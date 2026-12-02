<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'admin']);
require_operational_records_read_request();
$operational_read_only = is_operational_records_read_only();

$page_title = t('preliminary_weight', 'page_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css')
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

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('preliminary_weight', 'page_title')); ?></h1>

        <?php if (!$operational_read_only): ?>
        <a href="<?php echo url_for('/inspector/notification/select_task.php?task=preliminary_weight'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            <?php echo h(t('notification_task_selection', 'add')); ?>
        </a>
        <?php endif; ?>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('preliminary_weight', 'list_title')); ?>
            </h6>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover"
                       id="preliminaryWeightTable" data-internal-id-column="0" data-actions-column="12"
                       width="100%"
                       cellspacing="0">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th><?php echo h(t('preliminary_weight', 'notification_id')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'assessment_date')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'vessel_name')); ?></th>
                            <th><?php echo h(t('operational_records', 'registry_no')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'importer')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'cc_weight_kg')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'estimated_weight_kg')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'excess_weight_kg')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'excess_percent')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'assessor')); ?></th>
                            <th><?php echo h(t('preliminary_weight', 'remark')); ?></th>
                            <th style="width: 180px;"><?php echo h(t('common', 'actions')); ?></th>
                        </tr>
                    </thead>
                    <tbody></tbody>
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
$(function () {
    const tableLanguage = <?php echo $table_language_js; ?>;

    const table = UransDataTables.create('#preliminaryWeightTable', {
        processing: true,
        serverSide: true,
        searchDelay: 350,
        ajax: {
            url: "<?php echo url_for('/inspector/preliminary_weight/data.php'); ?>",
            type: 'POST'
        },
        order: [[0, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        columns: [
            { data: 'id' },
            { data: 'notification_id' },
            { data: 'assessment_date' },
            { data: 'vessel_name' },
            { data: 'registry_no' },
            { data: 'importer_names' },
            { data: 'cc_weight_kg' },
            { data: 'estimated_weight_kg' },
            { data: 'excess_weight_kg' },
            { data: 'excess_percent' },
            { data: 'assessor_names' },
            { data: 'remark' },
            { data: 'actions', orderable: false, searchable: false }
        ],
        columnDefs: [
            {
                targets: [0, 1, 6, 7, 8, 9],
                className: 'text-right'
            },
            {
                targets: [3, 4],
                className: 'text-nowrap'
            }
        ],
        language: tableLanguage
    });

    $('#preliminaryWeightTable').on('click', '.delete-link', function (e) {
        e.preventDefault();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?php echo h(t('preliminary_weight', 'delete_confirm_title')); ?>",
            html: "<?php echo h(t('preliminary_weight', 'delete_confirm')); ?>",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: "<?php echo h(t('preliminary_weight', 'delete_confirm_button')); ?>",
            cancelButtonText: "<?php echo h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });

    // Keep list fresh when user returns after add/edit/view.
    $(window).on('focus', function () {
        table.ajax.reload(null, false);
    });
});
</script>
