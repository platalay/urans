<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['liaison']);

http_response_code(410);
echo h(t('vessel', 'vessel_delete_unavailable'));
