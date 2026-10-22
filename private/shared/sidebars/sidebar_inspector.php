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

  <li class="nav-item <?php echo is_active(['/inspector/index.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/index.php'); ?>">
      <i class="fas fa-fw fa-tachometer-alt"></i>
      <span><?= h(t('sidebar', 'menu_dashboard')); ?></span>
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
      <span><?= h(t('sidebar', 'menu_statistics_page')); ?></span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active(['/compliance_records']); ?>">
    <a class="nav-link <?php echo is_menu_expanded(['/compliance_records']) ? '' : 'collapsed'; ?>"
       href="#"
       data-toggle="collapse"
       data-target="#collapseComplianceRecords"
      aria-expanded="<?php echo is_menu_expanded(['/compliance_records']) ? 'true' : 'false'; ?>"
       aria-controls="collapseComplianceRecords">
      <i class="fas fa-fw fa-balance-scale"></i>
      <span><?= h(t('sidebar', 'menu_compliance_records')); ?></span>
    </a>

    <div id="collapseComplianceRecords"
         class="collapse <?php echo is_active(['/compliance_records'], true); ?>">
      <div class="bg-white py-2 collapse-inner rounded">
        <h6 class="collapse-header"><?= h(t('sidebar', 'menu_compliance_records')); ?></h6>
        <a class="collapse-item <?php echo is_active(['/compliance_records']); ?>" href="<?php echo url_for('/compliance_records/index.php'); ?>">
          <?= h(t('compliance', 'all_records')); ?>
        </a>
      </div>
    </div>
  </li>

  <li class="nav-item <?php echo is_active(['/transhipment_controls']); ?>">
    <a class="nav-link" href="<?php echo url_for('/transhipment_controls/index.php'); ?>">
      <i class="fas fa-fw fa-exchange-alt"></i>
      <span><?= h(t('sidebar', 'menu_transhipment_controls')); ?></span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active(['/inspector/notification/risk_result.php'], false, true); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/notification/risk_result.php'); ?>">
      <i class="fas fa-fw fa-chart-line"></i>
      <span><?= h(t('sidebar', 'menu_risk_assessment')); ?></span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active([
      '/inspector/notification/index.php',
      '/inspector/notification/add.php',
      '/inspector/notification/edit.php',
      '/inspector/notification/view.php',
      '/inspector/notification'
  ], false, true); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/notification/index.php'); ?>">
      <i class="fas fa-fw fa-ship"></i>
      <span><?= h(t('sidebar', 'menu_notifications')); ?></span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active(['/inspector/preliminary_weight']); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/preliminary_weight/index.php'); ?>">
      <i class="fas fa-fw fa-weight-hanging"></i>
      <span><?= h(t('sidebar', 'menu_preliminary_weight')); ?></span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active(['/inspector/notification_port']); ?>">
    <a class="nav-link" href="<?php echo url_for('/inspector/notification_port/index.php'); ?>">
      <i class="fas fa-fw fa-warehouse"></i>
      <span><?= h(t('sidebar', 'menu_notification_ports')); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="vessel_management">
    <i class="fas fa-fw fa-ship" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_vessel_management')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/vessel/batches', '/vessel/batch_history.php', '/vessel/snapshot.php', '/vessel/warnings.php', '/vessel/errors.php']); ?>">
  <a class="nav-link" href="<?php echo url_for('/vessel/batches/index.php'); ?>">
  <i class="fas fa-fw fa-history"></i>
  <span><?= h(t('vessel', 'menu_batch_history')); ?></span>
  </a>
  </li>

  <li class="nav-item <?php echo is_active(['/vessel/vessel_master.php', '/vessel/view.php', '/vessel/edit.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/vessel/vessel_master.php'); ?>">
      <i class="fas fa-fw fa-ship"></i>
      <span><?= h(t('vessel', 'menu_vessel_master')); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="communication">
    <i class="fas fa-fw fa-comment-dots" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_communication')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/data_correction_message']); ?>">
    <a class="nav-link" href="<?php echo url_for('/data_correction_message/index.php'); ?>">
      <i class="fas fa-fw fa-comment-dots"></i>
      <span><?= h(t('sidebar', 'menu_data_correction_message')); ?></span>
    </a>
  </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="master_data">
    <i class="fas fa-fw fa-database" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_master_data')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/port']); ?>">
    <a class="nav-link" href="<?php echo url_for('/port/index.php'); ?>">
      <i class="fas fa-fw fa-anchor"></i>
      <span><?= h(t('sidebar', 'menu_ports')); ?></span>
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
