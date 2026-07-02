<?php
define('ROOT_PATH', dirname(__DIR__));
require_once ROOT_PATH . '/private/initialize.php';

Audit::log('LOGOUT', 'users', $_SESSION['user_id'] ?? null, 'User logged out');
$session->logout();
redirect_to(url_for('/login.php'));


