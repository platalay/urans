<?php

define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/private/initialize.php';

$lang = $_GET['lang'] ?? 'th';

$allowed = ['th', 'en'];

if(in_array($lang, $allowed)) {
  $_SESSION['lang'] = $lang;
}

$redirect = $_SERVER['HTTP_REFERER'] ?? url_for('/');

redirect_to($redirect);