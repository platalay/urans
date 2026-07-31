<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$page_title = t('transhipment_controls', 'create_title');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

function tc_create_allowed_return_to(string $value): string
{
    $value = trim($value);
    if (in_array($value, ['notification_list', 'notification_view', 'transhipment_control_list'], true)) {
        return $value;
    }

    return 'transhipment_control_list';
}

function tc_create_normalize_ids($value): array
{
    if (!is_array($value)) {
        return [];
    }

    $ids = [];
    foreach ($value as $item) {
        $id = (int) $item;
        if ($id > 0) {
            $ids[] = $id;
        }
    }

    return array_values(array_unique($ids));
}

function tc_create_back_url(int $notification_id, string $return_to): string
{
    if ($return_to === 'notification_list') {
        if ($notification_id > 0) {
            return url_for('/inspector/notification/index.php?highlight=' . urlencode((string) $notification_id));
        }

        return url_for('/inspector/notification/index.php');
    }

    if ($return_to === 'notification_view' && $notification_id > 0) {
        return url_for('/inspector/notification/view.php?id=' . urlencode((string) $notification_id));
    }

    return url_for('/transhipment_controls/index.php');
}

$notification_id = (int) ($_GET['notification_id'] ?? 0);
$return_to = tc_create_allowed_return_to((string) ($_GET['return_to'] ?? ''));

if ($notification_id > 0 && !isset($_GET['return_to'])) {
    $return_to = 'notification_view';
}

$locked_notification_context = $notification_id > 0;

$notifications = [];
if (!$locked_notification_context) {
    $notifications = $database->query(
        "SELECT id, vessel_name, registry_no, notification_status FROM notifications ORDER BY id DESC LIMIT 500"
    )->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$notification = null;
$template_rows = [];
$page_errors = [];

if ($notification_id > 0) {
    $stmt_notification = $database->prepare(
        "
        SELECT
            id,
            vessel_name,
            registry_no,
            notification_date,
            notification_time,
            activity_type,
            notification_status,
            risk_status,
            remark
        FROM notifications
        WHERE id = :id
        LIMIT 1
        "
    );
    $stmt_notification->bindValue(':id', $notification_id, PDO::PARAM_INT);
    $stmt_notification->execute();
    $notification = $stmt_notification->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$notification) {
        $page_errors[] = t('transhipment_controls', 'notification_not_found');
    } else {
        $notification_status = strtoupper((string) ($notification['notification_status'] ?? 'ACTIVE'));

        if (in_array($notification_status, ['CANCELLED', 'COMPLETED'], true)) {
            $page_errors[] = t('transhipment_controls', 'notification_not_allowed_add');
        }

        $stmt_template_rows = $database->prepare(
            "
            SELECT
                np.id AS notification_port_id,
                np.notification_id,
                np.port_id AS template_port_id,
                np.port_order,
                np.arrival_date,
                np.arrival_time,
                np.unloading_date,
                np.unloading_time,
                np.remark AS notification_port_remark,
                rp.port_name_th,
                rp.port_name_en,
                ni.id AS notification_importer_id,
                ni.person_id AS importer_person_id,
                ni.importer_order,
                ni.remark AS notification_importer_remark,
                rpi.full_name AS importer_full_name
            FROM notification_port np
            LEFT JOIN ref_port rp
                ON rp.id = np.port_id
            LEFT JOIN notification_importer ni
                ON ni.id = (
                    SELECT MIN(ni2.id)
                    FROM notification_importer ni2
                    WHERE ni2.notification_id = np.notification_id
                      AND ni2.importer_order = np.port_order
                )
            LEFT JOIN ref_person rpi
                ON rpi.id = ni.person_id
            WHERE np.notification_id = :notification_id
            ORDER BY np.port_order ASC, np.id ASC
            "
        );
        $stmt_template_rows->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
        $stmt_template_rows->execute();
        $template_rows = $stmt_template_rows->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (empty($template_rows)) {
            $page_errors[] = t('transhipment_controls', 'load_notification_failed');
        }
    }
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

$preliminary_rows = [];
if ($notification_id > 0) {
    $stmt_preliminary = $database->prepare(
        "
        SELECT
            assessment_date,
            cc_weight_kg,
            estimated_weight_kg,
            excess_weight_kg,
            excess_percent
        FROM notification_preliminary_weight
        WHERE notification_id = :notification_id
        ORDER BY id DESC
        LIMIT 1
        "
    );
    $stmt_preliminary->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
    $stmt_preliminary->execute();
    $preliminary_rows = $stmt_preliminary->fetch(PDO::FETCH_ASSOC) ?: [];
}

$current_user_id = (int) $session->get_user_id();
$default_control_date = date('Y-m-d');

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('transhipment_controls', 'create_title')); ?></h1>
        <a href="<?php echo tc_create_back_url($notification_id, $return_to); ?>" class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?php echo h(t('transhipment_controls', 'back_to_list')); ?>
        </a>
    </div>

    <?php if (!empty($_SESSION['error'])) { ?>
        <div class="alert alert-danger"><?php echo h((string) $_SESSION['error']); ?></div>
        <?php unset($_SESSION['error']); ?>
    <?php } ?>

    <?php if (!empty($page_errors)) { ?>
        <div class="alert alert-danger">
            <?php foreach ($page_errors as $page_error) { ?>
                <div><?php echo h($page_error); ?></div>
            <?php } ?>
        </div>
    <?php } ?>

    <?php if (!$locked_notification_context) { ?>
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'template_notification')); ?></h6>
            </div>
            <div class="card-body">
                <form method="get" action="<?php echo url_for('/transhipment_controls/create.php'); ?>" class="row">
                    <input type="hidden" name="return_to" value="transhipment_control_list">
                    <div class="col-md-10 mb-3">
                        <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'choose_notification')); ?></label>
                        <select name="notification_id" class="form-control" required>
                            <option value="">-- <?php echo h(t('transhipment_controls', 'choose_notification')); ?> --</option>
                            <?php foreach ($notifications as $row) { ?>
                                <?php $nid = (int) $row['id']; ?>
                                <option value="<?php echo h((string) $nid); ?>" <?php echo $nid === $notification_id ? 'selected' : ''; ?>>
                                    #<?php echo h((string) $nid); ?> - <?php echo h((string) ($row['vessel_name'] ?? '-')); ?>
                                    (<?php echo h((string) ($row['registry_no'] ?? '-')); ?>)
                                    [<?php echo h((string) ($row['notification_status'] ?? '')); ?>]
                                </option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-md-2 mb-3 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary btn-block"><?php echo h(t('transhipment_controls', 'load_template')); ?></button>
                    </div>
                </form>
            </div>
        </div>
    <?php } ?>

    <?php if ($notification && empty($page_errors) && !empty($template_rows)) { ?>
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('transhipment_controls', 'template_notification')); ?></h6>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-3 mb-2"><strong><?php echo h(t('transhipment_controls', 'notification_id')); ?>:</strong> <?php echo h((string) $notification['id']); ?></div>
                    <div class="col-md-3 mb-2"><strong><?php echo h(t('transhipment_controls', 'vessel')); ?>:</strong> <?php echo h((string) ($notification['vessel_name'] ?? '-')); ?></div>
                    <div class="col-md-3 mb-2"><strong><?php echo h(t('transhipment_controls', 'registry')); ?>:</strong> <?php echo h((string) ($notification['registry_no'] ?? '-')); ?></div>
                    <div class="col-md-3 mb-2"><strong><?php echo h(t('transhipment_controls', 'status')); ?>:</strong> <?php echo h((string) ($notification['notification_status'] ?? '-')); ?></div>
                    <div class="col-md-3 mb-2"><strong><?php echo h(t('notification', 'date')); ?>:</strong> <?php echo h((string) ($notification['notification_date'] ?? '-')); ?></div>
                    <div class="col-md-3 mb-2"><strong><?php echo h(t('notification', 'time')); ?>:</strong> <?php echo h((string) ($notification['notification_time'] ?? '-')); ?></div>
                    <div class="col-md-3 mb-2"><strong><?php echo h(t('notification', 'activity')); ?>:</strong> <?php echo h((string) ($notification['activity_type'] ?? '-')); ?></div>
                    <div class="col-md-3 mb-2"><strong><?php echo h(t('notification', 'risk')); ?>:</strong> <?php echo h((string) ($notification['risk_status'] ?? '-')); ?></div>
                    <div class="col-md-12 mb-2"><strong><?php echo h(t('transhipment_controls', 'preliminary_weight_label')); ?>:</strong>
                        <?php if (empty($preliminary_rows)) { ?>
                            <?php echo h(t('transhipment_controls', 'no_preliminary_weight')); ?>
                        <?php } else { ?>
                            <?php
                            $pw_text = sprintf(
                                '%s=%s, %s=%s, %s=%s, %s=%s%%',
                                t('preliminary_weight', 'assessment_date'),
                                (string) ($preliminary_rows['assessment_date'] ?? '-'),
                                t('preliminary_weight', 'cc_weight_kg'),
                                number_format((float) ($preliminary_rows['cc_weight_kg'] ?? 0), 2),
                                t('preliminary_weight', 'estimated_weight_kg'),
                                number_format((float) ($preliminary_rows['estimated_weight_kg'] ?? 0), 2),
                                t('preliminary_weight', 'excess_percent'),
                                number_format((float) ($preliminary_rows['excess_percent'] ?? 0), 2)
                            );
                            echo h($pw_text);
                            ?>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>

        <form method="post" action="<?php echo url_for('/transhipment_controls/store.php'); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="notification_id" value="<?php echo h((string) $notification_id); ?>">
            <input type="hidden" name="return_to" value="<?php echo h($return_to); ?>">

            <?php foreach ($template_rows as $index => $row) { ?>
                <?php
                $port_name = trim((string) ($row['port_name_th'] ?? ''));
                if ($port_name === '') {
                    $port_name = trim((string) ($row['port_name_en'] ?? ''));
                }

                $matched_importer_name = trim((string) ($row['importer_full_name'] ?? ''));
                $matched_importer_person_id = (int) ($row['importer_person_id'] ?? 0);
                $matched_importer_id = (int) ($row['notification_importer_id'] ?? 0);
                ?>

                <div class="card shadow mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center">
                        <h6 class="m-0 font-weight-bold text-primary">
                            <?php echo h(t('transhipment_controls', 'control_row_title')); ?> #<?php echo h((string) ($row['port_order'] ?? ($index + 1))); ?>
                        </h6>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="rows[<?php echo $index; ?>][use_row]" value="1" checked>
                            <label class="form-check-label"><?php echo h(t('transhipment_controls', 'create_row_enabled')); ?></label>
                        </div>
                    </div>
                    <div class="card-body">
                        <input type="hidden" name="rows[<?php echo $index; ?>][notification_port_id]" value="<?php echo h((string) ($row['notification_port_id'] ?? 0)); ?>">
                        <input type="hidden" name="rows[<?php echo $index; ?>][notification_importer_id]" value="<?php echo h((string) $matched_importer_id); ?>">

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'notification_port')); ?></label>
                                <input type="text" class="form-control" value="<?php echo h($port_name !== '' ? $port_name : '-'); ?>" readonly>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'arrival_date')); ?></label>
                                <input type="text" class="form-control" value="<?php echo h((string) ($row['arrival_date'] ?? '-')); ?>" readonly>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'arrival_time')); ?></label>
                                <input type="text" class="form-control" value="<?php echo h((string) ($row['arrival_time'] ?? '-')); ?>" readonly>
                            </div>

                            <div class="col-md-12 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'matched_importer')); ?></label>
                                <div>
                                    <?php if ($matched_importer_person_id > 0 && $matched_importer_name !== '') { ?>
                                        <span class="badge badge-info"><?php echo h($matched_importer_name); ?></span>
                                    <?php } else { ?>
                                        <span class="text-muted"><?php echo h(t('transhipment_controls', 'no_importer_for_order')); ?></span>
                                    <?php } ?>
                                </div>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'actual_port')); ?></label>
                                <select name="rows[<?php echo $index; ?>][port_id]" class="form-control">
                                    <option value="">-- <?php echo h(t('transhipment_controls', 'choose_actual_port')); ?> --</option>
                                    <?php foreach ($port_options as $port_option) { ?>
                                        <?php
                                        $port_id = (int) $port_option['id'];
                                        $port_option_name = trim((string) ($port_option['port_name_th'] ?? ''));
                                        if ($port_option_name === '') {
                                            $port_option_name = trim((string) ($port_option['port_name_en'] ?? ''));
                                        }
                                        $selected_default = $port_id === (int) ($row['template_port_id'] ?? 0);
                                        ?>
                                        <option value="<?php echo h((string) $port_id); ?>" <?php echo $selected_default ? 'selected' : ''; ?>>
                                            <?php echo h($port_option_name !== '' ? $port_option_name : '-'); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'control_date')); ?></label>
                                <input type="date" name="rows[<?php echo $index; ?>][control_date]" class="form-control" value="<?php echo h($default_control_date); ?>">
                            </div>

                            <div class="col-md-2 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'start_time')); ?></label>
                                <input type="time" name="rows[<?php echo $index; ?>][control_start_time]" class="form-control" value="">
                            </div>

                            <div class="col-md-2 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'end_time')); ?></label>
                                <input type="time" name="rows[<?php echo $index; ?>][control_end_time]" class="form-control" value="">
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'requested_weight_kg')); ?></label>
                                <input type="number" step="0.01" min="0" name="rows[<?php echo $index; ?>][requested_weight_kg]" class="form-control" value="">
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'estimated_weight_kg')); ?></label>
                                <input type="number" step="0.01" min="0" name="rows[<?php echo $index; ?>][estimated_weight_kg]" class="form-control" value="">
                            </div>

                            <div class="col-md-4 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'actual_weight_kg')); ?></label>
                                <input type="number" step="0.01" min="0" name="rows[<?php echo $index; ?>][actual_weight_kg]" class="form-control" value="">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'control_status')); ?></label>
                                <select name="rows[<?php echo $index; ?>][control_status]" class="form-control">
                                    <option value="DRAFT">DRAFT</option>
                                    <option value="COMPLETED">COMPLETED</option>
                                    <option value="NOT_USED">NOT_USED</option>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'unloading_status')); ?></label>
                                <select name="rows[<?php echo $index; ?>][unloading_status]" class="form-control">
                                    <option value="PENDING">PENDING</option>
                                    <option value="IN_PROGRESS">IN_PROGRESS</option>
                                    <option value="COMPLETED">COMPLETED</option>
                                    <option value="NOT_USED">NOT_USED</option>
                                </select>
                            </div>

                            <div class="col-md-12 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'importers')); ?></label>
                                <select name="rows[<?php echo $index; ?>][importer_person_ids][]" class="form-control" multiple size="5">
                                    <?php foreach ($importer_options as $importer_option) { ?>
                                        <?php $importer_id = (int) $importer_option['id']; ?>
                                        <option value="<?php echo h((string) $importer_id); ?>" <?php echo $importer_id === $matched_importer_person_id ? 'selected' : ''; ?>>
                                            <?php echo h((string) ($importer_option['full_name'] ?? '-')); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>

                            <div class="col-md-12 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'inspectors')); ?></label>
                                <select name="rows[<?php echo $index; ?>][inspector_user_ids][]" class="form-control" multiple size="5">
                                    <?php foreach ($inspector_options as $inspector_option) { ?>
                                        <?php $inspector_id = (int) $inspector_option['id']; ?>
                                        <option value="<?php echo h((string) $inspector_id); ?>" <?php echo $inspector_id === $current_user_id ? 'selected' : ''; ?>>
                                            <?php echo h((string) ($inspector_option['full_name'] ?? '-')); ?>
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>

                            <div class="col-md-12 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'port_raw_text')); ?></label>
                                <input type="text" name="rows[<?php echo $index; ?>][port_raw_text]" class="form-control" maxlength="500" value="">
                            </div>

                            <div class="col-md-12 mb-3">
                                <label class="font-weight-bold"><?php echo h(t('transhipment_controls', 'remark')); ?></label>
                                <textarea name="rows[<?php echo $index; ?>][remark]" class="form-control" rows="3"></textarea>
                            </div>
                        </div>
                    </div>
                </div>
            <?php } ?>

            <button type="submit" class="btn btn-primary mb-4">
                <i class="fas fa-save mr-1"></i>
                <?php echo h(t('common', 'save')); ?>
            </button>

            <a href="<?php echo tc_create_back_url($notification_id, $return_to); ?>" class="btn btn-secondary mb-4 ml-2">
                <i class="fas fa-times mr-1"></i>
                <?php echo h(t('common', 'cancel')); ?>
            </a>
        </form>
    <?php } ?>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>
