<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
http_response_code(403);
echo h(t('common', 'unauthorized'));
