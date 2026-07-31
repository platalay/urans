<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'liaison', 'superuser', 'admin']);

$page_title = t('port', 'view_title');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();
$id = $_GET['id'] ?? '';

if (empty($id)) {
    redirect_to(url_for('/port/index.php'));
}

$sql = "
    SELECT
        id,
        port_name_th,
        port_name_en,
        license_no,
        pipo_center,
        operator_name,
        province,
        port_activity_type,
        is_active,
        created_at,
        updated_at
    FROM ref_port
    WHERE id = :id
    LIMIT 1
";

$stmt = $database->prepare($sql);
$stmt->bindValue(':id', $id);
$stmt->execute();
$port = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$port) {
    redirect_to(url_for('/port/index.php'));
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('port', 'view_title')); ?></h1>

        <a href="<?php echo url_for('/port/index.php'); ?>" class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?php echo h(t('common', 'back')); ?>
        </a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('common', 'view')); ?></h6>
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3">
                    <div class="small text-muted">ID</div>
                    <div class="font-weight-bold"><?php echo h((string) $port['id']); ?></div>
                </div>

                <div class="col-md-3 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'status')); ?></div>
                    <div class="font-weight-bold">
                        <?php if ((int) $port['is_active'] === 1) { ?>
                            <span class="badge badge-success"><?php echo h(t('port', 'active')); ?></span>
                        <?php } else { ?>
                            <span class="badge badge-secondary"><?php echo h(t('port', 'inactive')); ?></span>
                        <?php } ?>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'port_name_th')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) ($port['port_name_th'] ?? '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'port_name_en')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($port['port_name_en'] ?? '') !== '' ? $port['port_name_en'] : '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'license_no')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($port['license_no'] ?? '') !== '' ? $port['license_no'] : '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'pipo_center')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($port['pipo_center'] ?? '') !== '' ? $port['pipo_center'] : '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'operator_name')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($port['operator_name'] ?? '') !== '' ? $port['operator_name'] : '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'province')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($port['province'] ?? '') !== '' ? $port['province'] : '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'port_activity_type')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($port['port_activity_type'] ?? '') !== '' ? $port['port_activity_type'] : '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'created_at')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($port['created_at'] ?? '') !== '' ? $port['created_at'] : '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('port', 'updated_at')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) (($port['updated_at'] ?? '') !== '' ? $port['updated_at'] : '-')); ?></div>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
