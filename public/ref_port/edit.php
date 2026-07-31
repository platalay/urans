<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['superuser', 'admin']);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id <= 0) {
    redirect_to(url_for('/ref_port/index.php'));
}

redirect_to(url_for('/ref_port/index.php?open=edit&id=' . urlencode((string) $id)));
