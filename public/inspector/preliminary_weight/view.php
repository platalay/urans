<?php

define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'admin']);
require_operational_records_read_request();
$operational_read_only = is_operational_records_read_only();

$page_title = t('preliminary_weight', 'page_title');

$database = Database::connect();

$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    redirect_to(url_for('/inspector/preliminary_weight/index.php'));
}

$sql_weight = "
    SELECT
        npw.*,
        n.vessel_name,
        n.registry_no,
        importers.importer_names,
        assessors.assessor_names
    FROM notification_preliminary_weight npw
    LEFT JOIN notifications n
        ON n.id = npw.notification_id
    LEFT JOIN (
        SELECT
            npi.notification_preliminary_weight_id,
            GROUP_CONCAT(DISTINCT rp.full_name ORDER BY rp.full_name SEPARATOR ', ') AS importer_names
        FROM notification_preliminary_weight_importers npi
        INNER JOIN ref_person rp
            ON rp.id = npi.person_id
           AND rp.person_type = 'OPERATOR'
        GROUP BY npi.notification_preliminary_weight_id
    ) importers
        ON importers.notification_preliminary_weight_id = npw.id
    LEFT JOIN (
        SELECT
            npa.notification_preliminary_weight_id,
            GROUP_CONCAT(DISTINCT u.full_name ORDER BY u.full_name SEPARATOR ', ') AS assessor_names
        FROM notification_preliminary_weight_assessors npa
        INNER JOIN users u
            ON u.id = npa.user_id
           AND u.role = 'inspector'
           AND u.is_active = 1
        GROUP BY npa.notification_preliminary_weight_id
    ) assessors
        ON assessors.notification_preliminary_weight_id = npw.id
    WHERE npw.id = :id
    LIMIT 1
";

$stmt_weight = $database->prepare($sql_weight);
$stmt_weight->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_weight->execute();

$weight = $stmt_weight->fetch(PDO::FETCH_ASSOC);

if (!$weight) {
    redirect_to(url_for('/inspector/preliminary_weight/index.php'));
}

$sql_importers = "
    SELECT DISTINCT
        rp.id,
        rp.full_name
    FROM notification_preliminary_weight_importers npi
    INNER JOIN ref_person rp
        ON rp.id = npi.person_id
       AND rp.person_type = 'OPERATOR'
    WHERE npi.notification_preliminary_weight_id = :id
    ORDER BY rp.full_name ASC
";

$stmt_importers = $database->prepare($sql_importers);
$stmt_importers->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_importers->execute();

$importers = $stmt_importers->fetchAll(PDO::FETCH_ASSOC) ?: [];

$sql_assessors = "
    SELECT DISTINCT
        u.id,
        u.full_name
    FROM notification_preliminary_weight_assessors npa
    INNER JOIN users u
        ON u.id = npa.user_id
       AND u.role = 'inspector'
       AND u.is_active = 1
    WHERE npa.notification_preliminary_weight_id = :id
    ORDER BY u.full_name ASC
";

$stmt_assessors = $database->prepare($sql_assessors);
$stmt_assessors->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_assessors->execute();

$assessors = $stmt_assessors->fetchAll(PDO::FETCH_ASSOC) ?: [];

$excess_percent = (float) ($weight['excess_percent'] ?? 0);
$badge_class = 'badge-success';

if ($excess_percent > 10) {
    $badge_class = 'badge-danger';
} elseif ($excess_percent > 5) {
    $badge_class = 'badge-warning';
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('preliminary_weight', 'page_title')); ?></h1>

        <div>
            <?php if (!$operational_read_only): ?>
            <a href="<?php echo url_for('/inspector/preliminary_weight/edit.php?id=' . urlencode((string) $id)); ?>"
               class="btn btn-warning btn-sm shadow-sm mr-2">
                <i class="fas fa-edit fa-sm text-white-50"></i>
                <?php echo h(t('common', 'edit')); ?>
            </a>
            <?php endif; ?>

            <a href="<?php echo url_for('/inspector/preliminary_weight/index.php'); ?>"
               class="btn btn-secondary btn-sm shadow-sm">
                <i class="fas fa-arrow-left fa-sm text-white-50"></i>
                <?php echo h(t('common', 'back')); ?>
            </a>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('common', 'view')); ?></h6>
        </div>

        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('preliminary_weight', 'notification_id')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) $weight['notification_id']); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('preliminary_weight', 'assessment_date')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) ($weight['assessment_date'] ?? '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('preliminary_weight', 'excess_percent')); ?></div>
                    <div>
                        <span class="badge <?php echo h($badge_class); ?>">
                            <?php echo h(number_format($excess_percent, 2)); ?> %
                        </span>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('preliminary_weight', 'vessel_name')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) ($weight['vessel_name'] ?? '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted"><?php echo h(t('operational_records', 'registry_no')); ?></div>
                    <div class="font-weight-bold"><?php echo h((string) ($weight['registry_no'] ?? '-')); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('preliminary_weight', 'cc_weight_kg')); ?></div>
                    <div class="font-weight-bold"><?php echo h(number_format((float) ($weight['cc_weight_kg'] ?? 0), 2)); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('preliminary_weight', 'estimated_weight_kg')); ?></div>
                    <div class="font-weight-bold"><?php echo h(number_format((float) ($weight['estimated_weight_kg'] ?? 0), 2)); ?></div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="small text-muted"><?php echo h(t('preliminary_weight', 'excess_weight_kg')); ?></div>
                    <div class="font-weight-bold"><?php echo h(number_format((float) ($weight['excess_weight_kg'] ?? 0), 2)); ?></div>
                </div>

                <div class="col-md-12 mb-3">
                    <div class="small text-muted"><?php echo h(t('preliminary_weight', 'remark')); ?></div>
                    <div><?php echo h((string) ($weight['remark'] ?? '-')); ?></div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted mb-2"><?php echo h(t('preliminary_weight', 'selected_importers')); ?></div>

                    <?php if (empty($importers)) { ?>
                        <span class="text-muted"><?php echo h(t('preliminary_weight', 'no_importers_selected')); ?></span>
                    <?php } else { ?>
                        <?php foreach ($importers as $importer) { ?>
                            <span class="badge badge-info mr-1 mb-1"><?php echo h((string) $importer['full_name']); ?></span>
                        <?php } ?>
                    <?php } ?>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="small text-muted mb-2"><?php echo h(t('preliminary_weight', 'selected_assessors')); ?></div>

                    <?php if (empty($assessors)) { ?>
                        <span class="text-muted"><?php echo h(t('preliminary_weight', 'no_assessors_selected')); ?></span>
                    <?php } else { ?>
                        <?php foreach ($assessors as $assessor) { ?>
                            <span class="badge badge-secondary mr-1 mb-1"><?php echo h((string) $assessor['full_name']); ?></span>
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
