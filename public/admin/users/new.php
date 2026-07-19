<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['admin', 'superuser']);

$errors = [];
$user = new User;
$countries = $countries = Country::find_all();

if(is_post_request()) {

  if (!csrf_verify()) {
        $errors[] = t('users', 'invalid_csrf');
  }

  $args = [];
  $args['username'] = trim($_POST['username'] ?? '');
  $args['full_name'] = trim($_POST['full_name'] ?? '');
  $args['role'] = $_POST['role'] ?? '';
  $country_id = $_POST['country_id'] ?? '';
  $args['country_id'] = ($country_id === '') ? null : (int) $country_id;
  $args['email'] = trim($_POST['email'] ?? '');
  $args['is_active'] = $_POST['is_active'] ?? 1;
  
  $password = $_POST['password'] ?? '';
  $confirm_password = $_POST['confirm_password'] ?? '';

  if($args['email'] !== '') {
    $existing_user = User::find_by_email($args['email']);
    if($existing_user) {
            $errors[] = t('users', 'email_exists');
    }
  }

  if($password === '') {
        $errors[] = t('users', 'password_required');
  }

  if($password !== $confirm_password) {
        $errors[] = t('users', 'password_mismatch');
  }

  if(empty($errors)) {
    $args['password_hash'] = password_hash($password, PASSWORD_DEFAULT);

    try {
      $result = User::create($args);
      if($result) {
        global $database;
        $new_user_id = (int) $database->lastInsertId();
        Audit::log('USER_CREATE', 'users', $new_user_id, 'User created');
        NotificationService::dispatch('USER_CREATE', [
        'actor_id' => $session->get_user_id(),
        'message'  => 'สร้างผู้ใช้งานใหม่: ' . ($args['full_name'] ?? $args['username'] ?? 'Unknown User')
        ]);
        redirect_to(url_for('/admin/users/index.php'));
      } else {
                $errors[] = t('users', 'failed_create');
      }
    } catch (Exception $e) {
            $errors[] = sprintf(t('users', 'error_create'), $e->getMessage());
    }
  }
}

$page_title = t('users', 'add_user');
$show_top_search = false;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('users', 'add_user')); ?></h1>
        <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary btn-sm">
            <?php echo h(t('users', 'back_to_users')); ?>
        </a>
    </div>

    <?php if(!empty($errors)) { ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach($errors as $error) { ?>
                    <li><?php echo h($error); ?></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('users', 'create_new_user')); ?></h6>
        </div>
        <div class="card-body">
            <form action="<?php echo url_for('/admin/users/new.php'); ?>" method="post">

                <?php echo csrf_field(); ?>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'username')); ?></label>
                        <input type="text"
                               name="username"
                               class="form-control"
                               value="<?php echo h($_POST['username'] ?? ''); ?>"
                               required>
                    </div>
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'full_name')); ?></label>
                        <input type="text"
                               name="full_name"
                               class="form-control"
                               value="<?php echo h($_POST['full_name'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'email')); ?></label>
                        <input type="email"
                               name="email"
                               class="form-control"
                               value="<?php echo h($_POST['email'] ?? ''); ?>">
                    </div>
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'role')); ?></label>
                        <select name="role" class="form-control">
                            <option value="superuser" <?php echo (($_POST['role'] ?? '') === 'superuser') ? 'selected' : ''; ?>><?php echo h(t('users', 'role_superuser')); ?></option>
                            <option value="admin" <?php echo (($_POST['role'] ?? '') === 'admin') ? 'selected' : ''; ?>><?php echo h(t('users', 'role_admin')); ?></option>
                            <option value="inspector" <?php echo (($_POST['role'] ?? '') === 'inspector') ? 'selected' : ''; ?>><?php echo h(t('users', 'role_inspector')); ?></option>
                            <option value="liaison" <?php echo (($_POST['role'] ?? '') === 'liaison') ? 'selected' : ''; ?>><?php echo h(t('users', 'role_liaison')); ?></option>
                            <option value="neighboring" <?php echo (($_POST['role'] ?? '') === 'neighboring') ? 'selected' : ''; ?>><?php echo h(t('users', 'neighboring_user')); ?></option>
                            <option value="international" <?php echo (($_POST['role'] ?? '') === 'international') ? 'selected' : ''; ?>><?php echo h(t('users', 'international_org')); ?></option>
                            <option value="executive" <?php echo (($_POST['role'] ?? '') === 'executive') ? 'selected' : ''; ?>><?php echo h(t('users', 'executive_monitor')); ?></option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'country')); ?></label>
                        <select name="country_id" class="form-control">
                        <option value=""><?php echo h(t('users', 'no_country')); ?></option>

                        <?php foreach($countries as $country) { ?>
                            <?php if((int) $country['is_active'] !== 1) { continue; } ?>

                            <option value="<?php echo h($country['id']); ?>"
                                <?php echo (($_POST['country_id'] ?? '') == $country['id']) ? 'selected' : ''; ?>>
                                <?php echo h($country['country_name_en'] . ' (' . $country['country_code'] . ')'); ?>
                            </option>
                        <?php } ?>
                    </select>
                    </div>
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'status')); ?></label>
                        <select name="is_active" class="form-control">
                            <option value="1" <?php echo (($_POST['is_active'] ?? '1') === '1') ? 'selected' : ''; ?>><?php echo h(t('users', 'active')); ?></option>
                            <option value="0" <?php echo (($_POST['is_active'] ?? '1') === '0') ? 'selected' : ''; ?>><?php echo h(t('users', 'inactive')); ?></option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'new_password')); ?></label>
                        <input type="password"
                               name="password"
                               class="form-control">
                    </div>
                    <div class="form-group col-md-6">
                        <label><?php echo h(t('users', 'confirm_password')); ?></label>
                        <input type="password"
                               name="confirm_password"
                               class="form-control">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><?php echo h(t('users', 'save_user')); ?></button>
                <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary"><?php echo h(t('users', 'cancel')); ?></a>

            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>