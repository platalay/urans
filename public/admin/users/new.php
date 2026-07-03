<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['admin', 'superuser']);

$errors = [];
$user = new User;
$countries = $countries = Country::find_all();

if(is_post_request()) {

  if (!csrf_verify()) {
    $errors[] = 'Invalid CSRF token.';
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
      $errors[] = 'Email already exists.';
    }
  }

  if($password === '') {
    $errors[] = 'กรุณากรอกรหัสผ่าน';
  }

  if($password !== $confirm_password) {
    $errors[] = 'รหัสผ่านไม่ตรงกัน';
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
        $errors[] = 'Failed to create user.';
      }
    } catch (Exception $e) {
      $errors[] = 'Error creating user: ' . $e->getMessage();
    }
  }
}

$page_title = 'Add User';
$show_top_search = false;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Add User</h1>
        <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary btn-sm">
            Back to Users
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
            <h6 class="m-0 font-weight-bold text-primary">Create New User</h6>
        </div>
        <div class="card-body">
            <form action="<?php echo url_for('/admin/users/new.php'); ?>" method="post">

                <?php echo csrf_field(); ?>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Username</label>
                        <input type="text"
                               name="username"
                               class="form-control"
                               value="<?php echo h($_POST['username'] ?? ''); ?>"
                               required>
                    </div>
                    <div class="form-group col-md-6">
                        <label>Full name</label>
                        <input type="text"
                               name="full_name"
                               class="form-control"
                               value="<?php echo h($_POST['full_name'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Email</label>
                        <input type="email"
                               name="email"
                               class="form-control"
                               value="<?php echo h($_POST['email'] ?? ''); ?>">
                    </div>
                    <div class="form-group col-md-6">
                        <label>Role</label>
                        <select name="role" class="form-control">
                            <option value="superuser" <?php echo (($_POST['role'] ?? '') === 'superuser') ? 'selected' : ''; ?>>Superuser</option>
                            <option value="admin" <?php echo (($_POST['role'] ?? '') === 'admin') ? 'selected' : ''; ?>>Admin</option>
                            <option value="inspector" <?php echo (($_POST['role'] ?? '') === 'inspector') ? 'selected' : ''; ?>>Inspector</option>
                            <option value="liaison" <?php echo (($_POST['role'] ?? '') === 'liaison') ? 'selected' : ''; ?>>Liaison</option>
                            <option value="neighboring" <?php echo (($_POST['role'] ?? '') === 'neighboring') ? 'selected' : ''; ?>>Neighboring User</option>
                            <option value="international" <?php echo (($_POST['role'] ?? '') === 'international') ? 'selected' : ''; ?>>International Org.</option>
                            <option value="executive" <?php echo (($_POST['role'] ?? '') === 'executive') ? 'selected' : ''; ?>>Executive Monitor</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Country</label>
                        <select name="country_id" class="form-control">
                        <option value="">-- No country --</option>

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
                        <label>Status</label>
                        <select name="is_active" class="form-control">
                            <option value="1" <?php echo (($_POST['is_active'] ?? '1') === '1') ? 'selected' : ''; ?>>Active</option>
                            <option value="0" <?php echo (($_POST['is_active'] ?? '1') === '0') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label>Password</label>
                        <input type="password"
                               name="password"
                               class="form-control">
                    </div>
                    <div class="form-group col-md-6">
                        <label>Confirm Password</label>
                        <input type="password"
                               name="confirm_password"
                               class="form-control">
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Save User</button>
                <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-secondary">Cancel</a>

            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>