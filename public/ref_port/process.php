<?php

ini_set('display_errors', '0');
ini_set('html_errors', '0');
ob_start();

define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';
require_once ROOT_PATH . '/private/helpers/ref_port_license.php';

header('Content-Type: application/json; charset=utf-8');

function ref_port_respond(array $payload, int $status_code = 200): void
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
        error_log('[REF_PORT_PROCESS_JSON] ' . json_last_error_msg());
        $json = '{"success":false,"message":"Unexpected JSON error."}';
    }

    echo $json;
    exit;
}

function ref_port_error(string $log_message, string $user_message, int $status_code = 400, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    ref_port_respond([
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
    return ref_port_license_key($value);
}

function normalize_nullable_text($value): ?string
{
    $normalized = normalize_text($value);

    return $normalized === '' ? null : $normalized;
}

function ref_port_validate_id($value): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);

    if ($id === false || $id === null || $id <= 0) {
        return 0;
    }

    return (int) $id;
}

function ref_port_load_by_id(PDO $database, int $id): ?array
{
    $stmt = $database->prepare(
        'SELECT id, port_name_th, port_name_en, license_no, pipo_center, operator_name, phone_number,
                address_no, village_no, subdistrict, district, province, postal_code, port_activity_type,
                is_active, created_at, updated_at
         FROM ref_port
         WHERE id = :id
         LIMIT 1'
    );

    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}

function ref_port_fetch_candidates(PDO $database, ?int $exclude_id = null, ?int $active_filter = null, bool $for_update = false): array
{
    $sql = 'SELECT id, port_name_th, license_no, is_active
            FROM ref_port
            WHERE 1=1';

    if ($exclude_id !== null) {
        $sql .= ' AND id <> :exclude_id';
    }

    if ($active_filter !== null) {
        $sql .= ' AND is_active = :is_active';
    }

    if ($for_update) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $database->prepare($sql);

    if ($exclude_id !== null) {
        $stmt->bindValue(':exclude_id', $exclude_id, PDO::PARAM_INT);
    }

    if ($active_filter !== null) {
        $stmt->bindValue(':is_active', $active_filter, PDO::PARAM_INT);
    }

    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

function ref_port_find_duplicate(PDO $database, string $license_no, string $port_name_th, ?int $exclude_id = null, ?int $active_filter = null, bool $for_update = false): ?array
{
    $normalized_license = normalize_compare_key($license_no);
    $normalized_name = normalize_compare_key($port_name_th);

    $rows = ref_port_fetch_candidates($database, $exclude_id, $active_filter, $for_update);

    foreach ($rows as $row) {
        $row_license = normalize_compare_key((string) ($row['license_no'] ?? ''));
        $row_name = normalize_compare_key((string) ($row['port_name_th'] ?? ''));

        if ($normalized_license !== '' && $row_license !== '' && $row_license === $normalized_license) {
            return $row;
        }

        if ($normalized_license === '' && $row_name === $normalized_name) {
            return $row;
        }
    }

    return null;
}

function ref_port_safe_array(?array $row): array
{
    if ($row === null) {
        return [];
    }

    return [
        'id' => (int) ($row['id'] ?? 0),
        'port_name_th' => (string) ($row['port_name_th'] ?? ''),
        'port_name_en' => $row['port_name_en'] !== null ? (string) $row['port_name_en'] : null,
        'license_no' => $row['license_no'] !== null ? (string) $row['license_no'] : null,
        'pipo_center' => $row['pipo_center'] !== null ? (string) $row['pipo_center'] : null,
        'operator_name' => $row['operator_name'] !== null ? (string) $row['operator_name'] : null,
        'phone_number' => $row['phone_number'] !== null ? (string) $row['phone_number'] : null,
        'address_no' => $row['address_no'] !== null ? (string) $row['address_no'] : null,
        'village_no' => $row['village_no'] !== null ? (string) $row['village_no'] : null,
        'subdistrict' => $row['subdistrict'] !== null ? (string) $row['subdistrict'] : null,
        'district' => $row['district'] !== null ? (string) $row['district'] : null,
        'province' => $row['province'] !== null ? (string) $row['province'] : null,
        'postal_code' => $row['postal_code'] !== null ? (string) $row['postal_code'] : null,
        'port_activity_type' => $row['port_activity_type'] !== null ? (string) $row['port_activity_type'] : null,
        'is_active' => (int) ($row['is_active'] ?? 0),
        'created_at' => (string) ($row['created_at'] ?? ''),
        'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
    ];
}

function ref_port_notify(string $event_code, string $message, int $actor_id, array $context): void
{
    NotificationService::dispatch($event_code, [
        'actor_id' => $actor_id,
        'message' => $message,
        'port_id' => $context['port_id'] ?? null,
        'port_name_th' => $context['port_name_th'] ?? null,
        'license_no' => $context['license_no'] ?? null,
    ]);
}

if (!is_post_request()) {
    ref_port_respond([
        'success' => false,
        'message' => t('ref_port', 'invalid_request'),
    ], 405);
}

if (!isset($session) || !$session->is_logged_in() || !in_array((string) ($session->role ?? ''), ['superuser', 'admin'], true)) {
    ref_port_respond([
        'success' => false,
        'message' => t('common', 'unauthorized'),
    ], 401);
}

if (!csrf_verify()) {
    ref_port_respond([
        'success' => false,
        'message' => t('ref_port', 'invalid_csrf'),
    ], 419);
}

$action = strtolower(trim((string) ($_POST['action'] ?? '')));
$actor_id = (int) ($session->get_user_id() ?? 0);
$actor_role = (string) ($session->role ?? '');

$port_name_th = normalize_text($_POST['port_name_th'] ?? '');
$port_name_en = normalize_nullable_text($_POST['port_name_en'] ?? null);
$license_no = normalize_nullable_text($_POST['license_no'] ?? null);
$pipo_center = normalize_nullable_text($_POST['pipo_center'] ?? null);
$operator_name = normalize_nullable_text($_POST['operator_name'] ?? null);
$phone_number = normalize_nullable_text($_POST['phone_number'] ?? null);
$address_no = normalize_nullable_text($_POST['address_no'] ?? null);
$village_no = normalize_nullable_text($_POST['village_no'] ?? null);
$subdistrict = normalize_nullable_text($_POST['subdistrict'] ?? null);
$district = normalize_nullable_text($_POST['district'] ?? null);
$province = normalize_nullable_text($_POST['province'] ?? null);
$postal_code = normalize_nullable_text($_POST['postal_code'] ?? null);
$port_activity_type = normalize_nullable_text($_POST['port_activity_type'] ?? null);

if ($action === 'create') {
    ref_port_respond(['success' => false, 'message' => t('ref_port', 'invalid_request')], 422);
}

if (in_array($action, ['create_from_source', 'update'], true)) {
    if ($port_name_th === '') {
        ref_port_respond([
            'success' => false,
            'message' => t('ref_port', 'port_name_th_required'),
        ], 422);
    }
}

$database = Database::connect();

try {
    if ($action === 'fetch_source' || $action === 'create_from_source') {
        if ($actor_role !== 'admin') {
            ref_port_respond(['success' => false, 'message' => t('common', 'unauthorized')], 403);
        }

        $source_id = (string) ($_POST['source_id'] ?? '');
        if (!ctype_digit($source_id) || trim($source_id, '0') === '') {
            ref_port_respond(['success' => false, 'message' => t('ref_port', 'invalid_id')], 422);
        }
        $repository = PortAuditPortRepository::connect();
        $source = $action === 'fetch_source'
            ? $repository->findForImportById($source_id)
            : $repository->findById($source_id);
        if ($source === null) {
            ref_port_respond(['success' => false, 'message' => t('ref_port', 'record_not_found')], 404);
        }
        if (!ref_port_source_is_eligible($source['province_id'], $source['usedat'])) {
            ref_port_respond(['success' => false, 'message' => t('ref_port', 'source_not_eligible')], 422);
        }
        $source_license = normalize_nullable_text($source['license_no'] ?? null);
        if ($source_license === null || mb_strlen($source_license, 'UTF-8') > 100) {
            ref_port_respond(['success' => false, 'message' => t('ref_port', 'source_license_invalid')], 422);
        }
        if ($action === 'create_from_source' && $license_no !== $source_license) {
            ref_port_respond(['success' => false, 'message' => t('ref_port', 'source_license_changed')], 409);
        }
        try {
            $elicense_matches = ElicensePortRepository::connect()->findForImportByLicenseNo((string) $source['license_no']);
        } catch (RuntimeException $exception) {
            error_log('Ref port e-License lookup failed.');
            ref_port_respond(['success' => false, 'message' => t('ref_port', 'elicense_unavailable')], 503);
        }
        if (count($elicense_matches) === 0) {
            ref_port_respond(['success' => false, 'message' => t('ref_port', 'elicense_not_found')], 422);
        }
        if (count($elicense_matches) > 1) {
            ref_port_respond(['success' => false, 'message' => t('ref_port', 'elicense_duplicate')], 422);
        }
        if ($action === 'fetch_source') {
            $elicense = $elicense_matches[0];
            $warnings = [];
            foreach (['province_name', 'district_name'] as $field) {
                if (normalize_text($source[$field] ?? '') !== ''
                    && normalize_text($elicense[$field] ?? '') !== ''
                    && normalize_compare_key($source[$field]) !== normalize_compare_key($elicense[$field])) {
                    $warnings[] = t('ref_port', 'elicense_location_conflict');
                    break;
                }
            }
            foreach (['province_name', 'district_name', 'subdistrict_name'] as $field) {
                if (normalize_text($elicense[$field] ?? '') === '') {
                    $warnings[] = t('ref_port', 'elicense_location_incomplete');
                    break;
                }
            }
            ref_port_respond([
                'success' => true,
                'warnings' => $warnings,
                'data' => [
                    'port_name_th' => (string) ($source['name'] ?? ''),
                    'license_no' => $source_license,
                    'province' => $elicense['province_name'],
                    'district' => $elicense['district_name'],
                    'subdistrict' => $elicense['subdistrict_name'],
                    'village_no' => $elicense['port_moo'],
                    'postal_code' => $elicense['port_zip'],
                    'pipo_center' => $source['pipo_center_name'],
                    'port_activity_type' => $source['port_type_name'],
                ],
            ]);
        }
        $license_no = $source_license;
    }

    if ($action === 'fetch') {
        $id = ref_port_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', 'invalid_id'),
            ], 422);
        }

        $row = ref_port_load_by_id($database, $id);

        if ($row === null) {
            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', 'record_not_found'),
            ], 404);
        }

        ref_port_respond([
            'success' => true,
            'data' => ref_port_safe_array($row),
        ]);
    }

    if ($action === 'create_from_source') {
        $database->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $database->beginTransaction();
        $duplicate = ref_port_find_duplicate($database, (string) ($license_no ?? ''), $port_name_th, null, null, true);

        if ($duplicate !== null) {
            if ($database->inTransaction()) {
                $database->rollBack();
            }
            $message_key = ((int) ($duplicate['is_active'] ?? 0) === 1)
                ? 'duplicate_active'
                : 'duplicate_inactive';

            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', $message_key),
            ], 422);
        }

        $sql_insert = '
            INSERT INTO ref_port (
                port_name_th,
                port_name_en,
                license_no,
                pipo_center,
                operator_name,
                phone_number,
                address_no,
                village_no,
                subdistrict,
                district,
                province,
                postal_code,
                port_activity_type,
                is_active,
                created_at
            ) VALUES (
                :port_name_th,
                :port_name_en,
                :license_no,
                :pipo_center,
                :operator_name,
                :phone_number,
                :address_no,
                :village_no,
                :subdistrict,
                :district,
                :province,
                :postal_code,
                :port_activity_type,
                1,
                NOW()
            )
        ';

        $stmt_insert = $database->prepare($sql_insert);
        $stmt_insert->bindValue(':port_name_th', $port_name_th, PDO::PARAM_STR);
        $stmt_insert->bindValue(':port_name_en', $port_name_en, $port_name_en === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':license_no', $license_no, $license_no === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':pipo_center', $pipo_center, $pipo_center === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':operator_name', $operator_name, $operator_name === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':phone_number', $phone_number, $phone_number === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':address_no', $address_no, $address_no === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':village_no', $village_no, $village_no === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':subdistrict', $subdistrict, $subdistrict === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':district', $district, $district === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':province', $province, $province === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':postal_code', $postal_code, $postal_code === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_insert->bindValue(':port_activity_type', $port_activity_type, $port_activity_type === null ? PDO::PARAM_NULL : PDO::PARAM_STR);

        if (!$stmt_insert->execute()) {
            ref_port_error('Ref port create failed', t('ref_port', 'save_failed'), 500);
        }

        $new_id = (int) $database->lastInsertId();
        $new_row = ref_port_load_by_id($database, $new_id);

        if (!Audit::log(
            'REF_PORT_CREATE',
            'ref_port',
            $new_id,
            t('ref_port', 'audit_create') . ' | actor_id=' . $actor_id . ' | actor_role=' . $actor_role . ' | values=' . json_encode(ref_port_safe_array($new_row), JSON_UNESCAPED_UNICODE)
        )) {
            throw new RuntimeException('Ref port create audit failed.');
        }

        ref_port_notify(
            'REF_PORT_CREATE',
            sprintf(t('ref_port', 'notify_create'), $port_name_th),
            $actor_id,
            [
                'port_id' => $new_id,
                'port_name_th' => $port_name_th,
                'license_no' => $license_no,
            ]
        );

        $database->commit();

        ref_port_respond([
            'success' => true,
            'message' => t('ref_port', 'create_success'),
            'id' => $new_id,
        ]);
    }

    if ($action === 'update') {
        $id = ref_port_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', 'invalid_id'),
            ], 422);
        }

        $existing = ref_port_load_by_id($database, $id);

        if ($existing === null) {
            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', 'record_not_found'),
            ], 404);
        }

        $duplicate = ref_port_find_duplicate($database, (string) ($license_no ?? ''), $port_name_th, $id);

        if ($duplicate !== null) {
            $message_key = ((int) ($duplicate['is_active'] ?? 0) === 1)
                ? 'duplicate_active'
                : 'duplicate_inactive';

            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', $message_key),
            ], 422);
        }

        $sql_update = '
            UPDATE ref_port
            SET
                port_name_th = :port_name_th,
                port_name_en = :port_name_en,
                license_no = :license_no,
                pipo_center = :pipo_center,
                operator_name = :operator_name,
                phone_number = :phone_number,
                address_no = :address_no,
                village_no = :village_no,
                subdistrict = :subdistrict,
                district = :district,
                province = :province,
                postal_code = :postal_code,
                port_activity_type = :port_activity_type,
                updated_at = NOW()
            WHERE id = :id
        ';

        $stmt_update = $database->prepare($sql_update);
        $stmt_update->bindValue(':port_name_th', $port_name_th, PDO::PARAM_STR);
        $stmt_update->bindValue(':port_name_en', $port_name_en, $port_name_en === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':license_no', $license_no, $license_no === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':pipo_center', $pipo_center, $pipo_center === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':operator_name', $operator_name, $operator_name === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':phone_number', $phone_number, $phone_number === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':address_no', $address_no, $address_no === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':village_no', $village_no, $village_no === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':subdistrict', $subdistrict, $subdistrict === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':district', $district, $district === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':province', $province, $province === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':postal_code', $postal_code, $postal_code === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':port_activity_type', $port_activity_type, $port_activity_type === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt_update->bindValue(':id', $id, PDO::PARAM_INT);

        if (!$stmt_update->execute()) {
            ref_port_error('Ref port update failed: id=' . $id, t('ref_port', 'update_failed'), 500);
        }

        $after = ref_port_load_by_id($database, $id);

        Audit::log(
            'REF_PORT_UPDATE',
            'ref_port',
            $id,
            t('ref_port', 'audit_update')
            . ' | actor_id=' . $actor_id
            . ' | actor_role=' . $actor_role
            . ' | before=' . json_encode(ref_port_safe_array($existing), JSON_UNESCAPED_UNICODE)
            . ' | after=' . json_encode(ref_port_safe_array($after), JSON_UNESCAPED_UNICODE)
        );

        ref_port_notify(
            'REF_PORT_UPDATE',
            sprintf(t('ref_port', 'notify_update'), $port_name_th),
            $actor_id,
            [
                'port_id' => $id,
                'port_name_th' => $port_name_th,
                'license_no' => $license_no,
            ]
        );

        ref_port_respond([
            'success' => true,
            'message' => t('ref_port', 'update_success'),
            'id' => $id,
        ]);
    }

    if ($action === 'deactivate') {
        $id = ref_port_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', 'invalid_id'),
            ], 422);
        }

        $existing = ref_port_load_by_id($database, $id);

        if ($existing === null) {
            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', 'record_not_found'),
            ], 404);
        }

        if ((int) $existing['is_active'] === 1) {
            $stmt = $database->prepare(
                'UPDATE ref_port
                 SET is_active = 0,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);

            if (!$stmt->execute()) {
                ref_port_error('Ref port deactivate failed: id=' . $id, t('ref_port', 'deactivate_failed'), 500);
            }
        }

        $after = ref_port_load_by_id($database, $id);

        Audit::log(
            'REF_PORT_DEACTIVATE',
            'ref_port',
            $id,
            t('ref_port', 'audit_deactivate')
            . ' | actor_id=' . $actor_id
            . ' | actor_role=' . $actor_role
            . ' | before=' . json_encode(ref_port_safe_array($existing), JSON_UNESCAPED_UNICODE)
            . ' | after=' . json_encode(ref_port_safe_array($after), JSON_UNESCAPED_UNICODE)
        );

        ref_port_notify(
            'REF_PORT_DEACTIVATE',
            sprintf(t('ref_port', 'notify_deactivate'), (string) ($existing['port_name_th'] ?? '')),
            $actor_id,
            [
                'port_id' => $id,
                'port_name_th' => (string) ($existing['port_name_th'] ?? ''),
                'license_no' => (string) ($existing['license_no'] ?? ''),
            ]
        );

        ref_port_respond([
            'success' => true,
            'message' => t('ref_port', 'deactivate_success'),
            'id' => $id,
        ]);
    }

    if ($action === 'reactivate') {
        $id = ref_port_validate_id($_POST['id'] ?? null);

        if ($id <= 0) {
            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', 'invalid_id'),
            ], 422);
        }

        $existing = ref_port_load_by_id($database, $id);

        if ($existing === null) {
            ref_port_respond([
                'success' => false,
                'message' => t('ref_port', 'record_not_found'),
            ], 404);
        }

        if ((int) $existing['is_active'] === 0) {
            $duplicate_active = ref_port_find_duplicate(
                $database,
                (string) ($existing['license_no'] ?? ''),
                (string) ($existing['port_name_th'] ?? ''),
                $id,
                1
            );

            if ($duplicate_active !== null) {
                ref_port_respond([
                    'success' => false,
                    'message' => t('ref_port', 'reactivate_blocked_duplicate'),
                ], 422);
            }

            $stmt = $database->prepare(
                'UPDATE ref_port
                 SET is_active = 1,
                     updated_at = NOW()
                 WHERE id = :id'
            );
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);

            if (!$stmt->execute()) {
                ref_port_error('Ref port reactivate failed: id=' . $id, t('ref_port', 'reactivate_failed'), 500);
            }
        }

        $after = ref_port_load_by_id($database, $id);

        Audit::log(
            'REF_PORT_REACTIVATE',
            'ref_port',
            $id,
            t('ref_port', 'audit_reactivate')
            . ' | actor_id=' . $actor_id
            . ' | actor_role=' . $actor_role
            . ' | before=' . json_encode(ref_port_safe_array($existing), JSON_UNESCAPED_UNICODE)
            . ' | after=' . json_encode(ref_port_safe_array($after), JSON_UNESCAPED_UNICODE)
        );

        ref_port_notify(
            'REF_PORT_REACTIVATE',
            sprintf(t('ref_port', 'notify_reactivate'), (string) ($existing['port_name_th'] ?? '')),
            $actor_id,
            [
                'port_id' => $id,
                'port_name_th' => (string) ($existing['port_name_th'] ?? ''),
                'license_no' => (string) ($existing['license_no'] ?? ''),
            ]
        );

        ref_port_respond([
            'success' => true,
            'message' => t('ref_port', 'reactivate_success'),
            'id' => $id,
        ]);
    }

    ref_port_respond([
        'success' => false,
        'message' => t('ref_port', 'invalid_request'),
    ], 422);
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    ref_port_error('Ref port process exception', t('ref_port', 'invalid_request'), 500, $exception);
}
