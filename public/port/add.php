<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['admin']);

if (is_post_request()) {
    http_response_code(403);
    echo h(t('common', 'unauthorized'));
    exit;
}

redirect_to(url_for('/ref_port/index.php'));
