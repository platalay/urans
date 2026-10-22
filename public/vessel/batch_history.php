<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

redirect_to(url_for('/vessel/batches/index.php'));