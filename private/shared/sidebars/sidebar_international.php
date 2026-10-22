<!-- Page Wrapper -->
<div id="wrapper">

<!-- Sidebar -->
<ul class="navbar-nav sidebar sidebar-dark accordion"
    id="accordionSidebar">

  <!-- Sidebar Brand -->
  <a class="sidebar-brand d-flex align-items-center justify-content-center"
     href="<?php echo url_for('/international/index.php'); ?>">

    <div class="sidebar-brand-icon">

      <img src="<?php echo url_for('/assets/imgs/logos/png/white/logo-white.png'); ?>"
           alt="<?php echo h(t('sidebar', 'brand_logo_alt')); ?>"
           style="width:48px;height:48px;object-fit:contain;">

    </div>

    <div class="sidebar-brand-text mx-3">

      URANS <br>

      <small style="font-size:0.75rem;letter-spacing:1px;">
        <?php echo h(t('sidebar', 'brand_role_international')); ?>
      </small>

    </div>

  </a>

  <!-- Divider -->
  <hr class="sidebar-divider my-0">

  <li class="nav-item <?php echo is_active(['/international/index.php']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/international/index.php'); ?>">

      <i class="fas fa-fw fa-tachometer-alt"></i>

      <span><?php echo t('sidebar', 'menu_dashboard'); ?></span>

    </a>

  </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="analytics_risk">
    <i class="fas fa-fw fa-chart-line" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_analytics_risk')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/statistics/index.php']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/statistics/index.php'); ?>">

      <i class="fas fa-fw fa-chart-bar"></i>

      <span><?php echo t('sidebar', 'menu_statistics_page'); ?></span>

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
      <span><?php echo t('sidebar', 'menu_compliance_records'); ?></span>
    </a>

    <div id="collapseComplianceRecords"
         class="collapse <?php echo is_active(['/compliance_records'], true); ?>">
      <div class="bg-white py-2 collapse-inner rounded">
        <h6 class="collapse-header"><?php echo h(t('sidebar', 'menu_compliance_records')); ?></h6>
        <a class="collapse-item <?php echo is_active(['/compliance_records']); ?>" href="<?php echo url_for('/compliance_records/index.php'); ?>">
          <?= h(t('compliance', 'all_records')); ?>
        </a>
      </div>
    </div>
  </li>

  <hr class="sidebar-divider">
  <div class="sidebar-heading sidebar-section" data-sidebar-section="system">
    <i class="fas fa-fw fa-cogs" aria-hidden="true"></i>
    <span><?= h(t('sidebar', 'section_system')); ?></span>
  </div>

  <li class="nav-item <?php echo is_active(['/audit_logs']); ?>">
      <a class="nav-link" href="<?= url_for('/audit_logs/index.php'); ?>">
        <i class="fas fa-clipboard-list"></i>
        <span><?= h(t('sidebar', 'menu_audit_logs')); ?></span>
      </a>
    </li>

<!--
  <li class="nav-item <?php echo is_active(['/international/users']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/international/users/index.php'); ?>">

      <i class="fas fa-fw fa-users"></i>

      <span><?php echo t('sidebar', 'menu_users'); ?></span>

    </a>

  </li>-->

<!--
  <li class="nav-item <?php echo is_active(['/international/countries']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/international/countries/index.php'); ?>">

      <i class="fas fa-fw fa-globe"></i>

      <span><?php echo t('sidebar', 'menu_countries'); ?></span>

    </a>

  </li>-->

<!--
  <li class="nav-item <?php echo is_active(['/international/models']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/international/models/index.php'); ?>">

      <i class="fas fa-fw fa-brain"></i>

      <span><?php echo t('sidebar', 'menu_models'); ?></span>

    </a>

  </li>
  -->

  <hr class="sidebar-divider d-none d-md-block">

  <!-- Sidebar Toggler -->
  <div class="text-center d-none d-md-inline">

    <button class="rounded-circle border-0"
            id="sidebarToggle"></button>

  </div>

</ul>
<!-- End of Sidebar -->
