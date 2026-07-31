<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('transhipment_controls', 'edit_title');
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
        np.port_order,
        np.port_id AS notification_port_ref_id,
        COALESCE(np_port.port_name_th, np_port.port_name_en, tc.port_name_snapshot) AS notification_port_name
    FROM transhipment_controls tc
    INNER JOIN notifications n
        ON n.id = tc.notification_id
    LEFT JOIN notification_port np
        ON np.id = tc.notification_port_id
    LEFT JOIN ref_port np_port
        ON np_port.id = np.port_id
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

$port_options = $database->query(
    "SELECT id, port_name_th, port_name_en FROM ref_port WHERE is_active = 1 ORDER BY port_name_th ASC"
)->fetchAll(PDO::FETCH_ASSOC) ?: [];

$importer_options = $database->query(
    "SELECT id, full_name FROM ref_person WHERE person_type = 'OPERATOR' AND is_active = 1 ORDER BY full_name ASC"
)->fetchAll(PDO::FETCH_ASSOC) ?: [];

$inspector_options = $database->query(
    "SELECT id, full_name FROM users WHERE role = 'inspector' AND is_active = 1 ORDER BY full_name ASC"
)->fetchAll(PDO::FETCH_ASSOC) ?: [];

$stmt_importers = $database->prepare('SELECT person_id FROM transhipment_control_importers WHERE transhipment_control_id = :id AND is_active = 1');
$stmt_importers->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_importers->execute();
$selected_importer_ids = array_map('intval', $stmt_importers->fetchAll(PDO::FETCH_COLUMN));
$selected_importer_ids = array_values(array_unique($selected_importer_ids));

$stmt_inspectors = $database->prepare('SELECT user_id FROM transhipment_control_inspectors WHERE transhipment_control_id = :id AND is_active = 1');
$stmt_inspectors->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_inspectors->execute();
$selected_inspector_ids = array_map('intval', $stmt_inspectors->fetchAll(PDO::FETCH_COLUMN));
$selected_inspector_ids = array_values(array_unique($selected_inspector_ids));

$actual_port_id = (int) ($control['port_id'] ?? 0);
$control_date = trim((string) ($control['control_date'] ?? ''));
$control_start_time = trim((string) ($control['control_start_time'] ?? ''));
$control_end_time = trim((string) ($control['control_end_time'] ?? ''));
$requested_weight_kg = $control['requested_weight_kg'] === null ? '' : (string) $control['requested_weight_kg'];
$estimated_weight_kg = $control['estimated_weight_kg'] === null ? '' : (string) $control['estimated_weight_kg'];
$actual_weight_kg = $control['actual_weight_kg'] === null ? '' : (string) $control['actual_weight_kg'];
$port_raw_text = trim((string) ($control['port_raw_text'] ?? ''));
$remark = trim((string) ($control['remark'] ?? ''));
$control_status = strtoupper((string) ($control['control_status'] ?? 'DRAFT'));
$unloading_status = strtoupper((string) ($control['unloading_status'] ?? 'PENDING'));

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('transhipment_controls', 'edit_title')); ?></h1>
        <a href="<?php echo url_for('/transhipment_controls/view.php?id=' . urlencode((string) $id)); ?>" class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?php echo h(t('common', 'back')); ?>
        </a>
    </div>

    <?php if (!empty($_SESSION['error'])) { ?>
        <div class="alert alert-danger"><?php echo h((string) $_SESSION['error']); ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'edit_title')); ?></h6>
        </div>
        <div class="card-body">
            <form method="post" action="<?php echo url_for('/transhipment_controls/update.php'); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo h((string) $id); ?>">

                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'notification')); ?></label>
                        <input type="text" class="form-control" value="<?php echo h((string) $control['notification_id']); ?>" readonly>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'vessel')); ?></label>
                        <input type="text" class="form-control" value="<?php echo h((string) ($control['vessel_name'] ?? '-')); ?>" readonly>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'registry')); ?></label>
                        <input type="text" class="form-control" value="<?php echo h((string) ($control['registry_no'] ?? '-')); ?>" readonly>
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'notification_port')); ?></label>
                        <input type="text" class="form-control" value="<?php echo h((string) ($control['notification_port_name'] ?? '-')); ?>" readonly>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'actual_port')); ?></label>
                        <select name="port_id" class="form-control">
                            <option value="">-- <?php echo h(t('transhipment_controls', 'choose_actual_port')); ?> --</option>
                            <?php foreach ($port_options as $port_option) { ?>
                                <?php
                                $port_id = (int) $port_option['id'];
                                $port_name = trim((string) ($port_option['port_name_th'] ?? ''));
                                if ($port_name === '') {
                                    $port_name = trim((string) ($port_option['port_name_en'] ?? ''));
                                }
                                ?>
                                <option value="<?php echo h((string) $port_id); ?>" <?php echo $port_id === $actual_port_id ? 'selected' : ''; ?>>
                                    <?php echo h($port_name !== '' ? $port_name : '-'); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'control_date')); ?></label>
                        <input type="date" name="control_date" class="form-control" value="<?php echo h($control_date); ?>">
                    </div>

                    <div class="col-md-2 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'start_time')); ?></label>
                        <input type="time" name="control_start_time" class="form-control" value="<?php echo h(substr($control_start_time, 0, 5)); ?>">
                    </div>

                    <div class="col-md-2 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'end_time')); ?></label>
                        <input type="time" name="control_end_time" class="form-control" value="<?php echo h(substr($control_end_time, 0, 5)); ?>">
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'requested_weight_kg')); ?></label>
                        <input type="number" step="0.01" min="0" name="requested_weight_kg" class="form-control" value="<?php echo h($requested_weight_kg); ?>">
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'estimated_weight_kg')); ?></label>
                        <input type="number" step="0.01" min="0" name="estimated_weight_kg" class="form-control" value="<?php echo h($estimated_weight_kg); ?>">
                    </div>

                    <div class="col-md-4 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'actual_weight_kg')); ?></label>
                        <input type="number" step="0.01" min="0" name="actual_weight_kg" class="form-control" value="<?php echo h($actual_weight_kg); ?>">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'control_status')); ?></label>
                        <select name="control_status" class="form-control">
                            <?php foreach (['DRAFT', 'COMPLETED', 'NOT_USED'] as $status_option) { ?>
                                <option value="<?php echo h($status_option); ?>" <?php echo $control_status === $status_option ? 'selected' : ''; ?>><?php echo h($status_option); ?></option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'unloading_status')); ?></label>
                        <select name="unloading_status" class="form-control">
                            <?php foreach (['PENDING', 'IN_PROGRESS', 'COMPLETED', 'NOT_USED'] as $status_option) { ?>
                                <option value="<?php echo h($status_option); ?>" <?php echo $unloading_status === $status_option ? 'selected' : ''; ?>><?php echo h($status_option); ?></option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'port_raw_text')); ?></label>
                        <input type="text" name="port_raw_text" class="form-control" maxlength="500" value="<?php echo h($port_raw_text); ?>">
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'importers')); ?></label>
                        <select name="importer_person_ids[]" class="form-control" multiple size="8">
                            <?php foreach ($importer_options as $importer_option) { ?>
                                <?php $importer_id = (int) $importer_option['id']; ?>
                                <option value="<?php echo h((string) $importer_id); ?>" <?php echo in_array($importer_id, $selected_importer_ids, true) ? 'selected' : ''; ?>>
                                    <?php echo h((string) ($importer_option['full_name'] ?? '-')); ?>
                                </option>
                            <?php } ?>
                        </select>
                        <small class="form-text text-muted">Unselect to set is_active = 0, select to set is_active = 1.</small>
                    </div>

                    <div class="col-md-6 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'inspectors')); ?></label>
                        <select name="inspector_user_ids[]" class="form-control" multiple size="8">
                            <?php foreach ($inspector_options as $inspector_option) { ?>
                                <?php $inspector_id = (int) $inspector_option['id']; ?>
                                <option value="<?php echo h((string) $inspector_id); ?>" <?php echo in_array($inspector_id, $selected_inspector_ids, true) ? 'selected' : ''; ?>>
                                    <?php echo h((string) ($inspector_option['full_name'] ?? '-')); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="col-md-12 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'remark')); ?></label>
                        <textarea name="remark" class="form-control" rows="4"><?php echo h($remark); ?></textarea>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save mr-1"></i>
                    <?php echo h(t('common', 'save')); ?>
                </button>
            </form>
        </div>
    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
