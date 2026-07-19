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

$profile_image = trim($user['profile_image'] ?? '');

if ($profile_image === '') {
    $profile_image_url = url_for('/assets/imgs/default-user.svg');
} else {
    $profile_image_url = url_for('/uploads/profile/' . $profile_image);
}

$username = $user['username'] ?? '';
$full_name = $user['full_name'] ?? '';
$email = $user['email'] ?? '';
$role = $user['role'] ?? '';
$country_name = $country['country_name_en'] ?? t('profile', 'not_provided');

$page_title = t('profile', 'page_title');
$show_top_search = false;
$show_notifications = true;
$flash_message = get_flash_message();

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('profile', 'page_title')); ?></h1>
    </div>

    <?php if (!empty($flash_message)) { ?>
        <div class="alert alert-info">
            <?php echo h($flash_message); ?>
        </div>
    <?php } ?>

    <div class="row">
        <div class="col-lg-4">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('profile', 'photo_section')); ?></h6>
                </div>
                <div class="card-body text-center">
                    <img src="<?php echo h($profile_image_url); ?>"
                         alt="<?php echo h(t('profile', 'photo_alt')); ?>"
                         class="img-fluid rounded-circle shadow-sm mb-3"
                         style="width: 180px; height: 180px; object-fit: cover;">
                    <p class="text-muted mb-0"><?php echo h(t('profile', 'photo_help')); ?></p>

                    <form action="<?php echo url_for('/profile/upload_photo.php'); ?>"
                          method="post"
                          enctype="multipart/form-data"
                          class="mt-3">
                        <?php echo csrf_field(); ?>
                        <div class="custom-file">
                            <input type="file"
                                   name="profile_photo"
                                   class="custom-file-input"
                                   id="profilePhotoInput"
                                   accept=".jpg,.jpeg,.png,image/jpeg,image/png">
                            <label class="custom-file-label" for="profilePhotoInput"><?php echo h(t('profile', 'choose_photo')); ?></label>
                        </div>
                        <button type="submit" class="btn btn-sm btn-primary mt-2"><?php echo h(t('profile', 'upload_photo')); ?></button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('profile', 'details_section')); ?></h6>
                </div>
                <div class="card-body">
                    <form action="<?php echo url_for('/profile/update.php'); ?>" method="post">
                        <?php echo csrf_field(); ?>

                        <div class="form-group">
                            <label><?php echo h(t('profile', 'username')); ?></label>
                            <input type="text" class="form-control" value="<?php echo h($username); ?>" readonly>
                        </div>

                        <div class="form-group">
                            <label><?php echo h(t('profile', 'full_name')); ?></label>
                            <input type="text" name="full_name" class="form-control" value="<?php echo h($full_name); ?>">
                        </div>

                        <div class="form-group">
                            <label><?php echo h(t('profile', 'email')); ?></label>
                            <input type="email" name="email" class="form-control" value="<?php echo h($email); ?>">
                        </div>

                        <div class="form-group">
                            <label><?php echo h(t('profile', 'role')); ?></label>
                            <input type="text" class="form-control" value="<?php echo h($role); ?>" readonly>
                        </div>

                        <div class="form-group mb-0">
                            <label><?php echo h(t('profile', 'country')); ?></label>
                            <input type="text" class="form-control" value="<?php echo h($country_name); ?>" readonly>
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-primary"><?php echo h(t('profile', 'save_changes')); ?></button>
                            <a href="<?php echo url_for('/profile/index.php'); ?>" class="btn btn-secondary"><?php echo h(t('profile', 'cancel')); ?></a>
                        </div>
                    </form>

                    <hr>

                    <form action="<?php echo url_for('/profile/change_password.php'); ?>" method="post">
                        <?php echo csrf_field(); ?>

                        <div class="form-group">
                            <label><?php echo h(t('profile', 'current_password')); ?></label>
                            <input type="password" name="current_password" class="form-control">
                        </div>

                        <div class="form-group">
                            <label><?php echo h(t('profile', 'new_password')); ?></label>
                            <input type="password" name="new_password" class="form-control">
                        </div>

                        <div class="form-group mb-0">
                            <label><?php echo h(t('profile', 'confirm_password')); ?></label>
                            <input type="password" name="confirm_password" class="form-control">
                        </div>

                        <div class="mt-4">
                            <button type="submit" class="btn btn-warning"><?php echo h(t('profile', 'change_password')); ?></button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('profilePhotoInput');
    const label = document.querySelector('.custom-file-label');

    if (input && label) {
        input.addEventListener('change', function () {
            const fileName = input.files && input.files.length > 0
                ? input.files[0].name
                : "<?= h(t('profile', 'choose_photo')); ?>";

            label.textContent = fileName;
        });
    }
});
</script>
