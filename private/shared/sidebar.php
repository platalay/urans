<?php

$role = $session->role ?? '';

switch($role) {

  case 'superuser':
    include(SHARED_PATH . '/sidebars/sidebar_superuser.php');
    break;

  case 'admin':
    include(SHARED_PATH . '/sidebars/sidebar_admin.php');
    break;

  case 'inspector':
    include(SHARED_PATH . '/sidebars/sidebar_inspector.php');
    break;

  case 'liaison':
    include(SHARED_PATH . '/sidebars/sidebar_liaison.php');
    break;

  case 'neighboring':
    include(SHARED_PATH . '/sidebars/sidebar_neighboring.php');
    break;

  case 'international':
    include(SHARED_PATH . '/sidebars/sidebar_international.php');
    break;

  case 'executive':
    include(SHARED_PATH . '/sidebars/sidebar_executive.php');
    break;

  default:
    include(SHARED_PATH . '/sidebars/sidebar_guest.php');
    break;
}