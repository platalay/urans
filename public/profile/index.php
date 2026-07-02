<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

$user_id = (int) $session->get_user_id();
$user = User::find_by_id($user_id);

if (!$user) {
    redirect_to(url_for('/index.php'));
}

$country = null;
if (!empty($user['country_id'])) {
    $country = Country::find_by_id((int) $user['country_id']);
}

$profile_image = $user['profile_image'] ?? '';
if ($profile_image === '') {
    $profile_image = url_for('/assets/imgs/default-user.svg');
} elseif (!preg_match('/^https?:\/\//i', $profile_image)) {
    $profile_image = url_for('/' . ltrim($profile_image, '/'));
}

$username = $user['username'] ?? '';
$full_name = $user['full_name'] ?? '';
$email = $user['email'] ?? '';
$role = $user['role'] ?? '';
$country_name = $country['country_name_en'] ?? 'Not provided';

$page_title = 'My Profile';
$show_top_search = false;
$show_notifications = true;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">My Profile</h1>
    </div>

    <div class="row">
        <div class="col-lg-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Profile Photo</h6>
                </div>
                <div class="card-body text-center">
                    <img src="<?php echo h($profile_image); ?>"
                         alt="Profile photo"
                         class="img-fluid rounded-circle shadow-sm mb-3"
                         style="width: 180px; height: 180px; object-fit: cover;">
                    <p class="text-muted mb-0">This profile page is currently view-only.</p>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Profile Details</h6>
                </div>
                <div class="card-body">
                    <div class="form-group">
                        <label>Username</label>
                        <input type="text" class="form-control" value="<?php echo h($username); ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" class="form-control" value="<?php echo h($full_name); ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input type="email" class="form-control" value="<?php echo h($email); ?>" readonly>
                    </div>

                    <div class="form-group">
                        <label>Role</label>
                        <input type="text" class="form-control" value="<?php echo h($role); ?>" readonly>
                    </div>

                    <div class="form-group mb-0">
                        <label>Country</label>
                        <input type="text" class="form-control" value="<?php echo h($country_name); ?>" readonly>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
