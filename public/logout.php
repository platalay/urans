<?php
define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/private/initialize.php';

$session->logout();
redirect_to(url_for('/login.php'));


