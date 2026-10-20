<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'merge_master') {
    http_response_code(410);
    header('Content-Type: text/plain; charset=UTF-8');
    echo t('vessel', 'legacy_merge_retired') . ' ' . url_for('/vessel/import.php');
    exit;
}

redirect_to(url_for('/vessel/import.php'));