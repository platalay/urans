<!-- Page Wrapper -->
<div id="wrapper">

<!-- Sidebar -->
<ul class="navbar-nav sidebar sidebar-dark accordion"
    id="accordionSidebar">

  <!-- Sidebar Brand -->
  <a class="sidebar-brand d-flex align-items-center justify-content-center"
     href="<?php echo url_for('/inspector/index.php'); ?>">

    <div class="sidebar-brand-icon">
       <img src="<?php echo url_for('/assets/imgs/logos/png/white/logo-white.png'); ?>"
         alt="<?php echo h(t('sidebar', 'brand_logo_alt')); ?>"
           style="width:48px;height:48px;object-fit:contain;">
    </div>

    <div class="sidebar-brand-text mx-3">
      URANS <br>
      <small style="font-size:0.75rem;letter-spacing:1px;">
        <?php echo h(t('sidebar', 'brand_role_inspector')); ?>
      </small>
    </div>

  </a>

  <hr class="sidebar-divider my-0">

  <!-- Dashboard -->
  <li class="nav-item <?php echo is_active(['/inspector/index.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/index.php'); ?>">
      <i class="fas fa-fw fa-tachometer-alt"></i>
      <span><?= h(t('sidebar', 'menu_dashboard')); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider">

  <div class="sidebar-heading">
    <?php echo h(t('sidebar', 'section_inspection_workflow')); ?>
  </div>

  <!-- Inspector Menu 1 -->
  <li class="nav-item <?php echo is_active(['/inspector/notification']); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/notification/index.php'); ?>">
      <i class="fas fa-fw fa-ship"></i>
      <span><?= h(t('sidebar', 'menu_notifications')); ?></span>
    </a>
  </li>

  <!-- Inspector Menu 2 -->
  <li class="nav-item <?php echo is_active(['/inspector/preliminary_weight']); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/preliminary_weight/index.php'); ?>">
      <i class="fas fa-fw fa-weight-hanging"></i>
      <span><?= h(t('sidebar', 'menu_preliminary_weight')); ?></span>
    </a>
  </li>

  <!-- Inspector Menu 3 -->
  <li class="nav-item <?php echo is_active(['/inspector/notification_port']); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/notification_port/index.php'); ?>">
      <i class="fas fa-fw fa-warehouse"></i>
      <span><?= h(t('sidebar', 'menu_notification_ports')); ?></span>
    </a>
  </li>

  <!-- Inspector Menu 4 -->
  <li class="nav-item <?php echo is_active(['/transhipment_controls']); ?>">
    <a class="nav-link" href="<?php echo url_for('/transhipment_controls/index.php'); ?>">
      <i class="fas fa-fw fa-exchange-alt"></i>
      <span><?= h(t('sidebar', 'menu_transhipment_controls')); ?></span>
    </a>
  </li>

  <!-- Risk Result -->
  <li class="nav-item <?php echo is_active(['/inspector/notification/risk_result.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/notification/index.php'); ?>">
      <i class="fas fa-fw fa-chart-line"></i>
      <span><?= h(t('sidebar', 'menu_risk_assessment')); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider">

  <div class="sidebar-heading">
    <?php echo h(t('sidebar', 'section_communication')); ?>
  </div>

  <li class="nav-item <?php echo is_active(['/data_correction_message']); ?>">
    <a class="nav-link" href="<?php echo url_for('/data_correction_message/index.php'); ?>">
      <i class="fas fa-fw fa-comment-dots"></i>
      <span><?= h(t('sidebar', 'menu_data_correction_message')); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider">

  <div class="sidebar-heading">
    <?php echo h(t('sidebar', 'section_reference')); ?>
  </div>

  <!-- Ports Reference -->
  <li class="nav-item <?php echo is_active(['/port']); ?>">
    <a class="nav-link" href="<?php echo url_for('/port/index.php'); ?>">
      <i class="fas fa-fw fa-anchor"></i>
      <span><?= h(t('sidebar', 'menu_ports')); ?></span>
    </a>
  </li>

  <!-- Vessel Master Reference -->
  <li class="nav-item <?php echo is_active(['/vessel/vessel_master.php', '/vessel/view.php', '/vessel/edit.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/vessel/vessel_master.php'); ?>">
      <i class="fas fa-fw fa-ship"></i>
      <span><?= h(t('vessel', 'menu_vessel_master')); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider d-none d-md-block">

  <!-- Sidebar Toggler -->
  <div class="text-center d-none d-md-inline">
    <button class="rounded-circle border-0"
            id="sidebarToggle"></button>
  </div>

</ul>
<!-- End of Sidebar -->