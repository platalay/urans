<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

$errors = [];
$id = $_GET['id'] ?? '';

if ($id === '' || !is_numeric($id)) {
    redirect_to(url_for('/admin/users/index.php'));
}

$user = User::find_by_id((int) $id);

if (!$user) {
    redirect_to(url_for('/admin/users/index.php'));
}

if (is_post_request()) {
    if (!csrf_verify()) {
        $errors[] = t('users', 'invalid_csrf');
    }

    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($new_password === '') {
        $errors[] = t('users', 'new_password_required');
    }

    if ($confirm_password === '') {
        $errors[] = t('users', 'confirm_password_required');
    }

    if ($new_password !== '' && $confirm_password !== '' && $new_password !== $confirm_password) {
        $errors[] = t('users', 'password_mismatch');
    }

    if (empty($errors)) {
        $hash = password_hash($new_password, PASSWORD_DEFAULT);

        try {
            $result = User::update((int) $id, ['password_hash' => $hash]);
            if ($result) {
                Audit::log('USER_PASSWORD_RESET', 'users', (int) $id, 'User password reset');
                redirect_to(url_for('/admin/users/index.php'));
            } else {
                $errors[] = t('users', 'failed_reset_password');
            }
        } catch (Exception $e) {
            $errors[] = sprintf(t('users', 'error_reset_password'), $e->getMessage());
        }
    }
}

$page_title = t('users', 'reset_password');
$show_top_search = false;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('users', 'reset_password')); ?></h1>
        <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary btn-sm">
            <?php echo h(t('users', 'back_to_users')); ?>
        </a>
    </div>

    <?php if (!empty($errors)) { ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error) { ?>
                    <li><?php echo h($error); ?></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('users', 'reset_password_for_user')); ?></h6>
        </div>
        <div class="card-body">
            <p class="mb-4">
                <strong><?php echo h(t('users', 'label_username')); ?></strong> <?php echo h($user['username']); ?><br>
                <strong><?php echo h(t('users', 'label_full_name')); ?></strong> <?php echo h($user['full_name']); ?>
            </p>

            <form action="<?php echo url_for('/admin/users/reset_password.php?id=' . h($id)); ?>" method="post">
                <?php echo csrf_field(); ?>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'new_password')); ?></label>
                        <input type="password"
                               name="new_password"
                               class="form-control">
                    </div>
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'confirm_password')); ?></label>
                        <input type="password"
                               name="confirm_password"
                               class="form-control">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><?php echo h(t('users', 'reset_password_button')); ?></button>
                <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary"><?php echo h(t('users', 'cancel')); ?></a>
            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
