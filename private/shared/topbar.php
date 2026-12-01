<?php

$topbar_show_top_search = $show_top_search ?? false;
$topbar_show_notifications = $show_notifications ?? true;

$topbar_display_name = $session->full_name ?? $session->username ?? t('topbar', 'user');
$topbar_user_role = $session->role ?? '';

$topbar_current_lang = $_SESSION['lang'] ?? 'th';

$topbar_default_image = url_for('/assets/imgs/default-user.svg');
$topbar_profile_image = $topbar_default_image;

if (!empty($session->get_user_id())) {
    $topbar_current_user = User::find_by_id((int) $session->get_user_id());
    $topbar_profile_image_name = trim($topbar_current_user['profile_image'] ?? '');

    if (!empty($topbar_profile_image_name)) {
        $topbar_profile_image = url_for('/uploads/profile/' . $topbar_profile_image_name);
    }
}

$topbar_notification_user_id = (int)($session->get_user_id() ?? 0);
$topbar_initial_unread_count = 0;
$topbar_system_notifications = [];

if ($topbar_show_notifications && $topbar_notification_user_id > 0) {
  $topbar_initial_unread_count = NotificationService::unread_count($topbar_notification_user_id);
  $topbar_system_notifications = NotificationService::latest($topbar_notification_user_id, 5);
}

?>
<!-- Content Wrapper -->
<div id="content-wrapper" class="d-flex flex-column">

  <!-- Main Content -->
  <div id="content">

    <!-- Topbar -->
    <nav class="navbar navbar-expand navbar-light bg-white topbar mb-4 static-top shadow">

      <!-- Sidebar Toggle -->
      <button id="sidebarToggleTop"
              class="btn btn-link d-md-none rounded-circle mr-3">

        <i class="fa fa-bars"></i>

      </button>

      <?php if($topbar_show_top_search) { ?>

        <!-- Top Search -->
        <form class="d-none d-sm-inline-block form-inline mr-auto ml-md-3 my-2 my-md-0 mw-100 navbar-search">

          <div class="input-group">

            <input id="topSearch"
                   type="text"
                   class="form-control bg-light border-0 small"
                   placeholder="<?php echo t('common', 'search'); ?>"
                   aria-label="<?php echo t('common', 'search'); ?>">

            <div class="input-group-append">

              <span class="input-group-text bg-primary text-white">

                <i class="fas fa-search fa-sm"></i>

              </span>

            </div>

          </div>

        </form>

      <?php } ?>

      <ul class="navbar-nav ml-auto">

        <!-- Notifications -->
        <?php if($topbar_show_notifications) { ?>

          <li class="nav-item dropdown no-arrow mx-1">

            <a class="nav-link dropdown-toggle"
               href="#"
               id="alertsDropdown"
               role="button"
               data-toggle="dropdown"
               aria-haspopup="true"
               aria-expanded="false">

              <i class="fas fa-bell fa-fw"></i>

              <span class="badge badge-danger badge-counter"
                  id="alert-count"
                  style="<?php echo $topbar_initial_unread_count > 0 ? 'display:inline-block;' : 'display:none;'; ?>">

                <?php echo $topbar_initial_unread_count > 0 ? (int)$topbar_initial_unread_count : ''; ?>

              </span>

            </a>

            <div class="dropdown-list dropdown-menu dropdown-menu-right shadow animated--grow-in"
                 aria-labelledby="alertsDropdown">

              <h6 class="dropdown-header">

                <?php echo t('topbar', 'latest_notifications'); ?>

              </h6>

              <div id="alert-list">

                <?php if(!empty($topbar_system_notifications)) { ?>
                  <?php foreach($topbar_system_notifications as $topbar_system_notification_item) { ?>
                    <?php
                      $topbar_system_notification_id = (int)($topbar_system_notification_item['id'] ?? 0);
                      $topbar_notification_title = $topbar_system_notification_item['title'] ?? t('topbar', 'notification');
                      $topbar_notification_message = $topbar_system_notification_item['message'] ?? '';
                      $topbar_notification_created_at = $topbar_system_notification_item['created_at'] ?? '';
                      $topbar_notification_is_unread = ((int)($topbar_system_notification_item['is_read'] ?? 0) === 0);
                    ?>
                    <a class="dropdown-item d-flex align-items-center topbar-notification-item"
                       href="#"
                       data-id="<?php echo $topbar_system_notification_id; ?>">
                      <div>
                        <div class="small text-gray-500"><?php echo h($topbar_notification_created_at); ?></div>
                        <span class="<?php echo $topbar_notification_is_unread ? 'font-weight-bold' : ''; ?>">
                          <?php echo h($topbar_notification_title); ?>
                        </span>
                        <div class="small text-gray-700"><?php echo h($topbar_notification_message); ?></div>
                      </div>
                    </a>
                  <?php } ?>
                <?php } else { ?>
                  <div class="dropdown-item text-gray-500 small">
                    <?php echo t('topbar', 'no_notifications'); ?>
                  </div>
                <?php } ?>

              </div>

                    <button type="button"
                      class="dropdown-item text-center small text-gray-500 js-mark-all-read"
                      data-action="mark-all-read"
                      data-source="topbar"
                      style="<?php echo $topbar_initial_unread_count > 0 ? '' : 'display:none;'; ?>">

                <?php echo t('topbar', 'mark_all_read'); ?>

              </button>

              <a class="dropdown-item text-center small text-gray-500"
                 href="<?php echo url_for('/notifications/index.php'); ?>">

                <?php echo t('topbar', 'view_all'); ?>

              </a>

            </div>

          </li>

        <?php } ?>

        <div class="topbar-divider d-none d-sm-block"></div>

        <!-- Language Switch -->
        <li class="nav-item dropdown no-arrow mx-1">

          <a class="nav-link dropdown-toggle"
             href="#"
             id="languageDropdown"
             role="button"
             data-toggle="dropdown"
             aria-haspopup="true"
             aria-expanded="false">

            <i class="fas fa-language fa-fw"></i>

            <span class="ml-1 small font-weight-bold">

              <?php echo strtoupper($topbar_current_lang); ?>

            </span>

          </a>

          <div class="dropdown-menu dropdown-menu-right shadow animated--grow-in"
               aria-labelledby="languageDropdown">

            <a class="dropdown-item<?php echo $topbar_current_lang === 'th' ? ' active' : ''; ?>"
              aria-current="<?php echo $topbar_current_lang === 'th' ? 'true' : 'false'; ?>"
               href="<?php echo url_for('/change_language.php?lang=th'); ?>">

              🇹🇭 <?php echo t('topbar', 'thai_language'); ?>

            </a>

            <a class="dropdown-item<?php echo $topbar_current_lang === 'en' ? ' active' : ''; ?>"
              aria-current="<?php echo $topbar_current_lang === 'en' ? 'true' : 'false'; ?>"
               href="<?php echo url_for('/change_language.php?lang=en'); ?>">

              🇺🇸 <?php echo t('topbar', 'english_language'); ?>

            </a>

          </div>

        </li>

        <div class="topbar-divider d-none d-sm-block"></div>

        <!-- User Information -->
        <li class="nav-item dropdown no-arrow">

          <a class="nav-link dropdown-toggle"
             href="#"
             id="userDropdown"
             role="button"
             data-toggle="dropdown"
             aria-haspopup="true"
             aria-expanded="false">

            <span class="mr-2 d-none d-lg-inline text-gray-600 small">

              <?php echo h($topbar_display_name); ?>

              <?php if(!empty($topbar_user_role)) { ?>

                (<?php echo h($topbar_user_role); ?>)

              <?php } ?>

            </span>

            <img class="img-profile rounded-circle"
                 id="show_user_picture"
                 src="<?php echo h($topbar_profile_image); ?>">

          </a>

          <div class="dropdown-menu dropdown-menu-right shadow animated--grow-in"
               aria-labelledby="userDropdown">

            <a class="dropdown-item"
               href="<?php echo url_for('/profile.php'); ?>">

              <i class="fas fa-user fa-sm fa-fw mr-2 text-gray-400"></i>

              <?php echo t('topbar', 'profile'); ?>

            </a>

            <div class="dropdown-divider"></div>

            <a class="dropdown-item"
               href="<?php echo url_for('/logout.php'); ?>">

              <i class="fas fa-sign-out-alt fa-sm fa-fw mr-2 text-gray-400"></i>

              <?php echo t('topbar', 'logout'); ?>

            </a>

          </div>

        </li>

      </ul>

    </nav>
    <!-- End of Topbar -->