<!-- Page Wrapper -->
<div id="wrapper">

<ul class="navbar-nav bg-gradient-<?php echo role_theme(); ?> sidebar sidebar-dark accordion"
    id="accordionSidebar">

  <a class="sidebar-brand d-flex align-items-center justify-content-center"
     href="<?php echo url_for('/neighboring/index.php'); ?>">

    <div class="sidebar-brand-icon">
      <img src="<?php echo url_for('/assets/imgs/logos/png/white/logo-white.png'); ?>"
           alt="URANS Logo"
           style="width:48px;height:48px;object-fit:contain;">
    </div>

    <div class="sidebar-brand-text mx-3">
      URANS <br>
      <small style="font-size:0.75rem;letter-spacing:1px;">
        NEIGHBORING
      </small>
    </div>

  </a>

  <hr class="sidebar-divider my-0">

  <li class="nav-item <?php echo is_active(['/neighboring/index.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/neighboring/index.php'); ?>">
      <i class="fas fa-fw fa-tachometer-alt"></i>
      <span>Dashboard</span>
    </a>
  </li>

  <hr class="sidebar-divider">

  <div class="sidebar-heading">
    Vessel Data
  </div>

  <li class="nav-item <?php echo is_active(['/vessel/vessel_master.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/vessel/vessel_master.php'); ?>">
      <i class="fas fa-fw fa-ship"></i>
      <span>Vessel Master</span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active(['/vessel/upload_registry.ph']); ?>">
    <a class="nav-link" href="<?php echo url_for('/vessel/upload_registry.php'); ?>">
      <i class="fas fa-fw fa-plus-circle"></i>
      <span>Add Vessel file</span>
    </a>
  </li>

  <li class="nav-item <?php echo is_active(['/vessel/add.php']); ?>">
    <a class="nav-link" href="<?php echo url_for('/vessel/add.php'); ?>">
      <i class="fas fa-fw fa-plus-circle"></i>
      <span>Add a Vessel</span>
    </a>
  </li>

  <hr class="sidebar-divider d-none d-md-block">

  <div class="text-center d-none d-md-inline">
    <button class="rounded-circle border-0"
            id="sidebarToggle"></button>
  </div>

</ul>