<?php
ini_set('display_errors', '0');
ini_set('html_errors', '0');
ob_start();

define('SKIP_INACTIVE_TIMEOUT_ENFORCEMENT', true);
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

function vessel_lookup_respond(array $payload, int $status_code = 200): void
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
        $json = '{"success":false,"data":[]}';
    }

    echo $json;
    exit;
}

function vessel_lookup_error(string $message, int $status_code = 500): void
{
    vessel_lookup_respond([
        'success' => false,
        'message' => $message,
        'data' => []
    ], $status_code);
}

try {
    if (!isset($session) || !$session->is_logged_in() || ($session->role ?? '') !== 'inspector') {
        vessel_lookup_error('Unauthorized', 401);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();

    $input = $_GET;
    if (!empty($_POST)) {
        $input = array_replace_recursive($input, $_POST);
    }

    $action = strtolower(trim((string) ($input['action'] ?? 'search')));

    if ($action === 'licenses') {
        $vessel_master_id = filter_var($input['vessel_master_id'] ?? null, FILTER_VALIDATE_INT);

        if ($vessel_master_id === false || $vessel_master_id === null || $vessel_master_id <= 0) {
            vessel_lookup_respond([
                'success' => true,
                'data' => [
                    'licenses' => []
                ]
            ]);
        }

        VesselLicenseStatusService::syncForVessel($database, (int) $vessel_master_id, 'notification_license_lookup');
        $sql_licenses = "
            SELECT vl.license_no
            FROM vessel_licenses vl
            INNER JOIN vessel_master vm ON vm.id = vl.vessel_id
            WHERE vl.vessel_id = :vessel_id
              AND vl.is_active = 1
              AND vm.is_active = 1
              AND vm.deleted_at IS NULL
            ORDER BY vl.id ASC
        ";
        $stmt_licenses = $database->prepare($sql_licenses);
        $stmt_licenses->execute([
            ':vessel_id' => (int) $vessel_master_id
        ]);

        $rows = $stmt_licenses->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $licenses = [];

        foreach ($rows as $row) {
            $license_no = trim((string) ($row['license_no'] ?? ''));
            if ($license_no !== '') {
                $licenses[] = $license_no;
            }
        }

        vessel_lookup_respond([
            'success' => true,
            'data' => [
                'licenses' => $licenses
            ]
        ]);
    }

    $search_type = strtolower(trim((string) ($input['search_type'] ?? 'name')));
    if ($search_type !== 'registry') {
        $search_type = 'name';
    }

    $q = trim((string) ($input['q'] ?? ''));

    if ($q === '') {
        vessel_lookup_respond([
            'success' => true,
            'data' => []
        ]);
    }

    VesselLicenseStatusService::syncAll($database, 'notification_vessel_lookup');
    $sql_search = "
        SELECT id, vessel_name, registry_id
        FROM vessel_master
        WHERE TRIM(COALESCE(vessel_name, '')) <> ''
          AND deleted_at IS NULL
          AND is_active = 1
    ";

    $params = [];

    if ($search_type === 'name') {
        $sql_search .= "
            AND TRIM(COALESCE(vessel_name, '')) LIKE :q
        ";
        $params[':q'] = '%' . $q . '%';
    } else {
        $sql_search .= "
            AND TRIM(COALESCE(registry_id, '')) LIKE :q
        ";
        $params[':q'] = '%' . $q . '%';
    }

    $sql_search .= "
        ORDER BY vessel_name ASC
        LIMIT 20
    ";

    $stmt_search = $database->prepare($sql_search);
    $stmt_search->execute($params);
    $rows = $stmt_search->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $data = [];
    foreach ($rows as $row) {
        $data[] = [
            'id' => (int) ($row['id'] ?? 0),
            'vessel_name' => trim((string) ($row['vessel_name'] ?? '')),
            'registry_id' => trim((string) ($row['registry_id'] ?? '')),
        ];
    }

    vessel_lookup_respond([
        'success' => true,
        'data' => $data
    ]);
} catch (Throwable $exception) {
    error_log('[NOTIFICATION_VESSEL_LOOKUP] ' . $exception->getMessage());
    vessel_lookup_error('Lookup failed', 500);
}
