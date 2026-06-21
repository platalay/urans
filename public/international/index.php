<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['international']);

$page_title = 'International Dashboard';
$show_top_search = false;
$show_notifications = true;
$extra_css = [];
$extra_js = [];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

  <h1 class="h3 mb-4 text-gray-800">International Dashboard</h1>

  <div class="card shadow mb-4">
    <div class="card-body">
      Login สำเร็จ และเข้าสู่หน้า International Dashboard แล้ว
    </div>
  </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>