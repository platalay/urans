<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();
require_roles(['superuser', 'admin', 'inspector', 'liaison', 'neighboring']);

$page_title = t('vessel', 'menu_vessel_master');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();
$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

$sql = "
    SELECT
        id,
        license_no,
        vessel_name,
        owner_name,
        vessel_type,
        flag_country,
        registry_id,
        length_m,
        width_m,
        gross_tonnage_gt,
        data_status,
        first_seen_batch_id,
        last_seen_batch_id,
        last_seen_at,
        created_at,
        updated_at
    FROM vessel_master
    WHERE id = :id
      AND deleted_at IS NULL
    LIMIT 1
";

$stmt = $database->prepare($sql);
$stmt->bindValue(':id', $id, PDO::PARAM_INT);
$stmt->execute();
$vessel = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vessel) {
    redirect_to(url_for('/vessel/vessel_master.php'));
}

$sql_licenses = "
    SELECT license_no
    FROM vessel_licenses
    WHERE vessel_id = :vessel_id
    ORDER BY id ASC
";
$stmt_licenses = $database->prepare($sql_licenses);
$stmt_licenses->bindValue(':vessel_id', $id, PDO::PARAM_INT);
$stmt_licenses->execute();
$licenses = $stmt_licenses->fetchAll(PDO::FETCH_COLUMN) ?: [];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?= h(t('common', 'view')); ?></h1>

        <a href="<?= url_for('/vessel/vessel_master.php'); ?>" class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?= h(t('common', 'back')); ?>
        </a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?= h(t('vessel', 'menu_vessel_master')); ?></h6>
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'id')); ?></div>
                    <div class="font-weight-bold"><?= h((string) $vessel['id']); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'vessel_name')); ?></div>
                    <div class="font-weight-bold"><?= h((string) ($vessel['vessel_name'] ?? '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'registry_id')); ?></div>
                    <div class="font-weight-bold"><?= h((string) ($vessel['registry_id'] ?? '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'flag_country')); ?></div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['flag_country'] ?? '') !== '' ? $vessel['flag_country'] : '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'vessel_type')); ?></div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['vessel_type'] ?? '') !== '' ? $vessel['vessel_type'] : '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'owner_name')); ?></div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['owner_name'] ?? '') !== '' ? $vessel['owner_name'] : '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'license_no')); ?> (vessel_master)</div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['license_no'] ?? '') !== '' ? $vessel['license_no'] : '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'length_m')); ?></div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['length_m'] ?? '') !== '' ? $vessel['length_m'] : '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'width_m')); ?></div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['width_m'] ?? '') !== '' ? $vessel['width_m'] : '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'gross_tonnage_gt')); ?></div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['gross_tonnage_gt'] ?? '') !== '' ? $vessel['gross_tonnage_gt'] : '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'status')); ?></div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['data_status'] ?? '') !== '' ? $vessel['data_status'] : '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?= h(t('vessel', 'updated_at')); ?></div>
                    <div class="font-weight-bold"><?= h((string) (($vessel['updated_at'] ?? '') !== '' ? $vessel['updated_at'] : '-')); ?></div>
                </div>

                <div class="col-md-12 mb-3">
                    <div class="small text-muted mb-2"><?= h(t('vessel', 'license_no')); ?> (vessel_licenses)</div>
                    <?php if (empty($licenses)) { ?>
                        <div class="text-muted">-</div>
                    <?php } else { ?>
                        <?php foreach ($licenses as $license_item) { ?>
                            <span class="badge badge-info mr-1 mb-1"><?= h((string) $license_item); ?></span>
                        <?php } ?>
                    <?php } ?>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
