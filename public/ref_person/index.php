<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['superuser', 'admin']);

$page_title = t('ref_person', 'page_title');
$show_top_search = false;
$show_notifications = true;

$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
];

$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js'),
];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('ref_person', 'page_title')); ?></h1>
            <p class="mb-0 text-muted"><?php echo h(t('ref_person', 'page_subtitle')); ?></p>
        </div>
        <a href="<?php echo url_for('/ref_person/create.php'); ?>" class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            <?php echo h(t('ref_person', 'add_person')); ?>
        </a>
    </div>

    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb bg-white shadow-sm py-2 px-3">
            <li class="breadcrumb-item"><a href="<?php echo url_for('/index.php'); ?>"><?php echo h(t('ref_person', 'breadcrumb_home')); ?></a></li>
            <li class="breadcrumb-item"><?php echo h(t('ref_person', 'breadcrumb_master_data')); ?></li>
            <li class="breadcrumb-item active" aria-current="page"><?php echo h(t('ref_person', 'page_title')); ?></li>
        </ol>
    </nav>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('ref_person', 'filter')); ?></h6>
        </div>
        <div class="card-body">
            <form id="refPersonFilterForm" class="mb-0" onsubmit="return false;">
                <div class="form-row">
                    <div class="form-group col-md-3">
                        <label for="filterPersonType"><?php echo h(t('ref_person', 'person_type')); ?></label>
                        <select id="filterPersonType" class="form-control form-control-sm">
                            <option value=""><?php echo h(t('ref_person', 'all_types')); ?></option>
                            <option value="OFFICER"><?php echo h(t('ref_person', 'officer')); ?></option>
                            <option value="OPERATOR"><?php echo h(t('ref_person', 'operator')); ?></option>
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        <label for="filterStatus"><?php echo h(t('ref_person', 'status')); ?></label>
                        <select id="filterStatus" class="form-control form-control-sm">
                            <option value=""><?php echo h(t('ref_person', 'all_status')); ?></option>
                            <option value="1"><?php echo h(t('ref_person', 'active')); ?></option>
                            <option value="0"><?php echo h(t('ref_person', 'inactive')); ?></option>
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label for="filterKeyword"><?php echo h(t('ref_person', 'keyword')); ?></label>
                        <input
                            type="text"
                            id="filterKeyword"
                            class="form-control form-control-sm"
                            placeholder="<?php echo h(t('ref_person', 'keyword_placeholder')); ?>"
                        >
                    </div>
                    <div class="form-group col-md-2 d-flex align-items-end">
                        <button type="button" id="btnFilter" class="btn btn-primary btn-sm mr-2 w-50"><?php echo h(t('ref_person', 'filter')); ?></button>
                        <button type="button" id="btnReset" class="btn btn-light btn-sm border w-50"><?php echo h(t('ref_person', 'reset')); ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('ref_person', 'page_title')); ?></h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="refPersonTable" data-internal-id-column="0" data-actions-column="7" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th><?php echo h(t('ref_person', 'id')); ?></th>
                            <th><?php echo h(t('ref_person', 'person_type')); ?></th>
                            <th><?php echo h(t('ref_person', 'full_name')); ?></th>
                            <th><?php echo h(t('ref_person', 'organization_name')); ?></th>
                            <th><?php echo h(t('ref_person', 'phone_number')); ?></th>
                            <th><?php echo h(t('ref_person', 'status')); ?></th>
                            <th><?php echo h(t('ref_person', 'updated_at')); ?></th>
                            <th><?php echo h(t('ref_person', 'actions')); ?></th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    <form id="refPersonCsrfHolder" class="d-none">
        <?php echo csrf_field(); ?>
    </form>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(document).ready(function () {
    const $csrfInput = $('#refPersonCsrfHolder').find('input[type="hidden"]');
    const csrfName = $csrfInput.attr('name');
    const csrfValue = $csrfInput.val();

    function shouldReloadAfterCrudSuccess() {
        const params = new URLSearchParams(window.location.search);
        const success = params.get('success');
        const action = String(params.get('action') || '').toLowerCase();

        return success === '1' && (action === 'create' || action === 'update');
    }

    function clearCrudSuccessParams() {
        const url = new URL(window.location.href);
        url.searchParams.delete('success');
        url.searchParams.delete('action');
        window.history.replaceState({}, document.title, url.pathname + url.search);
    }

    const table = $.fn.dataTable.isDataTable('#refPersonTable')
        ? $('#refPersonTable').DataTable()
        : UransDataTables.create('#refPersonTable', {
            processing: true,
            serverSide: true,
            searching: false,
            order: [[2, 'asc'], [0, 'asc']],
            pageLength: 10,
            lengthMenu: [10, 25, 50, 100],
            ajax: {
                url: "<?php echo url_for('/ref_person/datatables.php'); ?>",
                type: 'POST',
                data: function (d) {
                    d.person_type = $('#filterPersonType').val();
                    d.is_active = $('#filterStatus').val();
                    d.search = d.search || {};
                    d.search.value = $('#filterKeyword').val();
                },
                error: function () {
                    Swal.fire({
                        icon: 'error',
                        title: <?php echo json_encode(t('ref_person', 'load_failed')); ?>
                    });
                }
            },
            columns: [
                { data: 'id' },
                { data: 'person_type', orderable: true, searchable: false },
                { data: 'full_name' },
                { data: 'organization_name' },
                { data: 'phone_number' },
                { data: 'status', orderable: true, searchable: false },
                { data: 'updated_at' },
                { data: 'actions', orderable: false, searchable: false }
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
            }
        });

    if (shouldReloadAfterCrudSuccess()) {
        table.ajax.reload(null, false);
        clearCrudSuccessParams();
    }

    $('#btnFilter').on('click', function () {
        table.ajax.reload(null, false);
    });

    $('#filterKeyword').on('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
            table.ajax.reload(null, false);
        }
    });

    $('#btnReset').on('click', function () {
        $('#filterPersonType').val('');
        $('#filterStatus').val('');
        $('#filterKeyword').val('');
        table.ajax.reload(null, false);
    });

    $(document).on('click', '.js-toggle-person-status', function (event) {
        event.preventDefault();

        const $button = $(this);
        const id = $button.data('id');
        const action = String($button.data('action') || '');

        const isDeactivate = action === 'deactivate';

        Swal.fire({
            title: isDeactivate
                ? <?php echo json_encode(t('ref_person', 'confirm_deactivate_title')); ?>
                : <?php echo json_encode(t('ref_person', 'confirm_activate_title')); ?>,
            text: isDeactivate
                ? <?php echo json_encode(t('ref_person', 'confirm_deactivate_text')); ?>
                : <?php echo json_encode(t('ref_person', 'confirm_activate_text')); ?>,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: isDeactivate ? '#d33' : '#28a745',
            cancelButtonColor: '#6c757d',
            confirmButtonText: isDeactivate
                ? <?php echo json_encode(t('ref_person', 'confirm_button_deactivate')); ?>
                : <?php echo json_encode(t('ref_person', 'confirm_button_activate')); ?>,
            cancelButtonText: <?php echo json_encode(t('ref_person', 'cancel')); ?>
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            const payload = {
                action: action,
                id: id
            };
            payload[csrfName] = csrfValue;

            $.ajax({
                url: "<?php echo url_for('/ref_person/process.php'); ?>",
                method: 'POST',
                dataType: 'json',
                data: payload,
                success: function (response) {
                    if (response && response.success) {
                        Swal.fire({
                            icon: 'success',
                            title: response.message || <?php echo json_encode(t('common', 'save')); ?>,
                            timer: 1500,
                            showConfirmButton: false
                        });
                        table.ajax.reload(null, false);
                        return;
                    }

                    Swal.fire({
                        icon: 'warning',
                        title: (response && response.message)
                            ? response.message
                            : <?php echo json_encode(t('ref_person', 'invalid_request')); ?>
                    });
                },
                error: function (xhr) {
                    let message = <?php echo json_encode(t('ref_person', 'invalid_request')); ?>;

                    if (xhr.responseJSON && xhr.responseJSON.message) {
                        message = xhr.responseJSON.message;
                    }

                    Swal.fire({
                        icon: 'error',
                        title: message
                    });
                }
            });
        });
    });
});
</script>
