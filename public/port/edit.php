<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['admin']);

if (is_post_request()) {
    http_response_code(403);
    echo h(t('common', 'unauthorized'));
    exit;
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id <= 0) {
    redirect_to(url_for('/ref_port/index.php'));
}

redirect_to(url_for('/ref_port/edit.php?id=' . urlencode((string) $id)));
