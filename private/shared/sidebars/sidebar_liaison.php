<!-- Page Wrapper -->
<div id="wrapper">

<!-- Sidebar -->
<ul class="navbar-nav bg-gradient-<?php echo role_theme(); ?> sidebar sidebar-dark accordion"
    id="accordionSidebar">

  <!-- Sidebar Brand -->
  <a class="sidebar-brand d-flex align-items-center justify-content-center"
     href="<?php echo url_for('/liaison/index.php'); ?>">

    <div class="sidebar-brand-icon">

      <img src="<?php echo url_for('/assets/imgs/logos/png/white/logo-white.png'); ?>"
           alt="URANS Logo"
           style="width:48px;height:48px;object-fit:contain;">

    </div>

    <div class="sidebar-brand-text mx-3">

      URANS <br>

      <small style="font-size:0.75rem;letter-spacing:1px;">
        LIAISON
      </small>

    </div>

  </a>

  <!-- Divider -->
  <hr class="sidebar-divider my-0">

  <!-- Dashboard -->
  <li class="nav-item <?php echo is_active(['/liaison/index.php']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/liaison/index.php'); ?>">

      <i class="fas fa-fw fa-tachometer-alt"></i>

      <span><?php echo t('sidebar', 'menu_dashboard'); ?></span>

    </a>

  </li>
  
  <!-- User Management --><!-- 
  <li class="nav-item <?php echo is_active(['/liaison/users']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/liaison/users/index.php'); ?>">

      <i class="fas fa-fw fa-users"></i>

      <span><?php echo t('sidebar', 'menu_users'); ?></span>

    </a>

  </li>-->

  <!-- Countries --><!-- 
  <li class="nav-item <?php echo is_active(['/liaison/countries']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/liaison/countries/index.php'); ?>">

      <i class="fas fa-fw fa-globe"></i>

      <span><?php echo t('sidebar', 'menu_countries'); ?></span>

    </a>

  </li>-->

  <!-- Models --><!-- 
  <li class="nav-item <?php echo is_active(['/liaison/models']); ?>">

    <a class="nav-link"
       href="<?php echo url_for('/liaison/models/index.php'); ?>">

      <i class="fas fa-fw fa-brain"></i>

      <span><?php echo t('sidebar', 'menu_models'); ?></span>

    </a>

  </li>
  -->
  <!-- Divider -->
  <hr class="sidebar-divider">

  <!-- Sidebar Toggler -->
  <div class="text-center d-none d-md-inline">

    <button class="rounded-circle border-0"
            id="sidebarToggle"></button>

  </div>

</ul>
<!-- End of Sidebar -->