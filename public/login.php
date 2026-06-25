<?php
define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/private/initialize.php';

if($session->is_logged_in()) {
  redirect_by_role($session->role);
}

$errors = [];
$username = '';

if(is_post_request()) {

  if (!csrf_verify()) {
    $errors[] = 'Invalid CSRF token.';
  }

  $username = trim($_POST['username'] ?? '');
  $password = $_POST['password'] ?? '';

  if($username === '') {
    $errors[] = 'กรุณากรอกชื่อผู้ใช้';
  }

  if($password === '') {
    $errors[] = 'กรุณากรอกรหัสผ่าน';
  }

  if(empty($errors)) {
    $user = User::find_by_username($username);

      if($user && (int)$user->is_active === 1 && $user->verify_password($password)) {

        $session->login($user);

        if($user->role === 'superuser') {
        redirect_to(url_for('/superuser/index.php'));

      } elseif($user->role === 'admin') {
        redirect_to(url_for('/admin/index.php'));

      } elseif($user->role === 'inspector') {
        redirect_to(url_for('/inspector/index.php'));

      } elseif($user->role === 'liaison') {
        redirect_to(url_for('/liaison/index.php'));

      } elseif($user->role === 'neighboring') {
        redirect_to(url_for('/neighboring/index.php'));

      } elseif($user->role === 'international') {
        redirect_to(url_for('/international/index.php'));

      } elseif($user->role === 'executive') {
        redirect_to(url_for('/executive/index.php'));

      } else {
        $errors[] = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        redirect_to(url_for('/index.php'));      
      }
    }
  }
}
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <title>URANS Login</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link href="<?php echo url_for('/assets/fontawesome-free/css/all.min.css'); ?>" rel="stylesheet">
  <link href="<?php echo url_for('/assets/css/sb-admin-2.min.css'); ?>" rel="stylesheet">
</head>

<body class="bg-gradient-primary">

  <div class="container">

    <div class="row justify-content-center">

      <div class="col-xl-5 col-lg-6 col-md-8">

        <div class="card o-hidden border-0 shadow-lg my-5">
          <div class="card-body p-5">

            <div class="text-center">
              <h1 class="h4 text-gray-900 mb-2">URANS</h1>
              <p class="mb-4">Unified Risk Assessment System</p>
            </div>

            <?php if(!empty($errors)) { ?>
              <div class="alert alert-danger">
                <?php foreach($errors as $error) { ?>
                  <div><?php echo h($error); ?></div>
                <?php } ?>
              </div>
            <?php } ?>

            <form class="user" action="<?php echo url_for('/login.php'); ?>" method="post">

              <div class="form-group">
                <input type="text"
                       name="username"
                       class="form-control form-control-user"
                       placeholder="ชื่อผู้ใช้"
                       value="<?php echo h($username); ?>">
              </div>

              <div class="form-group">
                <input type="password"
                       name="password"
                       class="form-control form-control-user"
                       placeholder="รหัสผ่าน">
              </div>

              <?php echo csrf_field(); ?>

              <button type="submit" class="btn btn-primary btn-user btn-block">
                เข้าสู่ระบบ
              </button>

            </form>

          </div>
        </div>

      </div>

    </div>

  </div>

  <script src="<?php echo url_for('/assets/jquery/jquery.min.js'); ?>"></script>
  <script src="<?php echo url_for('/assets/bootstrap/js/bootstrap.bundle.min.js'); ?>"></script>
  <script src="<?php echo url_for('/assets/js/sb-admin-2.min.js'); ?>"></script>

</body>
</html>