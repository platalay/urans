<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

$users = User::find_all();

$page_title = t('users', 'page_title_admin');
$show_top_search = false;
$show_notifications = true;
$extra_css = [
    url_for('/assets/datatables/dataTables.bootstrap4.min.css')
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

    <?php $flash_message = get_flash_message(); ?>
    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-success">
            <?php echo h($flash_message); ?>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('users', 'users')); ?></h6>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover" id="usersTable" width="100%" cellspacing="0">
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
                    <tbody>
                        <?php foreach ($users as $user) { ?>
                            <tr>
                                <td><?php echo h($user['id']); ?></td>
                                <td><?php echo h($user['username']); ?></td>
                                <td><?php echo h($user['full_name']); ?></td>
                                <td><?php echo h($user['role']); ?></td>
                                <td><?php echo h($user['email']); ?></td>
                                <td><?php echo ((int)$user['is_active'] === 1) ? h(t('users', 'active')) : h(t('users', 'inactive')); ?></td>
                                <td><?php echo h($user['created_at']); ?></td>
                                <td class="text-nowrap">
                                    <a class="btn btn-sm btn-warning"
                                    href="<?php echo url_for('/admin/users/edit.php?id=' . h($user['id'])); ?>">
                                        <i class="fas fa-edit"></i>
                                    </a>

                                    <a class="btn btn-sm btn-info"
                                    href="<?php echo url_for('/admin/users/reset_password.php?id=' . h($user['id'])); ?>">
                                        <i class="fas fa-key"></i>
                                    </a>

                                    <form action="<?php echo url_for('/admin/users/delete.php'); ?>" method="post" class="d-inline delete-user-form">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo h($user['id']); ?>">
                                        <button type="submit" class="btn btn-sm btn-danger delete-user-btn" data-username="<?php echo h($user['username']); ?>">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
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
$(document).ready(function () {
    $('#usersTable').DataTable({
        order: [[0, 'asc']],
        pageLength: 25,
        lengthMenu: [10, 25, 50, 100],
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

    $('.delete-user-form').on('submit', function (e) {
            e.preventDefault();

            const $form = $(this);
            const username = $form.find('.delete-user-btn').data('username');
            const htmlEscape = function (value) {
                return String(value)
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/\"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            };

            Swal.fire({
                title: "<?= h(t('users', 'delete_user_title')); ?>",
                html: <?= json_encode(t('users', 'delete_user_text')); ?>.replace('%s', htmlEscape(username)),
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                cancelButtonColor: '#6c757d',
                confirmButtonText: "<?= h(t('users', 'delete_confirm')); ?>",
                cancelButtonText: "<?= h(t('users', 'cancel')); ?>"
            }).then(function (result) {
                if (result.isConfirmed) {
                    $form.off('submit').submit();
                }
            });
        });
});
</script>
