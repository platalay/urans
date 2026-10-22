<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

$batch_id = filter_input(INPUT_GET, 'batch_id', FILTER_VALIDATE_INT);

if (!$batch_id) {
    $_SESSION['message'] = t('vessel', 'batch_not_found');
    $_SESSION['message_type'] = 'warning';
    redirect_to(url_for('/vessel/batches/index.php'));
}

redirect_to(url_for('/vessel/batches/view.php?id=' . (int) $batch_id . '#snapshot'));