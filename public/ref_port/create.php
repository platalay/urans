<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin']);

redirect_to(url_for('/ref_port/index.php?open=create'));
