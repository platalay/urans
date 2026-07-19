<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['admin']);
NotificationService::dispatch('PASSWORD_CHANGE', [
    'actor_id' => $session->get_user_id()
]);
$page_title = t('admin', 'admin_dashboard');
$show_top_search = false;
$show_notifications = true;
$extra_css = [];
$extra_js = [];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <h1 class="h3 mb-4 text-gray-800">
        <?php echo t('dashboard', 'title'); ?>
    </h1>

    <?php
    $dashboard_layouts = require_once(PRIVATE_PATH . '/dashboard/dashboard_config.php');

    $current_role = $session->role ?? '';

    $dashboard_layout = $dashboard_layouts[$current_role] ?? [];

    include(PRIVATE_PATH . '/dashboard/dashboard_renderer.php');
    ?>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>