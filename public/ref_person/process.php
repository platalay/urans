<?php

ini_set('display_errors', '0');
ini_set('html_errors', '0');
ob_start();

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

function ref_person_respond(array $payload, int $status_code = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');

    $json = json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
        | JSON_INVALID_UTF8_SUBSTITUTE
    );

    if ($json === false) {
        error_log('[REF_PERSON_PROCESS_JSON] ' . json_last_error_msg());
        $json = '{"success":false,"message":"Unexpected JSON error."}';
    }

    echo $json;
    exit;
}

function ref_person_error(string $log_message, string $user_message, int $status_code = 400, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    ref_person_respond([
        'success' => false,
        'message' => $user_message,
    ], $status_code);
}

function normalize_text($value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/u', ' ', $value);

    return $value ?? '';
}

function normalize_compare_key(string $value): string
{
    return mb_strtolower(normalize_text($value), 'UTF-8');
}

function normalize_nullable_text($value): ?string
{
    $normalized = normalize_text($value);

    return $normalized === '' ? null : $normalized;
}

function ref_person_validate_id($value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);

    if ($id === false || $id === null || $id <= 0) {
        return 0;
    }

    return (int) $id;
}

function ref_person_load_by_id(PDO $database, int $id): ?array
{
    $stmt = $database->prepare(
        'SELECT id, person_type, full_name, organization_name, phone_number, remark, is_active, created_at, updated_at
         FROM ref_person
         WHERE id = :id
         LIMIT 1'
    );

    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function ref_person_find_duplicate(PDO $database, string $person_type, string $normalized_full_name, ?int $exclude_id = null, ?int $active_filter = null): ?array
{
    $sql = 'SELECT id, person_type, full_name, is_active
            FROM ref_person
            WHERE person_type = :person_type';

    if ($exclude_id !== null) {
        $sql .= ' AND id <> :exclude_id';
    }

    if ($active_filter !== null) {
        $sql .= ' AND is_active = :is_active';
    }

    $stmt = $database->prepare($sql);
    $stmt->bindValue(':person_type', $person_type, PDO::PARAM_STR);

    if ($exclude_id !== null) {
        $stmt->bindValue(':exclude_id', $exclude_id, PDO::PARAM_INT);
    }

    if ($active_filter !== null) {
        $stmt->bindValue(':is_active', $active_filter, PDO::PARAM_INT);
    }

    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    foreach ($rows as $row) {
        if (normalize_compare_key((string) ($row['full_name'] ?? '')) === $normalized_full_name) {
            return $row;
        }
    }

    return null;
}

function ref_person_safe_array(?array $row): array
{
    if ($row === null) {
        return [];
    }

    return [
        'id' => (int) ($row['id'] ?? 0),
        'person_type' => (string) ($row['person_type'] ?? ''),
        'full_name' => (string) ($row['full_name'] ?? ''),
        'organization_name' => $row['organization_name'] !== null ? (string) $row['organization_name'] : null,
        'phone_number' => $row['phone_number'] !== null ? (string) $row['phone_number'] : null,
        'remark' => $row['remark'] !== null ? (string) $row['remark'] : null,
        'is_active' => (int) ($row['is_active'] ?? 0),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
    ];
}

function ref_person_notify(string $event_code, string $message, int $actor_id, array $context): void
{
    NotificationService::dispatch($event_code, [
        'actor_id' => $actor_id,
        'message' => $message,
        'person_id' => $context['person_id'] ?? null,
        'full_name' => $context['full_name'] ?? null,
        'person_type' => $context['person_type'] ?? null,
    ]);
}

if (!is_post_request()) {
    ref_person_respond([
        'success' => false,
        'message' => t('ref_person', 'invalid_request'),
    ], 405);
}

if (!isset($session) || !$session->is_logged_in() || !in_array((string) ($session->role ?? ''), ['superuser', 'admin'], true)) {
    ref_person_respond([
        'success' => false,
        'message' => t('common', 'unauthorized'),
    ], 401);
}

if (!csrf_verify()) {
    ref_person_respond([
        'success' => false,
        'message' => t('ref_person', 'invalid_csrf'),
    ], 419);
}

$action = strtolower(trim((string) ($_POST['action'] ?? '')));
$actor_id = (int) ($session->get_user_id() ?? 0);
$actor_role = (string) ($session->role ?? '');

$person_type = strtoupper(trim((string) ($_POST['person_type'] ?? '')));
$full_name = normalize_text($_POST['full_name'] ?? '');
$organization_name = normalize_nullable_text($_POST['organization_name'] ?? null);
$phone_number = normalize_nullable_text($_POST['phone_number'] ?? null);
$remark = normalize_nullable_text($_POST['remark'] ?? null);

$allowed_types = ['OFFICER', 'OPERATOR'];

if (in_array($action, ['create', 'update'], true)) {
    if (!in_array($person_type, $allowed_types, true)) {
        ref_person_respond([
            'success' => false,
            'message' => t('ref_person', 'invalid_person_type'),
        ], 422);
    }

    if ($full_name === '') {
        ref_person_respond([
            'success' => false,
            'message' => t('ref_person', 'full_name_required'),
        ], 422);
    }
}

$database = Database::connect();

try {
    if ($action === 'create') {
        $normalized_full_name = normalize_compare_key($full_name);
        $duplicate = ref_person_find_duplicate($database, $person_type, $normalized_full_name);

        if ($duplicate !== null) {
            $message_key = ((int) ($duplicate['is_active'] ?? 0) === 1)
                ? 'duplicate_active'
                : 'duplicate_inactive';

            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', $message_key),
            ], 422);
        }

        $sql_insert = '
            INSERT INTO ref_person (
                person_type,
                full_name,
                organization_name,
                phone_number,
                remark,
                is_active,
                created_at
            ) VALUES (
                :person_type,
                :full_name,
                :organization_name,
                :phone_number,
                :remark,
                1,
                NOW()
            )
        ';

        $stmt_insert = $database->prepare($sql_insert);
        $stmt_insert->bindValue(':person_type', $person_type, PDO::PARAM_STR);
        $stmt_insert->bindValue(':full_name', $full_name, PDO::PARAM_STR);
        $stmt_insert->bindValue(':organization_name', $organization_name, $organization_name === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':phone_number', $phone_number, $phone_number === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':remark', $remark, $remark === null ? PDO::PARAM_NULL : PDO::PARAM_STR);

        if (!$stmt_insert->execute()) {
            ref_person_error('Ref person create failed', t('ref_person', 'save_failed'), 500);
        }

        $new_id = (int) $database->lastInsertId();
        $new_row = ref_person_load_by_id($database, $new_id);

        Audit::log(
            'PERSON_CREATE',
            'ref_person',
            $new_id,
            t('ref_person', 'audit_create') . ' | actor_id=' . $actor_id . ' | actor_role=' . $actor_role . ' | values=' . json_encode(ref_person_safe_array($new_row), JSON_UNESCAPED_UNICODE)
        );

        ref_person_notify(
            'PERSON_CREATE',
            sprintf(t('ref_person', 'notify_create'), $full_name),
            $actor_id,
            [
                'person_id' => $new_id,
                'full_name' => $full_name,
                'person_type' => $person_type,
            ]
        );

        ref_person_respond([
            'success' => true,
            'message' => t('ref_person', 'create_success'),
            'id' => $new_id,
        ]);
    }

    if ($action === 'update') {
        $id = ref_person_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', 'invalid_id'),
            ], 422);
        }

        $existing = ref_person_load_by_id($database, $id);

        if ($existing === null) {
            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', 'record_not_found'),
            ], 404);
        }

        $normalized_full_name = normalize_compare_key($full_name);
        $duplicate = ref_person_find_duplicate($database, $person_type, $normalized_full_name, $id);

        if ($duplicate !== null) {
            $message_key = ((int) ($duplicate['is_active'] ?? 0) === 1)
                ? 'duplicate_active'
                : 'duplicate_inactive';

            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', $message_key),
            ], 422);
        }

        $sql_update = '
            UPDATE ref_person
            SET
                person_type = :person_type,
                full_name = :full_name,
                organization_name = :organization_name,
                phone_number = :phone_number,
                remark = :remark,
                updated_at = NOW()
            WHERE id = :id
        ';

        $stmt_update = $database->prepare($sql_update);
        $stmt_update->bindValue(':person_type', $person_type, PDO::PARAM_STR);
        $stmt_update->bindValue(':full_name', $full_name, PDO::PARAM_STR);
        $stmt_update->bindValue(':organization_name', $organization_name, $organization_name === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':phone_number', $phone_number, $phone_number === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':remark', $remark, $remark === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':id', $id, PDO::PARAM_INT);

        if (!$stmt_update->execute()) {
            ref_person_error('Ref person update failed: id=' . $id, t('ref_person', 'update_failed'), 500);
        }

        $after = ref_person_load_by_id($database, $id);

        Audit::log(
            'PERSON_UPDATE',
            'ref_person',
            $id,
            t('ref_person', 'audit_update')
            . ' | actor_id=' . $actor_id
            . ' | actor_role=' . $actor_role
            . ' | before=' . json_encode(ref_person_safe_array($existing), JSON_UNESCAPED_UNICODE)
            . ' | after=' . json_encode(ref_person_safe_array($after), JSON_UNESCAPED_UNICODE)
        );

        ref_person_notify(
            'PERSON_UPDATE',
            sprintf(t('ref_person', 'notify_update'), $full_name),
            $actor_id,
            [
                'person_id' => $id,
                'full_name' => $full_name,
                'person_type' => $person_type,
            ]
        );

        ref_person_respond([
            'success' => true,
            'message' => t('ref_person', 'update_success'),
            'id' => $id,
        ]);
    }

    if ($action === 'deactivate') {
        $id = ref_person_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', 'invalid_id'),
            ], 422);
        }

        $existing = ref_person_load_by_id($database, $id);

        if ($existing === null) {
            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', 'record_not_found'),
            ], 404);
        }

        if ((int) $existing['is_active'] === 1) {
            $stmt = $database->prepare(
                'UPDATE ref_person
                 SET is_active = 0,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);

            if (!$stmt->execute()) {
                ref_person_error('Ref person deactivate failed: id=' . $id, t('ref_person', 'deactivate_failed'), 500);
            }
        }

        $after = ref_person_load_by_id($database, $id);

        Audit::log(
            'PERSON_DEACTIVATE',
            'ref_person',
            $id,
            t('ref_person', 'audit_deactivate')
            . ' | actor_id=' . $actor_id
            . ' | actor_role=' . $actor_role
            . ' | before=' . json_encode(ref_person_safe_array($existing), JSON_UNESCAPED_UNICODE)
            . ' | after=' . json_encode(ref_person_safe_array($after), JSON_UNESCAPED_UNICODE)
        );

        ref_person_notify(
            'PERSON_DEACTIVATE',
            sprintf(t('ref_person', 'notify_deactivate'), (string) ($existing['full_name'] ?? '')),
            $actor_id,
            [
                'person_id' => $id,
                'full_name' => (string) ($existing['full_name'] ?? ''),
                'person_type' => (string) ($existing['person_type'] ?? ''),
            ]
        );

        ref_person_respond([
            'success' => true,
            'message' => t('ref_person', 'deactivate_success'),
            'id' => $id,
        ]);
    }

    if ($action === 'activate') {
        $id = ref_person_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', 'invalid_id'),
            ], 422);
        }

        $existing = ref_person_load_by_id($database, $id);

        if ($existing === null) {
            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', 'record_not_found'),
            ], 404);
        }

        $normalized_full_name = normalize_compare_key((string) ($existing['full_name'] ?? ''));
        $active_duplicate = ref_person_find_duplicate(
            $database,
            (string) ($existing['person_type'] ?? ''),
            $normalized_full_name,
            $id,
            1
        );

        if ($active_duplicate !== null) {
            ref_person_respond([
                'success' => false,
                'message' => t('ref_person', 'activate_blocked_duplicate'),
            ], 422);
        }

        if ((int) $existing['is_active'] !== 1) {
            $stmt = $database->prepare(
                'UPDATE ref_person
                 SET is_active = 1,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);

            if (!$stmt->execute()) {
                ref_person_error('Ref person activate failed: id=' . $id, t('ref_person', 'activate_failed'), 500);
            }
        }

        $after = ref_person_load_by_id($database, $id);

        Audit::log(
            'PERSON_ACTIVATE',
            'ref_person',
            $id,
            t('ref_person', 'audit_activate')
            . ' | actor_id=' . $actor_id
            . ' | actor_role=' . $actor_role
            . ' | before=' . json_encode(ref_person_safe_array($existing), JSON_UNESCAPED_UNICODE)
            . ' | after=' . json_encode(ref_person_safe_array($after), JSON_UNESCAPED_UNICODE)
        );

        ref_person_notify(
            'PERSON_ACTIVATE',
            sprintf(t('ref_person', 'notify_activate'), (string) ($existing['full_name'] ?? '')),
            $actor_id,
            [
                'person_id' => $id,
                'full_name' => (string) ($existing['full_name'] ?? ''),
                'person_type' => (string) ($existing['person_type'] ?? ''),
            ]
        );

        ref_person_respond([
            'success' => true,
            'message' => t('ref_person', 'activate_success'),
            'id' => $id,
        ]);
    }

    ref_person_respond([
        'success' => false,
        'message' => t('ref_person', 'invalid_request'),
    ], 400);
} catch (Throwable $exception) {
    ref_person_error('Ref person process exception', t('ref_person', 'invalid_request'), 500, $exception);
}
