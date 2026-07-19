<?php
define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/private/initialize.php';

// Original login logic was moved to LoginController for separation of concerns.
// This preserves the same authentication flow, error handling, and role redirects.

$login_data = LoginController::process();

$errors = $login_data['errors'];
$username = $login_data['username'];
?>

<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="utf-8">
  <title>URANS Login</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <link href="<?php echo url_for('/assets/fontawesome-free/css/all.min.css'); ?>" rel="stylesheet">
  <link href="<?php echo url_for('/assets/css/sb-admin-2.min.css'); ?>" rel="stylesheet">
  <link href="<?php echo url_for('/assets/css/theme.css'); ?>" rel="stylesheet">
</head>

<body class="login-page theme-admin">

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