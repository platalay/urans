<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

$page_title = t('users', 'page_title_admin');
$show_top_search = false;
$show_notifications = true;
$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css'),
    url_for('/assets/css/user-management.css')
];
$extra_js = [
    url_for('/assets/datatables/jquery.dataTables.min.js'),
    url_for('/assets/datatables/dataTables.bootstrap4.min.js'),
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('users', 'page_title')); ?></h1>
        <a href="<?php echo url_for('/admin/users/new.php'); ?>" class="btn btn-primary btn-sm shadow-sm">
            <i class="fas fa-plus fa-sm text-white-50"></i>
            <?php echo h(t('users', 'add_new_user')); ?>
        </a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('users', 'filter')); ?></h6>
        </div>
        <div class="card-body">
            <form id="usersFilterForm" class="mb-0" onsubmit="return false;">
                <div class="form-row">
                    <div class="form-group col-md-3">
                        <label for="filterStatus"><?php echo h(t('users', 'status')); ?></label>
                        <select id="filterStatus" class="form-control form-control-sm">
                            <option value=""><?php echo h(t('users', 'all_status')); ?></option>
                            <option value="1"><?php echo h(t('users', 'active')); ?></option>
                            <option value="0"><?php echo h(t('users', 'inactive')); ?></option>
                        </select>
                    </div>
                    <div class="form-group col-md-3 d-flex align-items-end">
                        <button type="button" id="btnFilter" class="btn btn-primary btn-sm mr-2 w-50"><?php echo h(t('users', 'filter')); ?></button>
                        <button type="button" id="btnReset" class="btn btn-light btn-sm border w-50"><?php echo h(t('users', 'reset')); ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <form id="usersCsrfHolder" class="d-none">
        <?php echo csrf_field(); ?>
    </form>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('users', 'users')); ?></h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="usersTable" data-internal-id-column="0" data-actions-column="7" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th><?php echo h(t('users', 'id')); ?></th>
                            <th><?php echo h(t('users', 'username')); ?></th>
                            <th><?php echo h(t('users', 'full_name')); ?></th>
                            <th><?php echo h(t('users', 'role')); ?></th>
                            <th><?php echo h(t('users', 'email')); ?></th>
                            <th><?php echo h(t('users', 'status')); ?></th>
                            <th><?php echo h(t('users', 'created_at')); ?></th>
                            <th><?php echo h(t('common', 'actions')); ?></th>
                        </tr>
                    </thead>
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
    const $csrfInput = $('#usersCsrfHolder').find('input[type="hidden"]');
    const csrfName = $csrfInput.attr('name');
    const csrfValue = $csrfInput.val();

    const table = $.fn.dataTable.isDataTable('#usersTable')
        ? $('#usersTable').DataTable()
        : UransDataTables.create('#usersTable', {
        processing: true,
        serverSide: true,
        order: [[0, 'asc']],
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        ajax: {
            url: "<?php echo url_for('/admin/users/datatables.php'); ?>",
            type: 'POST',
            data: function (d) {
                d.is_active = $('#filterStatus').val();
            },
            error: function () {
                Swal.fire({
                    icon: 'error',
                    title: <?php echo json_encode(t('users', 'unable_load_users')); ?>
                });
            }
        },
        columns: [
            { data: 'id' },
            { data: 'username' },
            { data: 'full_name' },
            { data: 'role' },
            { data: 'email' },
            { data: 'status', orderable: true, searchable: false },
            { data: 'created_at' },
            { data: 'actions', orderable: false, searchable: false }
        ],
        language: {
            search: "<?= t('datatable', 'search'); ?>",
            lengthMenu: "<?= t('datatable', 'length_menu'); ?>",
            info: "<?= t('datatable', 'info'); ?>",
            infoEmpty: "<?= t('datatable', 'info_empty'); ?>",
            zeroRecords: "<?= t('datatable', 'zero_records'); ?>",
            paginate: {
                first: "<?= t('datatable', 'first'); ?>",
                last: "<?= t('datatable', 'last'); ?>",
                next: "<?= t('datatable', 'next'); ?>",
                previous: "<?= t('datatable', 'previous'); ?>"
            }
        }
    });

    $('#btnFilter').on('click', function () {
        table.ajax.reload(null, false);
    });

    $('#btnReset').on('click', function () {
        $('#filterStatus').val('');
        table.ajax.reload(null, false);
    });

    $(document).on('click', '.js-toggle-user-status', function (e) {
        e.preventDefault();

        const $button = $(this);
        const id = parseInt($button.data('id'), 10) || 0;
        const username = String($button.data('username') || '');
        const action = String($button.data('action') || '');

        if (id <= 0 || (action !== 'deactivate' && action !== 'reactivate')) {
            return;
        }

        const htmlEscape = function (value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/\"/g, '&quot;')
                .replace(/'/g, '&#39;');
        };

        const isDeactivate = action === 'deactivate';

        Swal.fire({
            title: isDeactivate
                ? "<?= h(t('users', 'deactivate_user_title')); ?>"
                : "<?= h(t('users', 'reactivate_user_title')); ?>",
            html: (isDeactivate
                ? <?= json_encode(t('users', 'deactivate_user_text')); ?>
                : <?= json_encode(t('users', 'reactivate_user_text')); ?>).replace('%s', htmlEscape(username)),
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: isDeactivate ? '#d33' : '#28a745',
            cancelButtonColor: '#6c757d',
            confirmButtonText: isDeactivate
                ? "<?= h(t('users', 'deactivate_confirm')); ?>"
                : "<?= h(t('users', 'reactivate_confirm')); ?>",
            cancelButtonText: "<?= h(t('users', 'cancel')); ?>"
        }).then(function (result) {
            if (!result.isConfirmed) {
                return;
            }

            const payload = {
                id: id,
                action: action
            };
            payload[csrfName] = csrfValue;

            $.ajax({
                url: "<?php echo url_for('/admin/users/delete.php'); ?>",
                method: 'POST',
                dataType: 'json',
                data: payload,
                success: function (response) {
                    if (response && response.success) {
                        Swal.fire({
                            icon: 'success',
                            title: response.message,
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
                            : <?= json_encode(t('users', 'unable_change_status')); ?>
                    });
                },
                error: function (xhr) {
                    let message = <?= json_encode(t('users', 'unable_change_status')); ?>;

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
