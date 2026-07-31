<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$database = Database::connect();

function tc_store_allowed_return_to(string $value): string
{
    $value = trim($value);
    if (in_array($value, ['notification_list', 'notification_view', 'transhipment_control_list'], true)) {
        return $value;
    }

    return 'transhipment_control_list';
}

function tc_store_redirect_create(int $notification_id, string $return_to): void
{
    $query = ['return_to' => $return_to];
    if ($notification_id > 0) {
        $query['notification_id'] = $notification_id;
    }

    redirect_to(url_for('/transhipment_controls/create.php?' . http_build_query($query)));
}

function tc_store_redirect_notification_list(int $notification_id): void
{
    if ($notification_id > 0) {
        redirect_to(url_for('/inspector/notification/index.php?highlight=' . urlencode((string) $notification_id)));
    }

    redirect_to(url_for('/inspector/notification/index.php'));
}

function tc_store_valid_date(?string $value): bool
{
    if ($value === null || $value === '') {
        return true;
    }

    $dt = DateTime::createFromFormat('Y-m-d', $value);
    return $dt instanceof DateTime && $dt->format('Y-m-d') === $value;
}

function tc_store_valid_time(?string $value): bool
{
    if ($value === null || $value === '') {
        return true;
    }

    $dt = DateTime::createFromFormat('H:i', $value);
    return $dt instanceof DateTime && $dt->format('H:i') === $value;
}

function tc_store_normalize_ids($value): array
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

if (!is_post_request()) {
    $_SESSION['error'] = t('transhipment_controls', 'method_not_allowed');
    redirect_to(url_for('/transhipment_controls/index.php'));
}

if (!csrf_verify()) {
    $_SESSION['error'] = t('transhipment_controls', 'invalid_csrf');
    redirect_to(url_for('/transhipment_controls/index.php'));
}

$notification_id = (int) ($_POST['notification_id'] ?? 0);
$return_to = tc_store_allowed_return_to((string) ($_POST['return_to'] ?? 'transhipment_control_list'));
$rows = $_POST['rows'] ?? [];

if ($notification_id <= 0 || !is_array($rows)) {
    $_SESSION['error'] = t('transhipment_controls', 'notification_required');
    tc_store_redirect_create($notification_id, $return_to);
}

$stmt_notification = $database->prepare('SELECT id, notification_status FROM notifications WHERE id = :id LIMIT 1');
$stmt_notification->bindValue(':id', $notification_id, PDO::PARAM_INT);
$stmt_notification->execute();
$notification = $stmt_notification->fetch(PDO::FETCH_ASSOC) ?: null;

if (!$notification) {
    $_SESSION['error'] = t('transhipment_controls', 'notification_not_found');
    tc_store_redirect_create($notification_id, $return_to);
}

$notification_status = strtoupper((string) ($notification['notification_status'] ?? 'ACTIVE'));
if (in_array($notification_status, ['CANCELLED', 'COMPLETED'], true)) {
    $_SESSION['error'] = t('transhipment_controls', 'notification_not_allowed_add');
    if ($return_to === 'notification_list') {
        tc_store_redirect_notification_list($notification_id);
    }
    if ($return_to === 'notification_view') {
        redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $notification_id)));
    }
    tc_store_redirect_create($notification_id, $return_to);
}

$template_importers = $database->prepare('SELECT id, person_id FROM notification_importer WHERE notification_id = :notification_id');
$template_importers->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
$template_importers->execute();

$template_importer_person_ids = [];
$template_importer_map = [];
foreach ($template_importers->fetchAll(PDO::FETCH_ASSOC) as $template_importer_row) {
    $importer_id = (int) ($template_importer_row['id'] ?? 0);
    $person_id = (int) ($template_importer_row['person_id'] ?? 0);
    if ($person_id > 0) {
        $template_importer_person_ids[] = $person_id;
    }
    if ($importer_id > 0) {
        $template_importer_map[$importer_id] = $person_id;
    }
}
$template_importer_person_ids = array_values(array_unique($template_importer_person_ids));

$prepared_rows = [];
$errors = [];

$allowed_control_status = ['DRAFT', 'COMPLETED', 'NOT_USED'];
$allowed_unloading_status = ['PENDING', 'IN_PROGRESS', 'COMPLETED', 'NOT_USED'];

foreach ($rows as $index => $row) {
    if (!is_array($row) || !isset($row['use_row'])) {
        continue;
    }

    $notification_port_id = (int) ($row['notification_port_id'] ?? 0);
    $notification_importer_id = (int) ($row['notification_importer_id'] ?? 0);
    $port_id = (int) ($row['port_id'] ?? 0);

    $control_date = trim((string) ($row['control_date'] ?? ''));
    $control_start_time = trim((string) ($row['control_start_time'] ?? ''));
    $control_end_time = trim((string) ($row['control_end_time'] ?? ''));

    $requested_weight_kg_raw = trim((string) ($row['requested_weight_kg'] ?? ''));
    $estimated_weight_kg_raw = trim((string) ($row['estimated_weight_kg'] ?? ''));
    $actual_weight_kg_raw = trim((string) ($row['actual_weight_kg'] ?? ''));

    $control_status = strtoupper(trim((string) ($row['control_status'] ?? 'DRAFT')));
    $unloading_status = strtoupper(trim((string) ($row['unloading_status'] ?? 'PENDING')));

    $port_raw_text = trim((string) ($row['port_raw_text'] ?? ''));
    $remark = trim((string) ($row['remark'] ?? ''));

    $row_importer_ids = tc_store_normalize_ids($row['importer_person_ids'] ?? []);
    $row_inspector_ids = tc_store_normalize_ids($row['inspector_user_ids'] ?? []);

    if ($notification_port_id <= 0) {
        $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'notification_port_required');
        continue;
    }

    $stmt_port = $database->prepare(
        "
        SELECT
            np.id,
            np.notification_id,
            np.port_id,
            np.port_order,
            COALESCE(rp.port_name_th, rp.port_name_en, '') AS port_name
        FROM notification_port np
        LEFT JOIN ref_port rp
            ON rp.id = np.port_id
        WHERE np.id = :id
          AND np.notification_id = :notification_id
        LIMIT 1
        "
    );
    $stmt_port->bindValue(':id', $notification_port_id, PDO::PARAM_INT);
    $stmt_port->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
    $stmt_port->execute();
    $template_port = $stmt_port->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!$template_port) {
        $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'notification_port_not_of_notification');
        continue;
    }

    if ($notification_importer_id > 0) {
        if (!isset($template_importer_map[$notification_importer_id])) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'notification_importer_not_of_notification');
            continue;
        }
    }

    if ($port_id > 0) {
        $stmt_actual_port = $database->prepare('SELECT id FROM ref_port WHERE id = :id AND is_active = 1 LIMIT 1');
        $stmt_actual_port->bindValue(':id', $port_id, PDO::PARAM_INT);
        $stmt_actual_port->execute();
        if (!$stmt_actual_port->fetch(PDO::FETCH_ASSOC)) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_port');
            continue;
        }
    }

    if (!in_array($control_status, $allowed_control_status, true) || !in_array($unloading_status, $allowed_unloading_status, true)) {
        $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'error_save_failed');
        continue;
    }

    if (!tc_store_valid_date($control_date)) {
        $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_control_date');
        continue;
    }

    if (!tc_store_valid_time($control_start_time) || !tc_store_valid_time($control_end_time)) {
        $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_time_range');
        continue;
    }

    if ($control_start_time !== '' && $control_end_time !== '' && strtotime($control_end_time) < strtotime($control_start_time)) {
        $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_time_range');
        continue;
    }

    $requested_weight_kg = null;
    $estimated_weight_kg = null;
    $actual_weight_kg = null;

    if ($requested_weight_kg_raw !== '') {
        if (!is_numeric($requested_weight_kg_raw) || (float) $requested_weight_kg_raw < 0) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_weight');
            continue;
        }
        $requested_weight_kg = (float) $requested_weight_kg_raw;
    }

    if ($estimated_weight_kg_raw !== '') {
        if (!is_numeric($estimated_weight_kg_raw) || (float) $estimated_weight_kg_raw < 0) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_weight');
            continue;
        }
        $estimated_weight_kg = (float) $estimated_weight_kg_raw;
    }

    if ($actual_weight_kg_raw !== '') {
        if (!is_numeric($actual_weight_kg_raw) || (float) $actual_weight_kg_raw < 0) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_weight');
            continue;
        }
        $actual_weight_kg = (float) $actual_weight_kg_raw;
    }

    if (!empty($row_importer_ids)) {
        $importer_placeholders = implode(',', array_fill(0, count($row_importer_ids), '?'));
        $stmt_importers = $database->prepare(
            "SELECT id FROM ref_person WHERE id IN ({$importer_placeholders}) AND person_type = 'OPERATOR' AND is_active = 1"
        );
        $stmt_importers->execute($row_importer_ids);
        $valid_importers = array_map('intval', $stmt_importers->fetchAll(PDO::FETCH_COLUMN));

        if (count($valid_importers) !== count($row_importer_ids)) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_importers');
            continue;
        }

        $row_importer_ids = $valid_importers;
    }

    if (!empty($row_inspector_ids)) {
        $inspector_placeholders = implode(',', array_fill(0, count($row_inspector_ids), '?'));
        $stmt_inspectors = $database->prepare(
            "SELECT id FROM users WHERE id IN ({$inspector_placeholders}) AND role = 'inspector' AND is_active = 1"
        );
        $stmt_inspectors->execute($row_inspector_ids);
        $valid_inspectors = array_map('intval', $stmt_inspectors->fetchAll(PDO::FETCH_COLUMN));

        if (count($valid_inspectors) !== count($row_inspector_ids)) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'invalid_inspectors');
            continue;
        }

        $row_inspector_ids = $valid_inspectors;
    }

    if ($control_status === 'COMPLETED') {
        if ($port_id <= 0 && $port_raw_text === '') {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'completed_actual_port_required');
            continue;
        }

        if ($control_date === '') {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'completed_date_required');
            continue;
        }

        if ($actual_weight_kg === null) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'completed_actual_weight_required');
            continue;
        }

        if (count($row_inspector_ids) < 1) {
            $errors[] = sprintf(t('transhipment_controls', 'row_error_prefix'), $index + 1) . ' ' . t('transhipment_controls', 'completed_inspector_required');
            continue;
        }
    }

    $difference_weight_kg = null;
    $difference_percent = null;

    if ($estimated_weight_kg !== null && $actual_weight_kg !== null) {
        $difference_weight_kg = $actual_weight_kg - $estimated_weight_kg;
        if ((float) $estimated_weight_kg !== 0.0) {
            $difference_percent = (($actual_weight_kg - $estimated_weight_kg) / $estimated_weight_kg) * 100;
        }
    }

    $template_port_id = (int) ($template_port['port_id'] ?? 0);
    $is_port_changed = 0;
    if ($port_id > 0 || $port_raw_text !== '') {
        if ($port_id !== $template_port_id) {
            $is_port_changed = 1;
        }
    }

    $prepared_rows[] = [
        'notification_port_id' => $notification_port_id,
        'notification_importer_id' => $notification_importer_id,
        'template_port_name' => (string) ($template_port['port_name'] ?? ''),
        'port_id' => $port_id,
        'control_date' => $control_date,
        'control_start_time' => $control_start_time,
        'control_end_time' => $control_end_time,
        'requested_weight_kg' => $requested_weight_kg,
        'estimated_weight_kg' => $estimated_weight_kg,
        'actual_weight_kg' => $actual_weight_kg,
        'difference_weight_kg' => $difference_weight_kg,
        'difference_percent' => $difference_percent,
        'unloading_status' => $unloading_status,
        'control_status' => $control_status,
        'is_port_changed' => $is_port_changed,
        'remark' => $remark,
        'port_raw_text' => $port_raw_text,
        'importer_person_ids' => $row_importer_ids,
        'inspector_user_ids' => $row_inspector_ids
    ];
}

if (empty($prepared_rows)) {
    if (empty($errors)) {
        $errors[] = t('transhipment_controls', 'no_rows_selected');
    }
}

if (!empty($errors)) {
    $_SESSION['error'] = implode(' ', $errors);
    tc_store_redirect_create($notification_id, $return_to);
}

$current_user_id = (int) $session->get_user_id();
$ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
$created_ids = [];

try {
    $database->beginTransaction();

    $stmt_insert_control = $database->prepare(
        "
        INSERT INTO transhipment_controls (
            notification_id,
            notification_port_id,
            port_id,
            port_name_snapshot,
            port_raw_text,
            control_date,
            control_start_time,
            control_end_time,
            requested_weight_kg,
            estimated_weight_kg,
            actual_weight_kg,
            difference_weight_kg,
            difference_percent,
            unloading_status,
            control_status,
            source_type,
            is_port_changed,
            remark,
            created_by,
            created_ip,
            updated_by,
            updated_ip,
            created_at,
            updated_at
        ) VALUES (
            :notification_id,
            :notification_port_id,
            :port_id,
            :port_name_snapshot,
            :port_raw_text,
            :control_date,
            :control_start_time,
            :control_end_time,
            :requested_weight_kg,
            :estimated_weight_kg,
            :actual_weight_kg,
            :difference_weight_kg,
            :difference_percent,
            :unloading_status,
            :control_status,
            'NOTIFICATION',
            :is_port_changed,
            :remark,
            :created_by,
            :created_ip,
            :updated_by,
            :updated_ip,
            NOW(),
            NOW()
        )
        "
    );

    $stmt_insert_importer = $database->prepare(
        "
        INSERT INTO transhipment_control_importers (
            transhipment_control_id,
            person_id,
            importer_name_snapshot,
            source_type,
            is_active,
            created_by,
            created_at,
            updated_at
        )
        SELECT
            :control_id,
            rp.id,
            rp.full_name,
            :source_type,
            1,
            :created_by,
            NOW(),
            NOW()
        FROM ref_person rp
        WHERE rp.id = :person_id
        LIMIT 1
        "
    );

    $stmt_insert_inspector = $database->prepare(
        "
        INSERT INTO transhipment_control_inspectors (
            transhipment_control_id,
            user_id,
            inspector_name_snapshot,
            source_type,
            is_active,
            created_by,
            created_at,
            updated_at
        )
        SELECT
            :control_id,
            u.id,
            u.full_name,
            'MANUAL',
            1,
            :created_by,
            NOW(),
            NOW()
        FROM users u
        WHERE u.id = :user_id
        LIMIT 1
        "
    );

    foreach ($prepared_rows as $prepared_row) {
        $stmt_insert_control->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
        $stmt_insert_control->bindValue(':notification_port_id', (int) $prepared_row['notification_port_id'], PDO::PARAM_INT);
        $stmt_insert_control->bindValue(':port_id', (int) $prepared_row['port_id'] > 0 ? (int) $prepared_row['port_id'] : null, (int) $prepared_row['port_id'] > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt_insert_control->bindValue(':port_name_snapshot', (string) $prepared_row['template_port_name'], PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':port_raw_text', $prepared_row['port_raw_text'] !== '' ? $prepared_row['port_raw_text'] : null, $prepared_row['port_raw_text'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt_insert_control->bindValue(':control_date', $prepared_row['control_date'] !== '' ? $prepared_row['control_date'] : null, $prepared_row['control_date'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt_insert_control->bindValue(':control_start_time', $prepared_row['control_start_time'] !== '' ? $prepared_row['control_start_time'] . ':00' : null, $prepared_row['control_start_time'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt_insert_control->bindValue(':control_end_time', $prepared_row['control_end_time'] !== '' ? $prepared_row['control_end_time'] . ':00' : null, $prepared_row['control_end_time'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt_insert_control->bindValue(':requested_weight_kg', $prepared_row['requested_weight_kg'], $prepared_row['requested_weight_kg'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':estimated_weight_kg', $prepared_row['estimated_weight_kg'], $prepared_row['estimated_weight_kg'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':actual_weight_kg', $prepared_row['actual_weight_kg'], $prepared_row['actual_weight_kg'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':difference_weight_kg', $prepared_row['difference_weight_kg'], $prepared_row['difference_weight_kg'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':difference_percent', $prepared_row['difference_percent'], $prepared_row['difference_percent'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':unloading_status', (string) $prepared_row['unloading_status'], PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':control_status', (string) $prepared_row['control_status'], PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':is_port_changed', (int) $prepared_row['is_port_changed'], PDO::PARAM_INT);
        $stmt_insert_control->bindValue(':remark', $prepared_row['remark'] !== '' ? $prepared_row['remark'] : null, $prepared_row['remark'] !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt_insert_control->bindValue(':created_by', $current_user_id, PDO::PARAM_INT);
        $stmt_insert_control->bindValue(':created_ip', $ip_address, PDO::PARAM_STR);
        $stmt_insert_control->bindValue(':updated_by', $current_user_id, PDO::PARAM_INT);
        $stmt_insert_control->bindValue(':updated_ip', $ip_address, PDO::PARAM_STR);
        $stmt_insert_control->execute();

        $control_id = (int) $database->lastInsertId();
        $created_ids[] = $control_id;

        foreach ($prepared_row['importer_person_ids'] as $importer_person_id) {
            $source_type = in_array((int) $importer_person_id, $template_importer_person_ids, true) ? 'NOTIFICATION' : 'MANUAL';
            $stmt_insert_importer->bindValue(':control_id', $control_id, PDO::PARAM_INT);
            $stmt_insert_importer->bindValue(':person_id', (int) $importer_person_id, PDO::PARAM_INT);
            $stmt_insert_importer->bindValue(':source_type', $source_type, PDO::PARAM_STR);
            $stmt_insert_importer->bindValue(':created_by', $current_user_id, PDO::PARAM_INT);
            $stmt_insert_importer->execute();
        }

        foreach ($prepared_row['inspector_user_ids'] as $inspector_user_id) {
            $stmt_insert_inspector->bindValue(':control_id', $control_id, PDO::PARAM_INT);
            $stmt_insert_inspector->bindValue(':user_id', (int) $inspector_user_id, PDO::PARAM_INT);
            $stmt_insert_inspector->bindValue(':created_by', $current_user_id, PDO::PARAM_INT);
            $stmt_insert_inspector->execute();
        }

        audit_log(
            'TRANSHIPMENT_CONTROL_CREATE',
            'transhipment_controls',
            $control_id,
            'Created transhipment control for notification_id=' . $notification_id
        );
    }

    $database->commit();

    $_SESSION['success'] = t('transhipment_controls', 'save_success');

    if ($return_to === 'notification_list') {
        tc_store_redirect_notification_list($notification_id);
    }

    if ($return_to === 'notification_view') {
        redirect_to(url_for('/inspector/notification/view.php?id=' . urlencode((string) $notification_id) . '&tc_highlight=' . urlencode((string) ($created_ids[0] ?? 0))));
    }

    redirect_to(url_for('/transhipment_controls/index.php'));
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }

    error_log('[TRANSHIPMENT_CONTROL_STORE] ' . $exception->getMessage());
    $_SESSION['error'] = t('transhipment_controls', 'error_save_failed');
    tc_store_redirect_create($notification_id, $return_to);
}
