<?php

define('APP_ENV', 'development');

define('DB_HOST', 'localhost');
define('DB_NAME', 'urans');
define('DB_USER', 'root');
define('DB_PASS', 'dofP@ssw0rd?');
define('DB_CHARSET', 'utf8mb4');

define('SESSION_NAME', 'URANS_SESSION');
define('CSRF_TOKEN_NAME', 'csrf_token');

if (APP_ENV === 'development') {
    ini_set('display_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    error_reporting(0);
}