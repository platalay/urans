<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'admin']);
require_operational_records_read_request();
$operational_read_only = is_operational_records_read_only();
$risk_records_view = $operational_read_only && ($_GET['records'] ?? '') === 'risk';

$page_title = t('notification', 'notifications');
if ($risk_records_view) {
    $page_title = t('operational_records', 'risk');
}
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/css/custom.css')
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js?v=20260723'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js?v=20260723'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

$highlight_id = $_GET['highlight'] ?? ($_GET['notification_id'] ?? '');

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<?php if (!empty($_SESSION['success'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    Swal.fire({
        icon: 'success',
        title: <?php echo json_encode(t('notification', 'success_title')); ?>,
        html: <?php echo json_encode(h($_SESSION['success'])); ?>
    });
});
</script>
<?php unset($_SESSION['success']); ?>
<?php endif; ?>

<?php if (!empty($_SESSION['error'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    Swal.fire({
        icon: 'warning',
        title: <?php echo json_encode(t('notification', 'warning_title')); ?>,
        html: <?php echo json_encode(h($_SESSION['error'])); ?>
    });
});
</script>
<?php unset($_SESSION['error']); ?>
<?php endif; ?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h($page_title); ?></h1>

        <?php if (!$operational_read_only): ?>
        <a href="<?php echo url_for('/inspector/notification/add.php'); ?>"
           class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            <?php echo t('notification', 'add_notification'); ?>
        </a>
        <?php endif; ?>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo $risk_records_view ? h($page_title) : t('notification', 'notification_list'); ?>
            </h6>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover"
                       id="notificationsTable" data-actions-column="11"
                       width="100%"
                       cellspacing="0">

                    <thead>
                        <tr>
                            <th><?php echo t('notification', 'date'); ?></th>
                            <th><?php echo t('notification', 'time'); ?></th>
                            <th><?php echo t('notification', 'vessel_name'); ?></th>
                            <th><?php echo h(t('operational_records', 'registry_no')); ?></th>
                            <th><?php echo t('notification', 'activity'); ?></th>
                            <th><?php echo t('notification', 'vessel_risk'); ?></th>
                            <th><?php echo t('notification', 'risk'); ?></th>
                            <th><?php echo t('notification', 'weight'); ?></th>
                            <th><?php echo t('notification', 'port'); ?></th>
                            <th><?php echo t('notification', 'transhipment_control'); ?></th>
                            <th><?php echo t('notification', 'status'); ?></th>
                            <th style="width:150px;"><?php echo t('notification', 'actions'); ?></th>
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
$(document).ready(function () {
    const highlightId = "<?php echo h($highlight_id); ?>";
    let highlightHandled = false;

    UransDataTables.create('#notificationsTable', {
        processing: true,
        serverSide: true,
        searchDelay: 400,
        ajax: {
            url: "<?php echo url_for('/inspector/notification/data.php'); ?>",
            type: 'POST',
            data: function (request) {
                request.highlight_id = highlightId;
                request.records = <?php echo json_encode($risk_records_view ? 'risk' : 'notification'); ?>;
            }
        },
        order: [[0, 'desc'], [1, 'desc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        columns: [
            { data: 'notification_date' },
            { data: 'notification_time' },
            { data: 'vessel_name' },
            { data: 'registry_no' },
            { data: 'activity_html', orderable: false, searchable: false },
            { data: 'vessel_risk_html', orderable: false, searchable: false },
            { data: 'risk_html', orderable: false, searchable: false },
            { data: 'weight_html', orderable: false, searchable: false },
            { data: 'port_html', orderable: false, searchable: false },
            { data: 'transhipment_html', orderable: false, searchable: false },
            { data: 'status_html', orderable: false, searchable: false },
            { data: 'actions_html', orderable: false, searchable: false }
        ],
        language: {
            search: "<?php echo t('datatable', 'search'); ?>",
            lengthMenu: "<?php echo t('datatable', 'length_menu'); ?>",
            info: "<?php echo t('datatable', 'info'); ?>",
            infoEmpty: "<?php echo t('datatable', 'info_empty'); ?>",
            zeroRecords: "<?php echo t('datatable', 'zero_records'); ?>",
            paginate: {
                first: "<?php echo t('datatable', 'first'); ?>",
                last: "<?php echo t('datatable', 'last'); ?>",
                next: "<?php echo t('datatable', 'next'); ?>",
                previous: "<?php echo t('datatable', 'previous'); ?>"
            }
        },
        drawCallback: function () {
            if (highlightHandled || highlightId === "") {
                return;
            }

            const row = $("#row-" + highlightId);

            if (!row.length) {
                return;
            }

            highlightHandled = true;

            row[0].scrollIntoView({
                behavior: "smooth",
                block: "center"
            });

            setTimeout(function () {
                row.removeClass("table-warning");
            }, 3000);
        }
    });

$(document).on('submit', '.cancel-form', function (e) {
    e.preventDefault();

    const form = this;

    Swal.fire({
        title: <?php echo json_encode(t('notification', 'confirm_cancel_title')); ?>,
        html: <?php echo json_encode(t('notification', 'confirm_cancel_text')); ?>,
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: <?php echo json_encode(t('notification', 'confirm_cancel_confirm')); ?>,
        cancelButtonText: <?php echo json_encode(t('notification', 'confirm_cancel_cancel')); ?>,
        confirmButtonColor: "#dc3545",
        cancelButtonColor: "#6c757d",
        reverseButtons: true,
        focusCancel: true
    }).then((result) => {
        if (result.isConfirmed) {
            form.submit();
        }
    });
});

$(document).on('submit', '.delete-form', function (e) {
    e.preventDefault();

    const form = this;

    Swal.fire({
        title: <?php echo json_encode(t('notification', 'confirm_delete_title')); ?>,
        html: <?php echo json_encode(t('notification', 'confirm_delete_text')); ?>,
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: <?php echo json_encode(t('notification', 'confirm_delete_confirm')); ?>,
        cancelButtonText: <?php echo json_encode(t('notification', 'confirm_delete_cancel')); ?>,
        confirmButtonColor: "#dc3545",
        cancelButtonColor: "#6c757d",
        reverseButtons: true,
        focusCancel: true
    }).then((result) => {
        if (result.isConfirmed) {
            form.submit();
        }
    });
});

$(document).on('submit', '.complete-form', function (e) {
    e.preventDefault();

    const form = this;

    Swal.fire({
        title: <?php echo json_encode(t('notification', 'confirm_complete_title')); ?>,
        html: <?php echo json_encode(t('notification', 'confirm_complete_text')); ?>,
        icon: "question",
        showCancelButton: true,
        confirmButtonText: <?php echo json_encode(t('notification', 'confirm_complete_confirm')); ?>,
        cancelButtonText: <?php echo json_encode(t('notification', 'confirm_complete_cancel')); ?>,
        confirmButtonColor: "#28a745",
        cancelButtonColor: "#6c757d",
        reverseButtons: true,
        focusCancel: true
    }).then((result) => {
        if (result.isConfirmed) {
            form.submit();
        }
    });
});

});
</script>