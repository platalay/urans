<!-- Page Wrapper -->
<div id="wrapper">

<ul class="navbar-nav bg-gradient-<?php echo role_theme(); ?> sidebar sidebar-dark accordion"
    id="accordionSidebar">

  <a class="sidebar-brand d-flex align-items-center justify-content-center"
     href="<?php echo url_for('/neighboring/index.php'); ?>">

    <div class="sidebar-brand-icon">
      <img src="<?php echo url_for('/assets/imgs/logos/png/white/logo-white.png'); ?>"
           alt="<?php echo h(t('sidebar', 'brand_logo_alt')); ?>"
           style="width:48px;height:48px;object-fit:contain;">
    </div>

    <div class="sidebar-brand-text mx-3">
      URANS <br>
      <small style="font-size:0.75rem;letter-spacing:1px;">
        <?php echo h(t('sidebar', 'brand_role_neighboring')); ?>
      </small>
    </div>

  </a>

  <hr class="sidebar-divider my-0">

  <li class="nav-item <?php echo is_active(['/neighboring/index.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/neighboring/index.php'); ?>">
      <i class="fas fa-fw fa-tachometer-alt"></i>
      <span><?php echo h(t('sidebar', 'menu_dashboard')); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="analytics_risk">
    <i class="fas fa-fw fa-chart-line" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_analytics_risk')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/statistics/index.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/statistics/index.php'); ?>">
      <i class="fas fa-fw fa-chart-bar"></i>
      <span><?php echo t('sidebar', 'menu_statistics_page'); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="vessel_management">
    <i class="fas fa-fw fa-ship" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_vessel_management')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active([
      '/vessel/import.php',
        '/vessel/upload_registry.php',
        '/vessel/batch_history.php',
        '/vessel/batches',
        '/vessel/vessel_master.php',
        '/vessel/statistics'
    ]); ?>">

      <a class="nav-link <?php echo is_menu_expanded([
        '/vessel/import.php', '/vessel/upload_registry.php', '/vessel/batch_history.php',
        '/vessel/batches', '/vessel/vessel_master.php', '/vessel/statistics'
      ]) ? '' : 'collapsed'; ?>"
         href="#"
         data-toggle="collapse"
         data-target="#collapseVesselRegistry"
         aria-expanded="<?php echo is_menu_expanded([
           '/vessel/import.php', '/vessel/upload_registry.php', '/vessel/batch_history.php',
           '/vessel/batches', '/vessel/vessel_master.php', '/vessel/statistics'
         ]) ? 'true' : 'false'; ?>"
         aria-controls="collapseVesselRegistry">

        <i class="fas fa-fw fa-ship"></i>
        <span><?= h(t('vessel', 'menu_registry')); ?></span>

      </a>

      <div id="collapseVesselRegistry"
           class="collapse <?php echo is_active([
             '/vessel/import.php',
               '/vessel/upload_registry.php',
               '/vessel/batch_history.php',
               '/vessel/batches',
               '/vessel/vessel_master.php',
               '/vessel/statistics'
           ], true); ?>">

        <div class="bg-white py-2 collapse-inner rounded">

          <h6 class="collapse-header">
            <?= h(t('vessel', 'menu_registry')); ?>
          </h6>

          <a class="collapse-item <?php echo is_active(['/vessel/batches', '/vessel/batch_history.php']); ?>"
             href="<?php echo url_for('/vessel/batches/index.php'); ?>">
            <?= h(t('vessel', 'menu_batch_history')); ?>
          </a>

          <a class="collapse-item <?php echo is_active(['/vessel/vessel_master.php', '/vessel/view.php', '/vessel/edit.php']); ?>"
             href="<?php echo url_for('/vessel/vessel_master.php'); ?>">
            <?= h(t('vessel', 'menu_vessel_master')); ?>
          </a>

          <a class="collapse-item <?php echo is_active(['/vessel/statistics']); ?>"
             href="<?php echo url_for('/vessel/statistics/index.php'); ?>">
            <?= h(t('vessel', 'menu_statistics')); ?>
          </a>

        </div>
      </div>

    </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="communication">
    <i class="fas fa-fw fa-comment-dots" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_communication')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/data_correction_message']); ?>">
    <a class="nav-link" href="<?php echo url_for('/data_correction_message/index.php'); ?>">
      <i class="fas fa-fw fa-comment-dots"></i>
      <span><?php echo t('sidebar', 'menu_data_correction_message'); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider d-none d-md-block">

  <div class="text-center d-none d-md-inline">
    <button class="rounded-circle border-0"
            id="sidebarToggle"></button>
  </div>

</ul>
