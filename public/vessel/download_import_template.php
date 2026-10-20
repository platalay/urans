<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

$template_path = STORAGE_PATH . '/templates/vessel_import_template.xlsx';

if (!is_file($template_path) || !is_readable($template_path)) {
    http_response_code(404);
    exit;
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="vessel_import_template.xlsx"');
header('Content-Length: ' . (string) filesize($template_path));
header('X-Content-Type-Options: nosniff');

readfile($template_path);
exit;