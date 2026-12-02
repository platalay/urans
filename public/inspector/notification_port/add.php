<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector','superuser','admin']);
require_operational_records_write_access();
$extra_js = [
    url_for('/assets/js/notification-form-validation.js')
];
$page_title = t('notification_port', 'add_title');
$show_top_search = false;
$show_notifications = true;

$database = Database::connect();

function notification_port_normalize_text($value): string
{
    global $errors;
    return NotificationFormValidation::text($value, $errors, 'notification_port');
}

function notification_port_has_sequence_gap(array $flags): bool
{
    $seen_filled = false;
    $seen_empty_after_fill = false;

    foreach ($flags as $flag) {
        if ($flag) {
            if ($seen_empty_after_fill) {
                return true;
            }

            $seen_filled = true;
            continue;
        }

        if ($seen_filled) {
            $seen_empty_after_fill = true;
        }
    }

    return false;
}

try {
    $errors = [];

    $notification_id_from_get = $_GET['notification_id'] ?? '';
    $notification_id_from_post = $_POST['notification_id'] ?? '';

    if ($notification_id_from_get !== '' && $notification_id_from_post !== '' && (int) $notification_id_from_get !== (int) $notification_id_from_post) {
        $_SESSION['message'] = t('notification_port', 'notification_id_mismatch');
        redirect_to(url_for('/inspector/notification/index.php'));
    }

    $notification_id = $notification_id_from_get !== '' ? $notification_id_from_get : $notification_id_from_post;

    if ($notification_id === '') {
        $_SESSION['message'] = t('notification_port', 'notification_id_missing');
        redirect_to(url_for('/inspector/notification/index.php'));
    }

    $notification_id = (int) $notification_id;

    if ($notification_id <= 0) {
        $_SESSION['message'] = t('notification_port', 'notification_id_missing');
        redirect_to(url_for('/inspector/notification/index.php'));
    }

    /* =========================
       Load Notification
    ========================= */
    $sql_notification = "
        SELECT
            id,
            vessel_name,
            registry_no,
            notification_status
        FROM notifications
        WHERE id = :id
        LIMIT 1
    ";

    $stmt = $database->prepare($sql_notification);
    $stmt->bindValue(':id', $notification_id, PDO::PARAM_INT);
    $stmt->execute();
    $notification = $stmt->fetch();

    if (!$notification) {
        $_SESSION['message'] = t('notification_port', 'notification_not_found');
        redirect_to(url_for('/inspector/notification/index.php'));
    }

    $notification_status = strtoupper((string) ($notification['notification_status'] ?? 'ACTIVE'));
    $is_notification_completed = ($notification_status === 'COMPLETED');
    $is_notification_cancelled = ($notification_status === 'CANCELLED');
    $is_notification_locked = $is_notification_completed || $is_notification_cancelled;

    /* =========================
       Load Existing Ports
    ========================= */
    $sql_existing_ports = "
        SELECT
            np.id,
            np.port_order,
            np.arrival_date,
            np.arrival_time,
            np.unloading_date,
            np.unloading_time,
            np.remark,

            rp.port_name_th,
            rp.port_name_en,
            rp.license_no AS port_license_no,
            rp.province

        FROM notification_port np

        LEFT JOIN ref_port rp
            ON rp.id = np.port_id

        WHERE np.notification_id = :notification_id

        ORDER BY np.port_order ASC, np.id ASC
    ";

    $stmt = $database->prepare($sql_existing_ports);
    $stmt->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
    $stmt->execute();
    $existing_ports = $stmt->fetchAll();

    /* =========================
       Load Existing Importers
    ========================= */
    $sql_existing_importers = "
        SELECT
            ni.id,
            ni.importer_order,
            ni.remark,
            rp.full_name
        FROM notification_importer ni
        LEFT JOIN ref_person rp
            ON rp.id = ni.person_id
        WHERE ni.notification_id = :notification_id
        ORDER BY ni.importer_order ASC, ni.id ASC
    ";

    $stmt = $database->prepare($sql_existing_importers);
    $stmt->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
    $stmt->execute();
    $existing_importers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* =========================
       Load Ref Ports
    ========================= */
    $sql_ports = "
        SELECT
            id,
            port_name_th,
            port_name_en,
            license_no,
            province
        FROM ref_port
        ORDER BY province ASC, port_name_th ASC
    ";

    $stmt = $database->prepare($sql_ports);
    $stmt->execute();
    $ref_ports = $stmt->fetchAll();

    /* =========================
       Load Ref Importers (OPERATOR)
    ========================= */
    $sql_importers = "
        SELECT
            id,
            full_name
        FROM ref_person
        WHERE person_type = 'OPERATOR'
          AND is_active = 1
        ORDER BY full_name ASC
    ";

    $stmt = $database->prepare($sql_importers);
    $stmt->execute();
    $ref_importers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $importer_name_map = [];
    $importer_id_map = [];

    foreach ($ref_importers as $importer_row) {
        $importer_id = (int) ($importer_row['id'] ?? 0);
        $importer_name = notification_port_normalize_text($importer_row['full_name'] ?? '');

        if ($importer_id <= 0 || $importer_name === '') {
            continue;
        }

        $importer_id_map[$importer_id] = $importer_name;

        $name_key = mb_strtolower($importer_name, 'UTF-8');
        if (!isset($importer_name_map[$name_key])) {
            $importer_name_map[$name_key] = [];
        }
        $importer_name_map[$name_key][] = $importer_id;
    }

    $submitted_ports = [];
    $submitted_importers = [];

    for ($i = 0; $i < 5; $i++) {
        $submitted_ports[$i] = [
            'port_id' => '',
            'arrival_date' => '',
            'arrival_time' => '',
            'unloading_date' => '',
            'unloading_time' => '',
            'remark' => '',
        ];

        $submitted_importers[$i] = [
            'person_id' => '',
            'full_name' => '',
            'remark' => '',
        ];
    }

    $lock_message_key = '';
    if ($is_notification_completed) {
        $lock_message_key = 'completed_view_only';
    } elseif ($is_notification_cancelled) {
        $lock_message_key = 'cancelled_view_only';
    }

    /* =========================
       Insert (Port + Importer)
    ========================= */
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $input_ports = $_POST['ports'] ?? [];
        $input_importers = $_POST['importers'] ?? [];
        foreach ([$input_ports, $input_importers] as $rows) {
            if (!is_array($rows)) {
                $errors[] = t('notification_port', 'invalid_input');
                continue;
            }
            foreach ($rows as $index => $row) {
                if (!is_int($index) || $index < 0 || $index >= 5 || !is_array($row)) {
                    $errors[] = t('notification_port', 'invalid_input');
                }
            }
        }

        for ($i = 0; $i < 5; $i++) {
            $port_row = is_array($input_ports) && isset($input_ports[$i]) && is_array($input_ports[$i])
                ? $input_ports[$i]
                : [];

            $submitted_ports[$i] = [
                'port_id' => notification_port_normalize_text($port_row['port_id'] ?? ''),
                'arrival_date' => notification_port_normalize_text($port_row['arrival_date'] ?? ''),
                'arrival_time' => notification_port_normalize_text($port_row['arrival_time'] ?? ''),
                'unloading_date' => notification_port_normalize_text($port_row['unloading_date'] ?? ''),
                'unloading_time' => notification_port_normalize_text($port_row['unloading_time'] ?? ''),
                'remark' => notification_port_normalize_text($port_row['remark'] ?? ''),
            ];

            $importer_row = is_array($input_importers) && isset($input_importers[$i]) && is_array($input_importers[$i])
                ? $input_importers[$i]
                : [];

            $submitted_importers[$i] = [
                'person_id' => notification_port_normalize_text($importer_row['person_id'] ?? ''),
                'full_name' => notification_port_normalize_text($importer_row['full_name'] ?? ''),
                'remark' => notification_port_normalize_text($importer_row['remark'] ?? ''),
            ];
        }

        if ($is_notification_locked) {
            $errors[] = $is_notification_completed
                ? t('notification_port', 'cannot_modify_completed_notification')
                : t('notification_port', 'cannot_modify_cancelled_notification');
        }

        if (!csrf_verify()) {
            $errors[] = t('notification_port', 'invalid_csrf');
        }

        // Re-check current status for direct POST/late status changes.
        $sql_status_guard = "
            SELECT notification_status
            FROM notifications
            WHERE id = :id
            LIMIT 1
        ";
        $stmt_guard = $database->prepare($sql_status_guard);
        $stmt_guard->bindValue(':id', $notification_id, PDO::PARAM_INT);
        $stmt_guard->execute();
        $live_status = strtoupper((string) ($stmt_guard->fetchColumn() ?? 'ACTIVE'));

        if ($live_status === 'COMPLETED') {
            $errors[] = t('notification_port', 'cannot_modify_completed_notification');
        }

        if ($live_status === 'CANCELLED') {
            $errors[] = t('notification_port', 'cannot_modify_cancelled_notification');
        }

        $port_rows_to_insert = [];
        $port_sequence_flags = [];
        $port_seen_ids = [];

        for ($i = 0; $i < 5; $i++) {
            $row_no = $i + 1;
            $row = $submitted_ports[$i];

            $has_any = $row['port_id'] !== ''
                || $row['arrival_date'] !== ''
                || $row['arrival_time'] !== ''
                || $row['unloading_date'] !== ''
                || $row['unloading_time'] !== ''
                || $row['remark'] !== '';

            $port_sequence_flags[] = $has_any;

            if (!$has_any) {
                continue;
            }

            $port_id = $row['port_id'];
            if (!NotificationFormValidation::positiveInteger($port_id)) {
                $errors[] = sprintf(t('notification_port', 'port_row_requires_port'), $row_no);
                continue;
            }

            $port_id_int = (int) $port_id;
            if (isset($port_seen_ids[$port_id_int])) {
                $errors[] = t('notification_port', 'duplicate_port_in_submission');
            }
            $port_seen_ids[$port_id_int] = true;

            $arrival_date = $row['arrival_date'];
            $arrival_time = $row['arrival_time'];
            $unloading_date = $row['unloading_date'];
            $unloading_time = $row['unloading_time'];

            $errors = array_merge($errors, NotificationFormValidation::portErrors($row, $row_no));

            $port_rows_to_insert[] = [
                'port_id' => $port_id_int,
                'arrival_date' => $arrival_date !== '' ? $arrival_date : null,
                'arrival_time' => $arrival_time !== '' ? $arrival_time : null,
                'unloading_date' => $unloading_date !== '' ? $unloading_date : null,
                'unloading_time' => $unloading_time !== '' ? $unloading_time : null,
                'remark' => $row['remark'] !== '' ? $row['remark'] : null,
            ];
        }

        if (notification_port_has_sequence_gap($port_sequence_flags)) {
            $errors[] = t('notification_port', 'port_sequence_cannot_skip');
        }

        if (count($port_rows_to_insert) === 0) {
            $errors[] = t('notification_port', 'at_least_one_port_required');
        }

        if (!empty($port_rows_to_insert)) {
            $port_ids = array_values(array_unique(array_map(static function ($row) {
                return (int) $row['port_id'];
            }, $port_rows_to_insert)));

            if (!empty($port_ids)) {
                $placeholders = implode(',', array_fill(0, count($port_ids), '?'));

                $stmt_port_exists = $database->prepare("SELECT id FROM ref_port WHERE id IN ($placeholders)");
                $stmt_port_exists->execute($port_ids);
                $existing_port_ids = array_map('intval', $stmt_port_exists->fetchAll(PDO::FETCH_COLUMN));

                if (count($existing_port_ids) !== count($port_ids)) {
                    $errors[] = t('notification_port', 'invalid_port_selection');
                }

                $params = array_merge([$notification_id], $port_ids);
                $stmt_port_duplicate_existing = $database->prepare(
                    "SELECT port_id FROM notification_port WHERE notification_id = ? AND port_id IN ($placeholders) LIMIT 1"
                );
                $stmt_port_duplicate_existing->execute($params);

                if ($stmt_port_duplicate_existing->fetchColumn()) {
                    $errors[] = t('notification_port', 'duplicate_port_existing');
                }
            }
        }

        $stmt_existing_port_count = $database->prepare(
            "SELECT COUNT(*) FROM notification_port WHERE notification_id = :notification_id"
        );
        $stmt_existing_port_count->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
        $stmt_existing_port_count->execute();
        $existing_port_count = (int) $stmt_existing_port_count->fetchColumn();

        if (($existing_port_count + count($port_rows_to_insert)) > 5) {
            $errors[] = t('notification_port', 'max_ports_exceeded');
        }

        $importer_rows_to_insert = [];
        $importer_sequence_flags = [];
        $importer_seen_ids = [];

        for ($i = 0; $i < 5; $i++) {
            $row_no = $i + 1;
            $row = $submitted_importers[$i];

            $has_any = $row['person_id'] !== '' || $row['full_name'] !== '' || $row['remark'] !== '';
            $importer_sequence_flags[] = $has_any;

            if (!$has_any) {
                continue;
            }

            $resolved_person_id = null;
            $person_id_raw = $row['person_id'];
            $full_name_raw = $row['full_name'];
            if (strlen($row['remark']) > NotificationFormValidation::MAX_TEXT_BYTES) {
                $errors[] = sprintf(t('notification_port', 'remark_too_long'), $row_no);
            }
            if (mb_strlen($full_name_raw, 'UTF-8') > 255) {
                $errors[] = sprintf(t('notification_port', 'importer_name_too_long'), $row_no);
            }

            if ($person_id_raw !== '') {
                if (!NotificationFormValidation::positiveInteger($person_id_raw)) {
                    $errors[] = sprintf(t('notification_port', 'importer_invalid_person_id'), $row_no);
                    continue;
                }

                $resolved_person_id = (int) $person_id_raw;
            } elseif ($full_name_raw !== '') {
                $name_key = mb_strtolower(notification_port_normalize_text($full_name_raw), 'UTF-8');
                $matched_ids = $importer_name_map[$name_key] ?? [];

                if (count($matched_ids) !== 1) {
                    $errors[] = sprintf(t('notification_port', 'importer_not_found'), $row_no);
                    continue;
                }

                $resolved_person_id = (int) $matched_ids[0];
                $submitted_importers[$i]['person_id'] = (string) $resolved_person_id;
            } else {
                $errors[] = sprintf(t('notification_port', 'importer_row_requires_person'), $row_no);
                continue;
            }

            if (isset($importer_seen_ids[$resolved_person_id])) {
                $errors[] = t('notification_port', 'duplicate_importer_in_submission');
            }
            $importer_seen_ids[$resolved_person_id] = true;

            if ($full_name_raw !== '' && isset($importer_id_map[$resolved_person_id])) {
                if (mb_strtolower(notification_port_normalize_text($full_name_raw), 'UTF-8') !== mb_strtolower($importer_id_map[$resolved_person_id], 'UTF-8')) {
                    $errors[] = sprintf(t('notification_port', 'importer_name_mismatch'), $row_no);
                }
            }

            $importer_rows_to_insert[] = [
                'person_id' => $resolved_person_id,
                'remark' => $row['remark'] !== '' ? $row['remark'] : null,
            ];
        }

        if (notification_port_has_sequence_gap($importer_sequence_flags)) {
            $errors[] = t('notification_port', 'importer_sequence_cannot_skip');
        }

        if (!empty($importer_rows_to_insert)) {
            $importer_ids = array_values(array_unique(array_map(static function ($row) {
                return (int) $row['person_id'];
            }, $importer_rows_to_insert)));

            if (!empty($importer_ids)) {
                $placeholders = implode(',', array_fill(0, count($importer_ids), '?'));

                $stmt_importer_exists = $database->prepare(
                    "SELECT id FROM ref_person WHERE person_type = 'OPERATOR' AND is_active = 1 AND id IN ($placeholders)"
                );
                $stmt_importer_exists->execute($importer_ids);
                $existing_importer_ids = array_map('intval', $stmt_importer_exists->fetchAll(PDO::FETCH_COLUMN));

                if (count($existing_importer_ids) !== count($importer_ids)) {
                    $errors[] = t('notification_port', 'importer_not_found_general');
                }

                $params = array_merge([$notification_id], $importer_ids);
                $stmt_importer_duplicate_existing = $database->prepare(
                    "SELECT person_id FROM notification_importer WHERE notification_id = ? AND person_id IN ($placeholders) LIMIT 1"
                );
                $stmt_importer_duplicate_existing->execute($params);

                if ($stmt_importer_duplicate_existing->fetchColumn()) {
                    $errors[] = t('notification_port', 'duplicate_importer_existing');
                }
            }
        }

        $stmt_existing_importer_count = $database->prepare(
            "SELECT COUNT(*) FROM notification_importer WHERE notification_id = :notification_id"
        );
        $stmt_existing_importer_count->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
        $stmt_existing_importer_count->execute();
        $existing_importer_count = (int) $stmt_existing_importer_count->fetchColumn();

        if (($existing_importer_count + count($importer_rows_to_insert)) > 5) {
            $errors[] = t('notification_port', 'max_importers_exceeded');
        }

        if (empty($errors)) {
            try {
                $database->beginTransaction();

                $stmt_status_recheck = $database->prepare(
                    "SELECT notification_status FROM notifications WHERE id = :id LIMIT 1"
                );
                $stmt_status_recheck->bindValue(':id', $notification_id, PDO::PARAM_INT);
                $stmt_status_recheck->execute();
                $latest_status = strtoupper((string) ($stmt_status_recheck->fetchColumn() ?? 'ACTIVE'));

                if ($latest_status === 'COMPLETED') {
                    throw new RuntimeException(t('notification_port', 'cannot_modify_completed_notification'));
                }

                if ($latest_status === 'CANCELLED') {
                    throw new RuntimeException(t('notification_port', 'cannot_modify_cancelled_notification'));
                }

                $stmt_max_port_order = $database->prepare(
                    "SELECT COALESCE(MAX(port_order), 0) FROM notification_port WHERE notification_id = :notification_id"
                );
                $stmt_max_port_order->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
                $stmt_max_port_order->execute();
                $next_port_order_base = (int) $stmt_max_port_order->fetchColumn();
                if ($next_port_order_base > NotificationFormValidation::MAX_PORT_ORDER - count($port_rows_to_insert)) {
                    throw new RuntimeException('Port order exceeds INT range.');
                }

                $sql_insert_port = "
                    INSERT INTO notification_port (
                        notification_id,
                        port_id,
                        port_order,
                        arrival_date,
                        arrival_time,
                        unloading_date,
                        unloading_time,
                        remark,
                        created_at,
                        updated_at
                    ) VALUES (
                        :notification_id,
                        :port_id,
                        :port_order,
                        :arrival_date,
                        :arrival_time,
                        :unloading_date,
                        :unloading_time,
                        :remark,
                        NOW(),
                        NOW()
                    )
                ";

                $stmt_insert_port = $database->prepare($sql_insert_port);

                foreach ($port_rows_to_insert as $idx => $port_row) {
                    $stmt_insert_port->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
                    $stmt_insert_port->bindValue(':port_id', $port_row['port_id'], PDO::PARAM_INT);
                    $stmt_insert_port->bindValue(':port_order', $next_port_order_base + $idx + 1, PDO::PARAM_INT);
                    $stmt_insert_port->bindValue(':arrival_date', $port_row['arrival_date']);
                    $stmt_insert_port->bindValue(':arrival_time', $port_row['arrival_time']);
                    $stmt_insert_port->bindValue(':unloading_date', $port_row['unloading_date']);
                    $stmt_insert_port->bindValue(':unloading_time', $port_row['unloading_time']);
                    $stmt_insert_port->bindValue(':remark', $port_row['remark']);
                    $stmt_insert_port->execute();
                }

                $stmt_max_importer_order = $database->prepare(
                    "SELECT COALESCE(MAX(importer_order), 0) FROM notification_importer WHERE notification_id = :notification_id"
                );
                $stmt_max_importer_order->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
                $stmt_max_importer_order->execute();
                $next_importer_order_base = (int) $stmt_max_importer_order->fetchColumn();
                if ($next_importer_order_base > NotificationFormValidation::MAX_PORT_ORDER - count($importer_rows_to_insert)) {
                    throw new RuntimeException('Importer order exceeds INT range.');
                }

                $sql_insert_importer = "
                    INSERT INTO notification_importer (
                        notification_id,
                        person_id,
                        importer_order,
                        remark,
                        created_at,
                        updated_at
                    ) VALUES (
                        :notification_id,
                        :person_id,
                        :importer_order,
                        :remark,
                        NOW(),
                        NOW()
                    )
                ";

                $stmt_insert_importer = $database->prepare($sql_insert_importer);

                foreach ($importer_rows_to_insert as $idx => $importer_row) {
                    $stmt_insert_importer->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
                    $stmt_insert_importer->bindValue(':person_id', $importer_row['person_id'], PDO::PARAM_INT);
                    $stmt_insert_importer->bindValue(':importer_order', $next_importer_order_base + $idx + 1, PDO::PARAM_INT);
                    $stmt_insert_importer->bindValue(':remark', $importer_row['remark']);
                    $stmt_insert_importer->execute();
                }

                $notification_label = (string) $notification_id;
                if (!empty($notification['vessel_name'])) {
                    $notification_label = (string) $notification['vessel_name'];
                } elseif (!empty($notification['registry_no'])) {
                    $notification_label = (string) $notification['registry_no'];
                }

                if (!Audit::log(
                    'NOTIFICATION_PORT_CREATE',
                    'notification_port',
                    $notification_id,
                    'Notification port/importer added'
                )) {
                    throw new RuntimeException('Notification port audit failed.');
                }

                NotificationService::dispatch('NOTIFICATION_UPDATE', [
                    'actor_id' => $session->get_user_id(),
                    'message'  => sprintf(
                        t('notification', 'notification_updated_message'),
                        $notification_label
                    )
                ]);
                $database->commit();

                $_SESSION['message'] = t('notification_port', 'save_success_multi');
                redirect_to(url_for('/inspector/notification_port/add.php?notification_id=' . urlencode((string) $notification_id)));
            } catch (Throwable $exception) {
                NotificationFormValidation::logFailure($database, $exception, 'notification_port_add');

                if (empty($errors)) {
                    $errors[] = t('notification_port', 'save_failed');
                }
            }
        }
    }
} catch (PDOException $exception) {
    NotificationFormValidation::abortDatabaseRequest($exception, 'notification_port');
}

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<style>
    .notification-port-collapsible-header {
        cursor: pointer;
        user-select: none;
    }

    .notification-port-collapsible-header .section-toggle-icon {
        font-size: 1rem;
        color: #4e73df;
    }

    .notification-port-collapsible-body.is-collapsed {
        display: none;
    }

    .notification-port-item-header {
        cursor: pointer;
        user-select: none;
    }

    .notification-port-item-body.is-collapsed {
        display: none;
    }
</style>

<div class="container-fluid">

    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800"><?php echo h(t('notification_port', 'page_title')); ?></h1>

        <a href="<?php echo url_for('/inspector/notification/index.php'); ?>"
           class="btn btn-secondary btn-sm shadow-sm">
            <i class="fas fa-arrow-left fa-sm text-white-50"></i>
            <?php echo h(t('notification_port', 'back_to_notification')); ?>
        </a>
    </div>

    <?php if (!empty($_SESSION['message'])) { ?>
        <div class="alert alert-success">
            <?php
                echo h($_SESSION['message']);
                unset($_SESSION['message']);
            ?>
        </div>
    <?php } ?>

    <?php if (!empty($errors)) { ?>
        <div class="alert alert-danger">
            <strong><?php echo h(t('notification', 'warning_title')); ?></strong>
            <ul class="mb-0">
                <?php foreach ($errors as $error) { ?>
                    <li><?php echo h($error); ?></li>
                <?php } ?>
            </ul>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'notification_information')); ?>
            </h6>
        </div>

        <div class="card-body">
            <div class="row">

                <div class="col-md-4">
                    <strong><?php echo h(t('notification_port', 'notification_id')); ?>:</strong><br>
                    <?php echo h($notification['id']); ?>
                </div>

                <div class="col-md-4">
                    <strong><?php echo h(t('notification_port', 'vessel_name')); ?>:</strong><br>
                    <?php echo h($notification['vessel_name']); ?>
                </div>

                <div class="col-md-4">
                    <strong>เลขทะเบียนเรือ:</strong><br>
                    <?php echo h($notification['registry_no']); ?>
                </div>

            </div>
        </div>
    </div>

    <div class="card shadow mb-4">

        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'list_title')); ?>
            </h6>

            <a href="<?php echo url_for('/inspector/notification/risk_result.php?id=' . urlencode($notification_id)); ?>"
               class="btn btn-info btn-sm">
                <?php echo h(t('notification_port', 'risk_result')); ?>
            </a>
        </div>

        <div class="card-body">

            <h6 class="font-weight-bold text-secondary mb-3"><?php echo h(t('notification_port', 'existing_ports_title')); ?></h6>

            <?php if (empty($existing_ports)) { ?>

                <div class="alert alert-warning mb-0">
                    <?php echo h(t('notification_port', 'empty_existing_ports')); ?>
                </div>

            <?php } else { ?>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th><?php echo h(t('notification_port', 'order')); ?></th>
                                <th><?php echo h(t('notification_port', 'port')); ?></th>
                                <th><?php echo h(t('notification_port', 'province')); ?></th>
                                <th><?php echo h(t('notification_port', 'arrival_date')); ?></th>
                                <th><?php echo h(t('notification_port', 'arrival_time')); ?></th>
                                <th><?php echo h(t('notification_port', 'unloading_date')); ?></th>
                                <th><?php echo h(t('notification_port', 'unloading_time')); ?></th>
                                <th><?php echo h(t('notification_port', 'remark')); ?></th>
                                <th style="width:130px;"><?php echo h(t('common', 'actions')); ?></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($existing_ports as $row) { ?>
                                <tr>
                                    <td><?php echo h($row['port_order']); ?></td>

                                    <td>
                                        <?php echo h($row['port_name_th']); ?>

                                        <?php if (!empty($row['port_name_en'])) { ?>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo h($row['port_name_en']); ?>
                                            </small>
                                        <?php } ?>

                                        <?php if (!empty($row['port_license_no'])) { ?>
                                            <br>
                                            <small class="text-muted">
                                                <?php echo h($row['port_license_no']); ?>
                                            </small>
                                        <?php } ?>
                                    </td>

                                    <td><?php echo h($row['province']); ?></td>
                                    <td><?php echo h($row['arrival_date']); ?></td>
                                    <td><?php echo h($row['arrival_time']); ?></td>
                                    <td><?php echo h($row['unloading_date']); ?></td>
                                    <td><?php echo h($row['unloading_time']); ?></td>
                                    <td><?php echo h($row['remark']); ?></td>

                                    <td class="text-nowrap">

                                        <div class="d-flex flex-wrap align-items-center">

                                            <?php if ($is_notification_locked) { ?>
                                                <span class="text-muted small"><?php echo h(t('common', 'view')); ?></span>
                                            <?php } else { ?>
                                                <a href="<?php echo url_for('/inspector/notification_port/edit.php?id=' . urlencode($row['id'])); ?>"
                                                class="text-warning me-2"
                                                style="cursor:pointer;"
                                                title="<?php echo h(t('common', 'edit')); ?>">
                                                    <i class="fas fa-edit fa-fw"></i>
                                                </a>

                                                <form method="post" action="<?php echo url_for('/inspector/notification_port/delete.php'); ?>" class="d-inline delete-port-form">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="id" value="<?php echo h($row['id']); ?>">
                                                    <input type="hidden" name="notification_id" value="<?php echo h($notification_id); ?>">
                                                    <a href="#"
                                                       class="delete-link text-danger"
                                                       style="cursor:pointer;"
                                                       title="<?php echo h(t('common', 'delete')); ?>">
                                                        <i class="fas fa-trash-alt fa-fw"></i>
                                                    </a>
                                                </form>
                                            <?php } ?>

                                        </div>

                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>

            <?php } ?>

            <hr class="my-4">

            <h6 class="font-weight-bold text-secondary mb-3"><?php echo h(t('notification_port', 'existing_importers_title')); ?></h6>

            <?php if (empty($existing_importers)) { ?>

                <div class="alert alert-warning mb-0">
                    <?php echo h(t('notification_port', 'empty_existing_importers')); ?>
                </div>

            <?php } else { ?>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover" width="100%" cellspacing="0">
                        <thead>
                            <tr>
                                <th><?php echo h(t('notification_port', 'order')); ?></th>
                                <th><?php echo h(t('notification_port', 'importer')); ?></th>
                                <th><?php echo h(t('notification_port', 'remark')); ?></th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php foreach ($existing_importers as $row) { ?>
                                <tr>
                                    <td><?php echo h($row['importer_order']); ?></td>
                                    <td><?php echo h($row['full_name'] ?? '-'); ?></td>
                                    <td><?php echo h($row['remark']); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>

            <?php } ?>

        </div>
    </div>

    <div class="card shadow mb-4">

        <?php if ($is_notification_locked) { ?>
            <div class="card-body">
                <div class="alert alert-info mb-0">
                    <?php echo h(t('notification_port', $lock_message_key)); ?>
                </div>
            </div>
        <?php } else { ?>

        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">
                <?php echo h(t('notification_port', 'add_form_title')); ?>
            </h6>
        </div>

        <div class="card-body">

            <form action="<?php echo url_for('/inspector/notification_port/add.php?notification_id=' . urlencode($notification_id)); ?>"
                  method="post">

                <?php echo csrf_field(); ?>

                <input type="hidden"
                       name="notification_id"
                       value="<?php echo h($notification_id); ?>">

                <datalist id="importer_name_list">
                    <?php foreach ($ref_importers as $importer_option) { ?>
                        <option value="<?php echo h($importer_option['full_name']); ?>"></option>
                    <?php } ?>
                </datalist>

                <div class="row">

                    <div class="col-lg-6 col-md-12 mb-4">
                        <div class="card border-left-primary h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3 notification-port-collapsible-header"
                                     data-target="landing-ports-body"
                                     role="button"
                                     tabindex="0"
                                     aria-expanded="true">
                                    <h6 class="font-weight-bold text-primary mb-0"><?php echo h(t('notification_port', 'ports_title')); ?></h6>
                                    <i class="fas fa-caret-down section-toggle-icon" id="landing-ports-toggle-icon"></i>
                                </div>

                                <div id="landing-ports-body" class="notification-port-collapsible-body">
                                <?php for ($i = 0; $i < 5; $i++) { ?>
                                    <div class="border rounded p-3 mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-3 notification-port-item-header"
                                             data-target="port-entry-body-<?php echo h((string) $i); ?>"
                                             role="button"
                                             tabindex="0"
                                             aria-expanded="<?php echo $i === 0 ? 'true' : 'false'; ?>">
                                            <h6 class="font-weight-bold text-secondary mb-0">
                                                <?php echo h(sprintf(t('notification_port', 'port_order_label'), $i + 1)); ?>
                                            </h6>
                                            <i class="fas fa-caret-down section-toggle-icon"></i>
                                        </div>

                                        <div id="port-entry-body-<?php echo h((string) $i); ?>" class="notification-port-item-body<?php echo $i === 0 ? '' : ' is-collapsed'; ?>">
                                        <div class="form-group">
                                            <label><?php echo h(t('notification_port', 'select_port')); ?></label>
                                            <select name="ports[<?php echo h((string) $i); ?>][port_id]" class="form-control">
                                                <option value=""><?php echo h(t('notification_port', 'select_port_placeholder')); ?></option>

                                                <?php foreach ($ref_ports as $p) { ?>
                                                    <option value="<?php echo h($p['id']); ?>"
                                                        <?php echo ((string) ($submitted_ports[$i]['port_id'] ?? '') === (string) $p['id']) ? 'selected' : ''; ?>>
                                                        <?php
                                                            echo h($p['port_name_th']);

                                                            if (!empty($p['province'])) {
                                                                echo ' - ' . h($p['province']);
                                                            }

                                                            if (!empty($p['license_no'])) {
                                                                echo ' / ' . h($p['license_no']);
                                                            }
                                                        ?>
                                                    </option>
                                                <?php } ?>
                                            </select>
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group col-md-6">
                                                <label><?php echo h(t('notification_port', 'arrival_date')); ?></label>
                                                <input type="date"
                                                       name="ports[<?php echo h((string) $i); ?>][arrival_date]"
                                                       class="form-control"
                                                       value="<?php echo h($submitted_ports[$i]['arrival_date'] ?? ''); ?>">
                                            </div>

                                            <div class="form-group col-md-6">
                                                <label><?php echo h(t('notification_port', 'arrival_time')); ?></label>
                                                <input type="time" step="1"
                                                       name="ports[<?php echo h((string) $i); ?>][arrival_time]"
                                                       class="form-control"
                                                       value="<?php echo h($submitted_ports[$i]['arrival_time'] ?? ''); ?>">
                                            </div>
                                        </div>

                                        <div class="form-row">
                                            <div class="form-group col-md-6">
                                                <label><?php echo h(t('notification_port', 'unloading_date')); ?></label>
                                                <input type="date"
                                                       name="ports[<?php echo h((string) $i); ?>][unloading_date]"
                                                       class="form-control"
                                                       value="<?php echo h($submitted_ports[$i]['unloading_date'] ?? ''); ?>">
                                            </div>

                                            <div class="form-group col-md-6">
                                                <label><?php echo h(t('notification_port', 'unloading_time')); ?></label>
                                                <input type="time" step="1"
                                                       name="ports[<?php echo h((string) $i); ?>][unloading_time]"
                                                       class="form-control"
                                                       value="<?php echo h($submitted_ports[$i]['unloading_time'] ?? ''); ?>">
                                            </div>
                                        </div>

                                        <div class="form-group mb-0">
                                            <label><?php echo h(t('notification_port', 'remark')); ?></label>
                                            <textarea name="ports[<?php echo h((string) $i); ?>][remark]"
                                                      class="form-control"
                                                      rows="2"><?php echo h($submitted_ports[$i]['remark'] ?? ''); ?></textarea>
                                        </div>
                                        </div>
                                    </div>
                                <?php } ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6 col-md-12 mb-4">
                        <div class="card border-left-info h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center mb-3 notification-port-collapsible-header"
                                     data-target="importers-body"
                                     role="button"
                                     tabindex="0"
                                     aria-expanded="true">
                                    <h6 class="font-weight-bold text-info mb-0"><?php echo h(t('notification_port', 'importers_title')); ?></h6>
                                    <i class="fas fa-caret-down section-toggle-icon" id="importers-toggle-icon"></i>
                                </div>

                                <div id="importers-body" class="notification-port-collapsible-body">
                                <?php for ($i = 0; $i < 5; $i++) { ?>
                                    <div class="border rounded p-3 mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-3 notification-port-item-header"
                                             data-target="importer-entry-body-<?php echo h((string) $i); ?>"
                                             role="button"
                                             tabindex="0"
                                             aria-expanded="<?php echo $i === 0 ? 'true' : 'false'; ?>">
                                            <h6 class="font-weight-bold text-secondary mb-0">
                                                <?php echo h(sprintf(t('notification_port', 'importer_order_label'), $i + 1)); ?>
                                            </h6>
                                            <i class="fas fa-caret-down section-toggle-icon"></i>
                                        </div>

                                        <div id="importer-entry-body-<?php echo h((string) $i); ?>" class="notification-port-item-body<?php echo $i === 0 ? '' : ' is-collapsed'; ?>">
                                        <div class="form-group">
                                            <label><?php echo h(t('notification_port', 'search_importer')); ?></label>
                                            <input type="text"
                                                   name="importers[<?php echo h((string) $i); ?>][full_name]"
                                                   class="form-control"
                                                   list="importer_name_list"
                                                   value="<?php echo h($submitted_importers[$i]['full_name'] ?? ''); ?>"
                                                   placeholder="<?php echo h(t('notification_port', 'search_importer_placeholder')); ?>">
                                        </div>

                                        <div class="form-group">
                                            <label><?php echo h(t('notification_port', 'importer_id_optional')); ?></label>
                                            <select name="importers[<?php echo h((string) $i); ?>][person_id]" class="form-control">
                                                <option value=""><?php echo h(t('notification_port', 'select_importer_placeholder')); ?></option>
                                                <?php foreach ($ref_importers as $importer_option) { ?>
                                                    <option value="<?php echo h((string) $importer_option['id']); ?>"
                                                        <?php echo ((string) ($submitted_importers[$i]['person_id'] ?? '') === (string) $importer_option['id']) ? 'selected' : ''; ?>>
                                                        <?php echo h($importer_option['full_name']); ?>
                                                    </option>
                                                <?php } ?>
                                            </select>
                                        </div>

                                        <div class="form-group mb-0">
                                            <label><?php echo h(t('notification_port', 'remark')); ?></label>
                                            <textarea name="importers[<?php echo h((string) $i); ?>][remark]"
                                                      class="form-control"
                                                      rows="2"><?php echo h($submitted_importers[$i]['remark'] ?? ''); ?></textarea>
                                        </div>
                                        </div>
                                    </div>
                                <?php } ?>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i>
                    <?php echo h(t('common', 'save')); ?>
                </button>

                <a href="<?php echo url_for('/inspector/notification_port/index.php'); ?>"
                   class="btn btn-secondary">
                    <?php echo h(t('notification_port', 'view_all_ports')); ?>
                </a>

            </form>

        </div>

        <?php } ?>

    </div>

</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(document).ready(function () {
    NotificationFormValidation.attach(document.querySelector('form[action*="notification_port/add.php"]'), {
        type: 'port',
        messages: <?php echo NotificationFormValidation::messages('notification_port', ['arrival_date_invalid', 'unloading_date_invalid', 'arrival_time_invalid', 'unloading_time_invalid', 'arrival_time_requires_date', 'unloading_time_requires_date', 'unloading_before_arrival_datetime', 'remark_too_long', 'port_order_invalid', 'importer_name_too_long', 'importer_name_mismatch', 'importer_not_found', 'port_row_requires_port', 'at_least_one_port_required', 'importer_row_requires_person']); ?>
    });
    $('.notification-port-collapsible-header').on('click', function (e) {
        e.preventDefault();

        const header = $(this);
        const targetId = header.data('target');
        const body = $('#' + targetId);
        const icon = header.find('.section-toggle-icon');
        const isCollapsed = body.hasClass('is-collapsed');

        body.toggleClass('is-collapsed', !isCollapsed);
        header.attr('aria-expanded', isCollapsed ? 'true' : 'false');
        icon.toggleClass('fa-caret-down', !isCollapsed).toggleClass('fa-caret-up', isCollapsed);
    });

    $('.notification-port-item-header').on('click', function (e) {
        e.preventDefault();

        const header = $(this);
        const targetId = header.data('target');
        const body = $('#' + targetId);
        const icon = header.find('.section-toggle-icon');
        const isCollapsed = body.hasClass('is-collapsed');

        body.toggleClass('is-collapsed', !isCollapsed);
        header.attr('aria-expanded', isCollapsed ? 'true' : 'false');
        icon.toggleClass('fa-caret-down', !isCollapsed).toggleClass('fa-caret-up', isCollapsed);
    });

    $('.notification-port-collapsible-header, .notification-port-item-header').on('keydown', function (e) {
        if (e.which === 13 || e.which === 32) {
            e.preventDefault();
            $(this).trigger('click');
        }
    });

    $('.delete-port-form .delete-link').on('click', function (e) {
        e.preventDefault();

        const form = $(this).closest('form');

        Swal.fire({
            title: "<?php echo h(t('notification_port', 'delete_confirm_title')); ?>",
            html: "<?php echo h(t('notification_port', 'delete_confirm')); ?>",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: "<?php echo h(t('notification_port', 'delete_confirm_button')); ?>",
            cancelButtonText: "<?php echo h(t('common', 'cancel')); ?>"
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });
    });
});
</script>
