<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

$_SESSION['message'] = t('vessel', 'manual_add_not_supported');
$_SESSION['message_type'] = 'info';

redirect_to(url_for('/vessel/vessel_master.php'));