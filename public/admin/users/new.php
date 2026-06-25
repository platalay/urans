<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['admin', 'superuser']);

$errors = [];
$user = new User;

if(is_post_request()) {

  if (!csrf_verify()) {
    $errors[] = 'Invalid CSRF token.';
  }

  $args = [];
  $args['username'] = trim($_POST['username'] ?? '');
  $args['full_name'] = trim($_POST['full_name'] ?? '');
  $args['role'] = $_POST['role'] ?? '';
  $args['country_id'] = $_POST['country_id'] ?? null;
  $args['email'] = trim($_POST['email'] ?? '');
  $args['is_active'] = $_POST['is_active'] ?? 1;

  $password = $_POST['password'] ?? '';
  $confirm_password = $_POST['confirm_password'] ?? '';

  if($password === '') {
    $errors[] = 'กรุณากรอกรหัสผ่าน';
  }

  if($password !== $confirm_password) {
    $errors[] = 'รหัสผ่านไม่ตรงกัน';
  }

  if(empty($errors)) {
    $args['password_hash'] = password_hash($password, PASSWORD_DEFAULT);

    $user = new User($args);
    $result = $user->save();

    if($result === true) {
      redirect_to(url_for('/admin/users/index.php'));
    } else {
      $errors = array_merge($errors, $user->errors);
    }
  }
}
?>

<h1>Add User</h1>

<?php if(!empty($errors)) { ?>
  <div style="color:red;">
    <?php foreach($errors as $error) { ?>
      <div><?php echo h($error); ?></div>
    <?php } ?>
  </div>
<?php } ?>

<form action="<?php echo url_for('/admin/users/new.php'); ?>" method="post">

  <?php echo csrf_field(); ?>

  <div>
    <label>Username</label><br>
    <input type="text" name="username">
  </div>

  <div>
    <label>Full name</label><br>
    <input type="text" name="full_name">
  </div>

  <div>
    <label>Email</label><br>
    <input type="email" name="email">
  </div>

  <div>
    <label>Role</label><br>
    <select name="role">
      <option value="superuser">Superuser</option>
      <option value="admin">Admin</option>
      <option value="inspector">Inspector</option>
      <option value="liaison">Liaison</option>
      <option value="neighboring">Neighboring User</option>
      <option value="international">International Org.</option>
      <option value="executive">Executive Monitor</option>
    </select>
  </div>

  <div>
    <label>Country ID</label><br>
    <input type="number" name="country_id">
  </div>

  <div>
    <label>Password</label><br>
    <input type="password" name="password">
  </div>

  <div>
    <label>Confirm Password</label><br>
    <input type="password" name="confirm_password">
  </div>

  <div>
    <label>Status</label><br>
    <select name="is_active">
      <option value="1">Active</option>
      <option value="0">Inactive</option>
    </select>
  </div>

  <br>

  <button type="submit">Save User</button>

</form>