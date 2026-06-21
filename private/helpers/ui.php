<?php

function role_theme() {

  global $session;

  switch($session->role) {

    case 'superuser':
      return 'dark';

    case 'admin':
      return 'primary';

    case 'inspector':
      return 'success';

    case 'liaison':
      return 'info';

    case 'neighboring':
      return 'warning';

    case 'international':
      return 'secondary';

    case 'executive':
      return 'danger';

    default:
      return 'primary';
  }
}

function is_active($patterns = []) {

  $uri = $_SERVER['REQUEST_URI'] ?? '';
  $path = strtolower(parse_url($uri, PHP_URL_PATH));

  foreach($patterns as $pattern) {

    $pattern = strtolower($pattern);

    if(strpos($path, $pattern) !== false) {
      return 'active';
    }
  }

  return '';
}