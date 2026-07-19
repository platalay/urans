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

$countries = Country::find_all();

$form_values = [
    'username' => $user['username'] ?? '',
    'full_name' => $user['full_name'] ?? '',
    'email' => $user['email'] ?? '',
    'role' => $user['role'] ?? '',
    'country_id' => $user['country_id'] ?? '',
    'is_active' => $user['is_active'] ?? '1',
];

if (is_post_request()) {
    if (!csrf_verify()) {
        $errors[] = t('users', 'invalid_csrf');
    }

    $form_values = [
        'username' => trim($_POST['username'] ?? ''),
        'full_name' => trim($_POST['full_name'] ?? ''),
        'email' => trim($_POST['email'] ?? ''),
        'role' => $_POST['role'] ?? '',
        'country_id' => $_POST['country_id'] ?? '',
        'is_active' => $_POST['is_active'] ?? '1',
    ];

    if ($form_values['username'] === '') {
        $errors[] = t('users', 'username_required');
    }

    if ($form_values['role'] === '') {
        $errors[] = t('users', 'role_required');
    }

    if ($form_values['email'] !== '' && strtolower($form_values['email']) !== strtolower($user['email'] ?? '')) {
        $existing_user = User::find_by_email($form_values['email']);
        if ($existing_user && (int) $existing_user->id !== (int) $id) {
            $errors[] = t('users', 'email_exists');
        }
    }

    if (empty($errors)) {
        $args = [
            'username' => $form_values['username'],
            'full_name' => $form_values['full_name'],
            'email' => $form_values['email'],
            'role' => $form_values['role'],
            'country_id' => ($form_values['country_id'] === '') ? null : (int) $form_values['country_id'],
            'is_active' => $form_values['is_active'],
        ];

        try {
            $result = User::update((int) $id, $args);
            if ($result) {
                Audit::log('USER_UPDATE', 'users', (int) $id, 'User updated');
                NotificationService::dispatch('USER_UPDATE', [
                    'actor_id' => $session->get_user_id(),
                    'message'  => 'แก้ไขข้อมูลผู้ใช้งาน: ' . ($args['full_name'] ?? $args['username'] ?? 'Unknown User')
                ]);
                redirect_to(url_for('/admin/users/index.php'));
            } else {
                $errors[] = t('users', 'failed_update');
            }
        } catch (Exception $e) {
            $errors[] = sprintf(t('users', 'error_update'), $e->getMessage());
        }
    }
}

$page_title = t('users', 'edit_user');
$show_top_search = false;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('users', 'edit_user')); ?></h1>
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
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('users', 'update_user')); ?></h6>
        </div>
        <div class="card-body">
            <form action="<?php echo url_for('/admin/users/edit.php?id=' . h($id)); ?>" method="post">

                <?php echo csrf_field(); ?>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'username')); ?></label>
                        <input type="text"
                               name="username"
                               class="form-control"
                               value="<?php echo h($form_values['username']); ?>"
                               required>
                    </div>
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'full_name')); ?></label>
                        <input type="text"
                               name="full_name"
                               class="form-control"
                               value="<?php echo h($form_values['full_name']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'email')); ?></label>
                        <input type="email"
                               name="email"
                               class="form-control"
                               value="<?php echo h($form_values['email']); ?>">
                    </div>
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'role')); ?></label>
                        <select name="role" class="form-control">
                            <option value="superuser" <?php echo (($form_values['role'] ?? '') === 'superuser') ? 'selected' : ''; ?>><?php echo h(t('users', 'role_superuser')); ?></option>
                            <option value="admin" <?php echo (($form_values['role'] ?? '') === 'admin') ? 'selected' : ''; ?>><?php echo h(t('users', 'role_admin')); ?></option>
                            <option value="inspector" <?php echo (($form_values['role'] ?? '') === 'inspector') ? 'selected' : ''; ?>><?php echo h(t('users', 'role_inspector')); ?></option>
                            <option value="liaison" <?php echo (($form_values['role'] ?? '') === 'liaison') ? 'selected' : ''; ?>><?php echo h(t('users', 'role_liaison')); ?></option>
                            <option value="neighboring" <?php echo (($form_values['role'] ?? '') === 'neighboring') ? 'selected' : ''; ?>><?php echo h(t('users', 'neighboring_user')); ?></option>
                            <option value="international" <?php echo (($form_values['role'] ?? '') === 'international') ? 'selected' : ''; ?>><?php echo h(t('users', 'international_org')); ?></option>
                            <option value="executive" <?php echo (($form_values['role'] ?? '') === 'executive') ? 'selected' : ''; ?>><?php echo h(t('users', 'executive_monitor')); ?></option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'country')); ?></label>
                        <select name="country_id" class="form-control">
                            <option value=""><?php echo h(t('users', 'no_country')); ?></option>

                            <?php foreach ($countries as $country) { ?>
                                <?php if ((int) $country['is_active'] !== 1) { continue; } ?>

                                <option value="<?php echo h($country['id']); ?>"
                                    <?php echo (($form_values['country_id'] ?? '') == $country['id']) ? 'selected' : ''; ?>>
                                    <?php echo h($country['country_name_en'] . ' (' . $country['country_code'] . ')'); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'status')); ?></label>
                        <select name="is_active" class="form-control">
                            <option value="1" <?php echo (($form_values['is_active'] ?? '1') === '1') ? 'selected' : ''; ?>><?php echo h(t('users', 'active')); ?></option>
                            <option value="0" <?php echo (($form_values['is_active'] ?? '1') === '0') ? 'selected' : ''; ?>><?php echo h(t('users', 'inactive')); ?></option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><?php echo h(t('users', 'update_user_button')); ?></button>
                <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary"><?php echo h(t('users', 'cancel')); ?></a>

            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
