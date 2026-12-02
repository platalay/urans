<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector', 'admin', 'superuser']);
require_operational_records_read_request();

$page_title = t('transhipment_controls', 'view_title');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();
$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    redirect_to(url_for('/transhipment_controls/index.php'));
}

$stmt = $database->prepare(
    "
    SELECT
        tc.*,
        n.vessel_name,
        n.registry_no,
        n.notification_status,
        np.port_order,
        COALESCE(np_port.port_name_th, np_port.port_name_en, tc.port_name_snapshot) AS notification_port_name,
        COALESCE(ap.port_name_th, ap.port_name_en, tc.port_raw_text, tc.port_name_snapshot) AS actual_port_name
    FROM transhipment_controls tc
    INNER JOIN notifications n
        ON n.id = tc.notification_id
    LEFT JOIN notification_port np
        ON np.id = tc.notification_port_id
    LEFT JOIN ref_port np_port
        ON np_port.id = np.port_id
    LEFT JOIN ref_port ap
        ON ap.id = tc.port_id
    WHERE tc.id = :id
    LIMIT 1
    "
);
$stmt->bindValue(':id', $id, PDO::PARAM_INT);
$stmt->execute();
$control = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

if (!$control) {
    redirect_to(url_for('/transhipment_controls/index.php'));
}

$stmt_importers = $database->prepare(
    "
    SELECT
        tci.person_id,
        tci.importer_name_snapshot,
        tci.is_active,
        tci.source_type,
        rp.full_name
    FROM transhipment_control_importers tci
    LEFT JOIN ref_person rp
        ON rp.id = tci.person_id
    WHERE tci.transhipment_control_id = :id
    ORDER BY tci.id ASC
    "
);
$stmt_importers->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_importers->execute();
$importers = $stmt_importers->fetchAll(PDO::FETCH_ASSOC) ?: [];

$stmt_inspectors = $database->prepare(
    "
    SELECT
        tcs.user_id,
        tcs.inspector_name_snapshot,
        tcs.is_active,
        tcs.source_type,
        u.full_name
    FROM transhipment_control_inspectors tcs
    LEFT JOIN users u
        ON u.id = tcs.user_id
    WHERE tcs.transhipment_control_id = :id
    ORDER BY tcs.id ASC
    "
);
$stmt_inspectors->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_inspectors->execute();
$inspectors = $stmt_inspectors->fetchAll(PDO::FETCH_ASSOC) ?: [];

$stmt_audits = $database->prepare(
    "
    SELECT
        created_at,
        username,
        action,
        description,
        ip_address
    FROM audit_logs
    WHERE target_table = 'transhipment_controls'
      AND record_id = :id
    ORDER BY created_at DESC
    LIMIT 20
    "
);
$stmt_audits->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_audits->execute();
$audit_rows = $stmt_audits->fetchAll(PDO::FETCH_ASSOC) ?: [];

$is_inspector = ((string) $session->role) === 'inspector';

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('transhipment_controls', 'view_title')); ?></h1>

        <div>
            <?php if ($is_inspector) { ?>
                <a href="<?php echo url_for('/transhipment_controls/edit.php?id=' . urlencode((string) $id)); ?>" class="btn btn-warning btn-sm shadow-sm mr-2">
                    <i class="fas fa-edit fa-sm text-white-50"></i>
                    <?php echo h(t('common', 'edit')); ?>
                </a>
            <?php } ?>

            <a href="<?php echo url_for('/transhipment_controls/index.php'); ?>" class="btn btn-secondary btn-sm shadow-sm">
                <i class="fas fa-arrow-left fa-sm text-white-50"></i>
                <?php echo h(t('transhipment_controls', 'back_to_list')); ?>
            </a>
        </div>
    </div>

    <?php if (!empty($_SESSION['message'])) { ?>
        <div class="alert alert-success"><?php echo h((string) $_SESSION['message']); ?></div>
        <?php unset($_SESSION['message']); ?>
    <?php } ?>

    <?php if (!empty($_SESSION['error'])) { ?>
        <div class="alert alert-danger"><?php echo h((string) $_SESSION['error']); ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'notification_section')); ?></h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3"><div class="small text-muted">ID</div><div class="font-weight-bold"><?php echo h((string) $control['id']); ?></div></div>
                <div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'notification')); ?></div><div class="font-weight-bold"><?php echo h((string) $control['notification_id']); ?></div></div>
                <div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'vessel')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['vessel_name'] ?? '-')); ?></div></div>
                <div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'registry')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['registry_no'] ?? '-')); ?></div></div>
                <div class="col-md-6 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'notification_port')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['notification_port_name'] ?? '-')); ?></div></div>
                <div class="col-md-6 mb-3"><div class="small text-muted"><?php echo h(t('notification', 'status')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['notification_status'] ?? '-')); ?></div></div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'actual_control_section')); ?></h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'actual_port')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['actual_port_name'] ?? '-')); ?></div></div>
                <div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'control_date')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['control_date'] ?? '-')); ?></div></div>
                <div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'time')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['control_start_time'] ?? '-')); ?> - <?php echo h((string) ($control['control_end_time'] ?? '-')); ?></div></div>
                <div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'control_status')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['control_status'] ?? '-')); ?></div></div>
                <div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'unloading_status')); ?></div><div class="font-weight-bold"><?php echo h((string) ($control['unloading_status'] ?? '-')); ?></div></div>
                <div class="col-md-4 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'is_port_changed')); ?></div><div class="font-weight-bold"><?php echo ((int) ($control['is_port_changed'] ?? 0) === 1) ? h(t('transhipment_controls', 'yes')) : h(t('transhipment_controls', 'no')); ?></div></div>
                <div class="col-md-12 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'port_raw_text')); ?></div><div><?php echo h((string) ($control['port_raw_text'] ?? '-')); ?></div></div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'weight_section')); ?></h6>
        </div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'requested_weight_kg')); ?></div><div class="font-weight-bold"><?php echo $control['requested_weight_kg'] === null ? '-' : h(number_format((float) $control['requested_weight_kg'], 2)); ?></div></div>
                <div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'estimated_weight_kg')); ?></div><div class="font-weight-bold"><?php echo $control['estimated_weight_kg'] === null ? '-' : h(number_format((float) $control['estimated_weight_kg'], 2)); ?></div></div>
                <div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'actual_weight_kg')); ?></div><div class="font-weight-bold"><?php echo $control['actual_weight_kg'] === null ? '-' : h(number_format((float) $control['actual_weight_kg'], 2)); ?></div></div>
                <div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'difference_weight_kg')); ?></div><div class="font-weight-bold"><?php echo $control['difference_weight_kg'] === null ? '-' : h(number_format((float) $control['difference_weight_kg'], 2)); ?></div></div>
                <div class="col-md-3 mb-3"><div class="small text-muted"><?php echo h(t('transhipment_controls', 'difference_percent')); ?></div><div class="font-weight-bold"><?php echo $control['difference_percent'] === null ? '-' : h(number_format((float) $control['difference_percent'], 2) . ' %'); ?></div></div>
            </div>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'importers_section')); ?></h6>
        </div>
        <div class="card-body">
            <?php if (empty($importers)) { ?>
                <span class="text-muted"><?php echo h(t('transhipment_controls', 'none_selected')); ?></span>
            <?php } else { ?>
                <?php foreach ($importers as $importer) { ?>
                    <?php
                    $name = trim((string) ($importer['full_name'] ?? ''));
                    if ($name === '') {
                        $name = trim((string) ($importer['importer_name_snapshot'] ?? '-'));
                    }
                    $is_active = (int) ($importer['is_active'] ?? 0) === 1;
                    ?>
                    <span class="badge <?php echo $is_active ? 'badge-info' : 'badge-secondary'; ?> mr-1 mb-1">
                        <?php echo h($name); ?>
                        (<?php echo h($is_active ? t('transhipment_controls', 'active') : t('transhipment_controls', 'inactive')); ?>)
                    </span>
                <?php } ?>
            <?php } ?>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'inspectors_section')); ?></h6>
        </div>
        <div class="card-body">
            <?php if (empty($inspectors)) { ?>
                <span class="text-muted"><?php echo h(t('transhipment_controls', 'none_selected')); ?></span>
            <?php } else { ?>
                <?php foreach ($inspectors as $inspector) { ?>
                    <?php
                    $name = trim((string) ($inspector['full_name'] ?? ''));
                    if ($name === '') {
                        $name = trim((string) ($inspector['inspector_name_snapshot'] ?? '-'));
                    }
                    $is_active = (int) ($inspector['is_active'] ?? 0) === 1;
                    ?>
                    <span class="badge <?php echo $is_active ? 'badge-primary' : 'badge-secondary'; ?> mr-1 mb-1">
                        <?php echo h($name); ?>
                        (<?php echo h($is_active ? t('transhipment_controls', 'active') : t('transhipment_controls', 'inactive')); ?>)
                    </span>
                <?php } ?>
            <?php } ?>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'remark_section')); ?></h6>
        </div>
        <div class="card-body">
            <?php echo h((string) ($control['remark'] ?? '-')); ?>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'audit_section')); ?></h6>
        </div>
        <div class="card-body">
            <?php if (empty($audit_rows)) { ?>
                <span class="text-muted">-</span>
            <?php } else { ?>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm">
                        <thead>
                            <tr>
                                <th>Date Time</th>
                                <th>User</th>
                                <th>Action</th>
                                <th>Description</th>
                                <th>IP</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($audit_rows as $audit_row) { ?>
                                <tr>
                                    <td><?php echo h((string) ($audit_row['created_at'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($audit_row['username'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($audit_row['action'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($audit_row['description'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($audit_row['ip_address'] ?? '-')); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            <?php } ?>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
