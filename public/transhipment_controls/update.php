<?php

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_role(['inspector']);

$database = Database::connect();

function tc_update_redirect_edit(int $id): void
{
    redirect_to(url_for('/transhipment_controls/edit.php?id=' . urlencode((string) $id)));
}

function tc_update_normalize_ids($value): array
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

function tc_update_valid_date(?string $value): bool
{
    if ($value === null || $value === '') {
        return true;
    }

    $dt = DateTime::createFromFormat('Y-m-d', $value);
    return $dt instanceof DateTime && $dt->format('Y-m-d') === $value;
}

function tc_update_valid_time(?string $value): bool
{
    if ($value === null || $value === '') {
        return true;
    }

    $dt = DateTime::createFromFormat('H:i', $value);
    return $dt instanceof DateTime && $dt->format('H:i') === $value;
}

if (!is_post_request()) {
    $_SESSION['error'] = t('transhipment_controls', 'method_not_allowed');
    redirect_to(url_for('/transhipment_controls/index.php'));
}

if (!csrf_verify()) {
    $_SESSION['error'] = t('transhipment_controls', 'invalid_csrf');
    redirect_to(url_for('/transhipment_controls/index.php'));
}

$id = (int) ($_POST['id'] ?? 0);
if ($id <= 0) {
    redirect_to(url_for('/transhipment_controls/index.php'));
}

$stmt_control = $database->prepare(
    "
    SELECT
        tc.id,
        tc.notification_id,
        tc.notification_port_id,
        np.port_id AS notification_port_ref_id
    FROM transhipment_controls tc
    LEFT JOIN notification_port np
        ON np.id = tc.notification_port_id
    WHERE tc.id = :id
    LIMIT 1
    "
);
$stmt_control->bindValue(':id', $id, PDO::PARAM_INT);
$stmt_control->execute();
$control = $stmt_control->fetch(PDO::FETCH_ASSOC) ?: null;

if (!$control) {
    $_SESSION['error'] = t('transhipment_controls', 'record_not_found');
    redirect_to(url_for('/transhipment_controls/index.php'));
}

$port_id = (int) ($_POST['port_id'] ?? 0);
$control_date = trim((string) ($_POST['control_date'] ?? ''));
$control_start_time = trim((string) ($_POST['control_start_time'] ?? ''));
$control_end_time = trim((string) ($_POST['control_end_time'] ?? ''));
$requested_weight_kg_raw = trim((string) ($_POST['requested_weight_kg'] ?? ''));
$estimated_weight_kg_raw = trim((string) ($_POST['estimated_weight_kg'] ?? ''));
$actual_weight_kg_raw = trim((string) ($_POST['actual_weight_kg'] ?? ''));
$control_status = strtoupper(trim((string) ($_POST['control_status'] ?? 'DRAFT')));
$unloading_status = strtoupper(trim((string) ($_POST['unloading_status'] ?? 'PENDING')));
$remark = trim((string) ($_POST['remark'] ?? ''));
$port_raw_text = trim((string) ($_POST['port_raw_text'] ?? ''));

$selected_importer_ids = tc_update_normalize_ids($_POST['importer_person_ids'] ?? []);
$selected_inspector_ids = tc_update_normalize_ids($_POST['inspector_user_ids'] ?? []);

$errors = [];

$allowed_control_status = ['DRAFT', 'COMPLETED', 'NOT_USED'];
$allowed_unloading_status = ['PENDING', 'IN_PROGRESS', 'COMPLETED', 'NOT_USED'];

if (!in_array($control_status, $allowed_control_status, true)) {
    $errors[] = t('transhipment_controls', 'error_update_failed');
}

if (!in_array($unloading_status, $allowed_unloading_status, true)) {
    $errors[] = t('transhipment_controls', 'error_update_failed');
}

if (!tc_update_valid_date($control_date)) {
    $errors[] = t('transhipment_controls', 'invalid_control_date');
}

if (!tc_update_valid_time($control_start_time)) {
    $errors[] = t('transhipment_controls', 'invalid_start_time');
}

if (!tc_update_valid_time($control_end_time)) {
    $errors[] = t('transhipment_controls', 'invalid_end_time');
}

if ($control_start_time !== '' && $control_end_time !== '' && strtotime($control_end_time) < strtotime($control_start_time)) {
    $errors[] = t('transhipment_controls', 'invalid_time_range');
}

$requested_weight_kg = null;
$estimated_weight_kg = null;
$actual_weight_kg = null;

if ($requested_weight_kg_raw !== '') {
    if (!is_numeric($requested_weight_kg_raw) || (float) $requested_weight_kg_raw < 0) {
        $errors[] = t('transhipment_controls', 'invalid_weight');
    } else {
        $requested_weight_kg = (float) $requested_weight_kg_raw;
    }
}

if ($estimated_weight_kg_raw !== '') {
    if (!is_numeric($estimated_weight_kg_raw) || (float) $estimated_weight_kg_raw < 0) {
        $errors[] = t('transhipment_controls', 'invalid_weight');
    } else {
        $estimated_weight_kg = (float) $estimated_weight_kg_raw;
    }
}

if ($actual_weight_kg_raw !== '') {
    if (!is_numeric($actual_weight_kg_raw) || (float) $actual_weight_kg_raw < 0) {
        $errors[] = t('transhipment_controls', 'invalid_weight');
    } else {
        $actual_weight_kg = (float) $actual_weight_kg_raw;
    }
}

if ($port_id > 0) {
    $stmt_port = $database->prepare('SELECT id FROM ref_port WHERE id = :id AND is_active = 1 LIMIT 1');
    $stmt_port->bindValue(':id', $port_id, PDO::PARAM_INT);
    $stmt_port->execute();
    if (!$stmt_port->fetch(PDO::FETCH_ASSOC)) {
        $errors[] = t('transhipment_controls', 'invalid_port');
    }
}

$valid_importer_ids = [];
if (!empty($selected_importer_ids)) {
    $placeholders = implode(',', array_fill(0, count($selected_importer_ids), '?'));
    $stmt_importers = $database->prepare(
        "SELECT id FROM ref_person WHERE id IN ({$placeholders}) AND person_type = 'OPERATOR' AND is_active = 1"
    );
    $stmt_importers->execute($selected_importer_ids);
    $valid_importer_ids = array_map('intval', $stmt_importers->fetchAll(PDO::FETCH_COLUMN));

    if (count($valid_importer_ids) !== count($selected_importer_ids)) {
        $errors[] = t('transhipment_controls', 'invalid_importers');
    }
}

$valid_inspector_ids = [];
if (!empty($selected_inspector_ids)) {
    $placeholders = implode(',', array_fill(0, count($selected_inspector_ids), '?'));
    $stmt_inspectors = $database->prepare(
        "SELECT id FROM users WHERE id IN ({$placeholders}) AND role = 'inspector' AND is_active = 1"
    );
    $stmt_inspectors->execute($selected_inspector_ids);
    $valid_inspector_ids = array_map('intval', $stmt_inspectors->fetchAll(PDO::FETCH_COLUMN));

    if (count($valid_inspector_ids) !== count($selected_inspector_ids)) {
        $errors[] = t('transhipment_controls', 'invalid_inspectors');
    }
}

if ($control_status === 'COMPLETED') {
    if ($port_id <= 0 && $port_raw_text === '') {
        $errors[] = t('transhipment_controls', 'completed_actual_port_required');
    }

    if ($control_date === '') {
        $errors[] = t('transhipment_controls', 'completed_date_required');
    }

    if ($actual_weight_kg === null) {
        $errors[] = t('transhipment_controls', 'completed_actual_weight_required');
    }

    if (count($valid_inspector_ids) < 1) {
        $errors[] = t('transhipment_controls', 'completed_inspector_required');
    }
}

if (!empty($errors)) {
    $_SESSION['error'] = implode(' ', $errors);
    tc_update_redirect_edit($id);
}

$difference_weight_kg = null;
$difference_percent = null;
if ($estimated_weight_kg !== null && $actual_weight_kg !== null) {
    $difference_weight_kg = $actual_weight_kg - $estimated_weight_kg;

    if ((float) $estimated_weight_kg !== 0.0) {
        $difference_percent = (($actual_weight_kg - $estimated_weight_kg) / $estimated_weight_kg) * 100;
    }
}

$notification_port_ref_id = (int) ($control['notification_port_ref_id'] ?? 0);
$is_port_changed = 0;
if ($port_id > 0 || $port_raw_text !== '') {
    if ($port_id !== $notification_port_ref_id) {
        $is_port_changed = 1;
    }
}

$current_user_id = (int) $session->get_user_id();
$ip_address = $_SERVER['REMOTE_ADDR'] ?? '';

try {
    $database->beginTransaction();

    $stmt_port_name = $database->prepare(
        "
        SELECT COALESCE(rp.port_name_th, rp.port_name_en, '') AS port_name
        FROM notification_port np
        LEFT JOIN ref_port rp
            ON rp.id = np.port_id
        WHERE np.id = :notification_port_id
        LIMIT 1
        "
    );
    $stmt_port_name->bindValue(':notification_port_id', (int) $control['notification_port_id'], PDO::PARAM_INT);
    $stmt_port_name->execute();
    $port_name_snapshot = (string) ($stmt_port_name->fetchColumn() ?? '');

    $stmt_update = $database->prepare(
        "
        UPDATE transhipment_controls
        SET
            port_id = :port_id,
            port_name_snapshot = :port_name_snapshot,
            port_raw_text = :port_raw_text,
            control_date = :control_date,
            control_start_time = :control_start_time,
            control_end_time = :control_end_time,
            requested_weight_kg = :requested_weight_kg,
            estimated_weight_kg = :estimated_weight_kg,
            actual_weight_kg = :actual_weight_kg,
            difference_weight_kg = :difference_weight_kg,
            difference_percent = :difference_percent,
            unloading_status = :unloading_status,
            control_status = :control_status,
            is_port_changed = :is_port_changed,
            remark = :remark,
            updated_by = :updated_by,
            updated_ip = :updated_ip,
            updated_at = NOW()
        WHERE id = :id
        LIMIT 1
        "
    );

    $stmt_update->bindValue(':port_id', $port_id > 0 ? $port_id : null, $port_id > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
    $stmt_update->bindValue(':port_name_snapshot', $port_name_snapshot, PDO::PARAM_STR);
    $stmt_update->bindValue(':port_raw_text', $port_raw_text !== '' ? $port_raw_text : null, $port_raw_text !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
    $stmt_update->bindValue(':control_date', $control_date !== '' ? $control_date : null, $control_date !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
    $stmt_update->bindValue(':control_start_time', $control_start_time !== '' ? $control_start_time . ':00' : null, $control_start_time !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
    $stmt_update->bindValue(':control_end_time', $control_end_time !== '' ? $control_end_time . ':00' : null, $control_end_time !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
    $stmt_update->bindValue(':requested_weight_kg', $requested_weight_kg, $requested_weight_kg === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt_update->bindValue(':estimated_weight_kg', $estimated_weight_kg, $estimated_weight_kg === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt_update->bindValue(':actual_weight_kg', $actual_weight_kg, $actual_weight_kg === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt_update->bindValue(':difference_weight_kg', $difference_weight_kg, $difference_weight_kg === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt_update->bindValue(':difference_percent', $difference_percent, $difference_percent === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $stmt_update->bindValue(':unloading_status', $unloading_status, PDO::PARAM_STR);
    $stmt_update->bindValue(':control_status', $control_status, PDO::PARAM_STR);
    $stmt_update->bindValue(':is_port_changed', $is_port_changed, PDO::PARAM_INT);
    $stmt_update->bindValue(':remark', $remark !== '' ? $remark : null, $remark !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
    $stmt_update->bindValue(':updated_by', $current_user_id, PDO::PARAM_INT);
    $stmt_update->bindValue(':updated_ip', $ip_address, PDO::PARAM_STR);
    $stmt_update->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt_update->execute();

    $existing_importer_rows = $database->prepare(
        'SELECT id, person_id FROM transhipment_control_importers WHERE transhipment_control_id = :id'
    );
    $existing_importer_rows->bindValue(':id', $id, PDO::PARAM_INT);
    $existing_importer_rows->execute();
    $importer_rows = $existing_importer_rows->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $existing_importers_map = [];
    foreach ($importer_rows as $importer_row) {
        $person_id = (int) ($importer_row['person_id'] ?? 0);
        if ($person_id > 0) {
            $existing_importers_map[$person_id] = (int) $importer_row['id'];
        }
    }

    $stmt_importer_activate = $database->prepare(
        'UPDATE transhipment_control_importers SET is_active = 1, updated_at = NOW() WHERE id = :id LIMIT 1'
    );
    $stmt_importer_deactivate = $database->prepare(
        'UPDATE transhipment_control_importers SET is_active = 0, updated_at = NOW() WHERE id = :id LIMIT 1'
    );
    $stmt_importer_insert = $database->prepare(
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
            'MANUAL',
            1,
            :created_by,
            NOW(),
            NOW()
        FROM ref_person rp
        WHERE rp.id = :person_id
        LIMIT 1
        "
    );

    foreach ($existing_importers_map as $person_id => $row_id) {
        if (in_array((int) $person_id, $valid_importer_ids, true)) {
            $stmt_importer_activate->bindValue(':id', $row_id, PDO::PARAM_INT);
            $stmt_importer_activate->execute();
        } else {
            $stmt_importer_deactivate->bindValue(':id', $row_id, PDO::PARAM_INT);
            $stmt_importer_deactivate->execute();
        }
    }

    foreach ($valid_importer_ids as $person_id) {
        if (!isset($existing_importers_map[$person_id])) {
            $stmt_importer_insert->bindValue(':control_id', $id, PDO::PARAM_INT);
            $stmt_importer_insert->bindValue(':person_id', $person_id, PDO::PARAM_INT);
            $stmt_importer_insert->bindValue(':created_by', $current_user_id, PDO::PARAM_INT);
            $stmt_importer_insert->execute();
        }
    }

    $existing_inspector_rows = $database->prepare(
        'SELECT id, user_id FROM transhipment_control_inspectors WHERE transhipment_control_id = :id'
    );
    $existing_inspector_rows->bindValue(':id', $id, PDO::PARAM_INT);
    $existing_inspector_rows->execute();
    $inspector_rows = $existing_inspector_rows->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $existing_inspectors_map = [];
    foreach ($inspector_rows as $inspector_row) {
        $user_id = (int) ($inspector_row['user_id'] ?? 0);
        if ($user_id > 0) {
            $existing_inspectors_map[$user_id] = (int) $inspector_row['id'];
        }
    }

    $stmt_inspector_activate = $database->prepare(
        'UPDATE transhipment_control_inspectors SET is_active = 1, updated_at = NOW() WHERE id = :id LIMIT 1'
    );
    $stmt_inspector_deactivate = $database->prepare(
        'UPDATE transhipment_control_inspectors SET is_active = 0, updated_at = NOW() WHERE id = :id LIMIT 1'
    );
    $stmt_inspector_insert = $database->prepare(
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

    foreach ($existing_inspectors_map as $user_id => $row_id) {
        if (in_array((int) $user_id, $valid_inspector_ids, true)) {
            $stmt_inspector_activate->bindValue(':id', $row_id, PDO::PARAM_INT);
            $stmt_inspector_activate->execute();
        } else {
            $stmt_inspector_deactivate->bindValue(':id', $row_id, PDO::PARAM_INT);
            $stmt_inspector_deactivate->execute();
        }
    }

    foreach ($valid_inspector_ids as $user_id) {
        if (!isset($existing_inspectors_map[$user_id])) {
            $stmt_inspector_insert->bindValue(':control_id', $id, PDO::PARAM_INT);
            $stmt_inspector_insert->bindValue(':user_id', $user_id, PDO::PARAM_INT);
            $stmt_inspector_insert->bindValue(':created_by', $current_user_id, PDO::PARAM_INT);
            $stmt_inspector_insert->execute();
        }
    }

    audit_log(
        'TRANSHIPMENT_CONTROL_UPDATE',
        'transhipment_controls',
        $id,
        'Updated transhipment control id=' . $id
    );

    $database->commit();

    $_SESSION['message'] = t('transhipment_controls', 'update_success');
    redirect_to(url_for('/transhipment_controls/view.php?id=' . urlencode((string) $id)));
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }

    error_log('[TRANSHIPMENT_CONTROL_UPDATE] ' . $exception->getMessage());
    $_SESSION['error'] = t('transhipment_controls', 'error_update_failed');
    tc_update_redirect_edit($id);
}
