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
        $errors[] = 'Invalid CSRF token.';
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
        $errors[] = 'Username is required.';
    }

    if ($form_values['role'] === '') {
        $errors[] = 'Role is required.';
    }

    if ($form_values['email'] !== '' && strtolower($form_values['email']) !== strtolower($user['email'] ?? '')) {
        $existing_user = User::find_by_email($form_values['email']);
        if ($existing_user && (int) $existing_user->id !== (int) $id) {
            $errors[] = 'Email already exists.';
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
                $errors[] = 'Failed to update user.';
            }
        } catch (Exception $e) {
            $errors[] = 'Error updating user: ' . $e->getMessage();
        }
    }
}

$page_title = 'Edit User';
$show_top_search = false;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Edit User</h1>
        <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary btn-sm">
            Back to Users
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
            <h6 class="m-0 font-weight-bold text-primary">Update User</h6>
        </div>
        <div class="card-body">
            <form action="<?php echo url_for('/admin/users/edit.php?id=' . h($id)); ?>" method="post">

                <?php echo csrf_field(); ?>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Username</label>
                        <input type="text"
                               name="username"
                               class="form-control"
                               value="<?php echo h($form_values['username']); ?>"
                               required>
                    </div>
                    <div class="form-group col-md-6">
                        <label>Full name</label>
                        <input type="text"
                               name="full_name"
                               class="form-control"
                               value="<?php echo h($form_values['full_name']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Email</label>
                        <input type="email"
                               name="email"
                               class="form-control"
                               value="<?php echo h($form_values['email']); ?>">
                    </div>
                    <div class="form-group col-md-6">
                        <label>Role</label>
                        <select name="role" class="form-control">
                            <option value="superuser" <?php echo (($form_values['role'] ?? '') === 'superuser') ? 'selected' : ''; ?>>Superuser</option>
                            <option value="admin" <?php echo (($form_values['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin</option>
                            <option value="inspector" <?php echo (($form_values['role'] ?? '') === 'inspector') ? 'selected' : ''; ?>>Inspector</option>
                            <option value="liaison" <?php echo (($form_values['role'] ?? '') === 'liaison') ? 'selected' : ''; ?>>Liaison</option>
                            <option value="neighboring" <?php echo (($form_values['role'] ?? '') === 'neighboring') ? 'selected' : ''; ?>>Neighboring User</option>
                            <option value="international" <?php echo (($form_values['role'] ?? '') === 'international') ? 'selected' : ''; ?>>International Org.</option>
                            <option value="executive" <?php echo (($form_values['role'] ?? '') === 'executive') ? 'selected' : ''; ?>>Executive Monitor</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Country</label>
                        <select name="country_id" class="form-control">
                            <option value="">-- No country --</option>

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
                        <label>Status</label>
                        <select name="is_active" class="form-control">
                            <option value="1" <?php echo (($form_values['is_active'] ?? '1') === '1') ? 'selected' : ''; ?>>Active</option>
                            <option value="0" <?php echo (($form_values['is_active'] ?? '1') === '0') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Update User</button>
                <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary">Cancel</a>

            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
