<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);
require_operational_records_read_request();
$operational_read_only = is_operational_records_read_only();

$page_title = t('notification_port', 'page_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/sweetalert2/sweetalert2.min.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js?v=20260723'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js?v=20260723'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$table_language = [
    'lengthMenu' => t('datatable', 'length_menu'),
    'zeroRecords' => t('datatable', 'zero_records'),
    'emptyTable' => t('notification_port', 'empty_state'),
    'loadingRecords' => t('notification_port', 'table_loading'),
    'processing' => t('notification_port', 'table_processing'),
    'info' => t('datatable', 'info'),
    'infoEmpty' => t('datatable', 'info_empty'),
    'infoFiltered' => t('notification_port', 'table_info_filtered'),
    'search' => t('datatable', 'search'),
    'aria' => [
        'sortAscending' => t('notification_port', 'table_sort_ascending'),
        'sortDescending' => t('notification_port', 'table_sort_descending')
    ],
    'paginate' => [
        'first' => t('datatable', 'first'),
        'last' => t('datatable', 'last'),
        'next' => t('datatable', 'next'),
        'previous' => t('datatable', 'previous')
    ]
];

$language_menu_labels = [
    'th' => [
        'original' => t('topbar', 'thai_language'),
        'label' => t('notification_port', 'language_th')
    ],
    'en' => [
        'original' => t('topbar', 'english_language'),
        'label' => t('notification_port', 'language_en')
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
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('notification_port', 'page_title')); ?></h1>

        <?php if (!$operational_read_only): ?>
        <a href="<?php echo url_for('/inspector/notification/select_task.php?task=notification_port'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            <?php echo h(t('notification_task_selection', 'add')); ?>
        </a>
        <?php endif; ?>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'table_title')); ?>
            </h6>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover"
                       id="notificationPortTable" data-internal-id-column="0" data-actions-column="12"
                       width="100%"
                       cellspacing="0">

                    <thead>
                        <tr>
                            <th><?php echo h(t('notification_port', 'record_id')); ?></th>
                            <th><?php echo h(t('notification_port', 'notification_id')); ?></th>
                            <th><?php echo h(t('notification_port', 'order')); ?></th>
                            <th><?php echo h(t('notification_port', 'vessel_name')); ?></th>
                            <th><?php echo h(t('notification_port', 'registry_no')); ?></th>
                            <th><?php echo h(t('notification_port', 'port')); ?></th>
                            <th><?php echo h(t('notification_port', 'province')); ?></th>
                            <th><?php echo h(t('notification_port', 'arrival_date')); ?></th>
                            <th><?php echo h(t('notification_port', 'arrival_time')); ?></th>
                            <th><?php echo h(t('notification_port', 'unloading_date')); ?></th>
                            <th><?php echo h(t('notification_port', 'unloading_time')); ?></th>
                            <th><?php echo h(t('notification_port', 'remark')); ?></th>
                            <th style="width:150px;"><?php echo h(t('common', 'actions')); ?></th>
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
    const languageMenuLabels = <?php echo json_encode($language_menu_labels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    // Keep language-menu translations local to this page, not the shared Topbar.
    document.querySelectorAll('[aria-labelledby="languageDropdown"] a').forEach(function (link) {
        const translation = languageMenuLabels[new URL(link.href).searchParams.get('lang')];
        if (translation) {
            link.textContent = link.textContent.replace(translation.original, translation.label);
        }
    });

    const table = UransDataTables.create('#notificationPortTable', {
        processing: true,
        serverSide: true,
        searchDelay: 350,
        ajax: {
            url: "<?php echo url_for('/inspector/notification_port/data.php'); ?>",
            type: 'POST'
        },
        order: [[1, 'asc'], [2, 'asc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        columns: [
            { data: 'id' },
            { data: 'notification_id' },
            { data: 'port_order' },
            { data: 'vessel_name' },
            { data: 'registry_no' },
            { data: 'port_name', orderable: true, searchable: true },
            { data: 'province' },
            { data: 'arrival_date' },
            { data: 'arrival_time' },
            { data: 'unloading_date' },
            { data: 'unloading_time' },
            { data: 'remark' },
            { data: 'actions', orderable: false, searchable: false }
        ],
        language: tableLanguage
    });

    $(document).on('click', '#notificationPortTable .delete-link', function (e) {
        e.preventDefault();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?php echo h(t('notification_port', 'delete_confirm_title')); ?>",
            html: "<?php echo h(t('notification_port', 'delete_confirm')); ?>",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: "<?php echo h(t('notification_port', 'delete_confirm_button')); ?>",
            cancelButtonText: "<?php echo h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });

    $(window).on('focus', function () {
        table.ajax.reload(null, false);
    });
});
</script>