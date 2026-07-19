<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('notification', 'view_notification');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

$id = $_GET['id'] ?? null;

if (!$id) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* Load notification */
$sql_notification = "
    SELECT *
    FROM notifications
    WHERE id = :id
    LIMIT 1
";

$stmt_notification = $database->prepare($sql_notification);
$stmt_notification->execute([
    ':id' => $id
]);

$notification = $stmt_notification->fetch();

if (!$notification) {
    redirect_to(url_for('/inspector/notification/index.php'));
}

/* Existing CC */
$sql_cc = "
    SELECT cc_no
    FROM notification_cc
    WHERE notification_id = :notification_id
    ORDER BY id ASC
";

$stmt_cc = $database->prepare($sql_cc);
$stmt_cc->execute([
    ':notification_id' => $id
]);

$cc_rows = $stmt_cc->fetchAll();

/* Existing Species */
$sql_species = "
    SELECT
        rs.th_name,
        rs.en_name
    FROM notification_species ns
    INNER JOIN ref_species rs
        ON rs.id = ns.species_id
    WHERE ns.notification_id = :notification_id
    ORDER BY ns.id ASC
";

$stmt_species = $database->prepare($sql_species);
$stmt_species->execute([
    ':notification_id' => $id
]);

$species_rows = $stmt_species->fetchAll();

/* Workflow status */
$sql_status = "
    SELECT
        EXISTS (
            SELECT 1
            FROM notification_preliminary_weight pw
            WHERE pw.notification_id = :weight_notification_id
        ) AS has_weight,

        EXISTS (
            SELECT 1
            FROM notification_port np
            WHERE np.notification_id = :port_notification_id
        ) AS has_port
";

$stmt_status = $database->prepare($sql_status);
$stmt_status->execute([
    ':weight_notification_id' => $id,
    ':port_notification_id' => $id
]);

$status = $stmt_status->fetch();

$has_weight = (int)($status['has_weight'] ?? 0) === 1;
$has_port = (int)($status['has_port'] ?? 0) === 1;
$is_complete = $has_weight && $has_port;

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">

        <h1 class="h3 mb-0 text-gray-800">
            <?php echo t('notification', 'view_notification'); ?>
        </h1>

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary btn-sm">
            <?php echo t('notification', 'back'); ?>
        </a>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'notification_information'); ?>
            </h6>
        </div>

        <div class="card-body">

            <div class="form-row">

                <div class="form-group col-md-6">
                    <label><?php echo t('notification', 'vessel_name'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['vessel_name']); ?>"
                           readonly>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'license'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['license_no']); ?>"
                           readonly>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'activity'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php
                                if ($notification['activity_type'] === 'TRANSSHIPMENT') {
                                    echo h(t('notification', 'transshipment'));
                                } elseif ($notification['activity_type'] === 'ICE_SUPPLY') {
                                    echo h(t('notification', 'ice_supply'));
                                } else {
                                    echo h(t('notification', 'other'));
                                }
                           ?>"
                           readonly>
                </div>

            </div>

            <div class="form-row">

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'date'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['notification_date']); ?>"
                           readonly>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'time'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h(substr((string)$notification['notification_time'], 0, 5)); ?>"
                           readonly>
                </div>

                <div class="form-group col-md-6">
                    <label><?php echo t('notification', 'remark'); ?></label>
                    <input type="text"
                           class="form-control"
                           value="<?php echo h($notification['remark']); ?>"
                           readonly>
                </div>

            </div>

        </div>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'cc_information'); ?>
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($cc_rows)) { ?>

                <div class="alert alert-secondary mb-0">
                    <?php echo t('notification', 'no_cc'); ?>
                </div>

            <?php } else { ?>

                <?php foreach ($cc_rows as $index => $cc) { ?>
                    <div class="form-group">
                        <label><?php echo t('notification', 'cc_number_label'); ?> <?php echo $index + 1; ?></label>
                        <input type="text"
                               class="form-control"
                               value="<?php echo h($cc['cc_no']); ?>"
                               readonly>
                    </div>
                <?php } ?>

            <?php } ?>

        </div>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'species_information'); ?>
            </h6>
        </div>

        <div class="card-body">

            <?php if (empty($species_rows)) { ?>

                <div class="alert alert-secondary mb-0">
                    <?php echo t('notification', 'no_species'); ?>
                </div>

            <?php } else { ?>

                <?php foreach ($species_rows as $index => $species) { ?>
                    <div class="form-group">
                        <label>
                            <?php echo t('notification', 'species'); ?> <?php echo $index + 1; ?>
                        </label>

                        <input type="text"
                               class="form-control"
                               value="<?php
                                    echo h($species['th_name']);
                                    if (!empty($species['en_name'])) {
                                        echo ' (' . h($species['en_name']) . ')';
                                    }
                               ?>"
                               readonly>
                    </div>
                <?php } ?>

            <?php } ?>

        </div>

    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo t('notification', 'workflow_status'); ?>
            </h6>
        </div>

        <div class="card-body">

            <div class="form-row">

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'weight'); ?></label><br>
                    <?php if ($has_weight) { ?>
                        <span class="badge badge-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo t('notification', 'done'); ?>
                        </span>
                    <?php } else { ?>
                        <span class="badge badge-secondary">
                            <i class="fas fa-clock"></i>
                            <?php echo t('notification', 'pending'); ?>
                        </span>
                    <?php } ?>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'port'); ?></label><br>
                    <?php if ($has_port) { ?>
                        <span class="badge badge-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo t('notification', 'done'); ?>
                        </span>
                    <?php } else { ?>
                        <span class="badge badge-secondary">
                            <i class="fas fa-clock"></i>
                            <?php echo t('notification', 'pending'); ?>
                        </span>
                    <?php } ?>
                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'risk'); ?></label><br>

                    <?php if (!$is_complete) { ?>

                        <span class="badge badge-secondary">
                            <i class="fas fa-clock"></i>
                            <?php echo t('notification', 'pending'); ?>
                        </span>

                    <?php } elseif ($notification['risk_status'] === 'PENDING') { ?>

                        <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($id)); ?>"
                           class="badge badge-info">
                            <i class="fas fa-play-circle"></i>
                            <?php echo t('notification', 'assess'); ?>
                        </a>

                    <?php } elseif ($notification['risk_status'] === 'HIGH') { ?>

                        <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($id)); ?>"
                           class="badge badge-danger">
                            <i class="fas fa-exclamation-triangle"></i>
                            <?php echo t('notification', 'high'); ?>
                        </a>

                    <?php } elseif ($notification['risk_status'] === 'MEDIUM') { ?>

                        <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($id)); ?>"
                           class="badge badge-warning">
                            <i class="fas fa-exclamation-circle"></i>
                            <?php echo t('notification', 'medium'); ?>
                        </a>

                    <?php } elseif ($notification['risk_status'] === 'LOW') { ?>

                        <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($id)); ?>"
                           class="badge badge-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo t('notification', 'low'); ?>
                        </a>

                    <?php } ?>

                </div>

                <div class="form-group col-md-3">
                    <label><?php echo t('notification', 'status'); ?></label><br>
                    <?php if ($is_complete) { ?>
                        <span class="badge badge-success">
                            <i class="fas fa-check-circle"></i>
                            <?php echo t('notification', 'complete'); ?>
                        </span>
                    <?php } else { ?>
                        <span class="badge badge-warning">
                            <i class="fas fa-clock"></i>
                            <?php echo t('notification', 'pending'); ?>
                        </span>
                    <?php } ?>
                </div>

            </div>

        </div>

    </div>

    <div class="mb-4">

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary">
            <?php echo t('notification', 'back'); ?>
        </a>

        <a href="<?php echo url_for('/inspector/notification/edit.php?id=' . urlencode($id)); ?>"
           class="btn btn-warning">
            <?php echo t('notification', 'edit'); ?>
        </a>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>