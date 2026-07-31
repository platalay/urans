<?php

ini_set('display_errors', '0');
ini_set('html_errors', '0');
ob_start();

define('SKIP_INACTIVE_TIMEOUT_ENFORCEMENT', true);
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

$input = $_POST;
if (empty($input)) {
    $input = $_GET;
}

$draw = (int) ($input['draw'] ?? 0);

function ref_port_datatable_respond(array $payload, int $status_code = 200): void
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
        error_log('[REF_PORT_DATATABLE_JSON] ' . json_last_error_msg());
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load port data."}';
    }

    echo $json;
    exit;
}

function ref_port_datatable_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    ref_port_datatable_respond([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => t('ref_port', 'load_failed'),
    ], $status_code);
}

function normalize_text($value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/u', ' ', $value);

    return $value ?? '';
}

function ref_port_status_badge(int $is_active): string
{
    if ($is_active === 1) {
        return '<span class="badge badge-success">' . h(t('ref_port', 'active')) . '</span>';
    }

    return '<span class="badge badge-secondary">' . h(t('ref_port', 'inactive')) . '</span>';
}

function ref_port_actions(array $row): string
{
    $id = (int) ($row['id'] ?? 0);
    $is_active = (int) ($row['is_active'] ?? 0) === 1;

    $toggle_action = $is_active ? 'deactivate' : 'reactivate';
    $toggle_label = $is_active ? t('ref_port', 'deactivate') : t('ref_port', 'reactivate');
    $toggle_class = $is_active ? 'text-danger' : 'text-success';
    $toggle_icon = $is_active ? 'fa-ban' : 'fa-check-circle';

    return '
        <div class="d-flex flex-wrap align-items-center">
            <a href="#"
               class="js-open-view-port-modal text-info mr-2"
               data-id="' . h((string) $id) . '"
               title="' . h(t('ref_port', 'view_port')) . '">
                <i class="fas fa-eye fa-fw"></i>
            </a>

            <a href="#"
               class="js-open-edit-port-modal text-warning mr-2"
               data-id="' . h((string) $id) . '"
               title="' . h(t('ref_port', 'edit_port')) . '">
                <i class="fas fa-edit fa-fw"></i>
            </a>

            <a href="#"
               class="js-toggle-port-status ' . $toggle_class . '"
               data-id="' . h((string) $id) . '"
               data-action="' . h($toggle_action) . '"
               title="' . h($toggle_label) . '">
                <i class="fas ' . $toggle_icon . ' fa-fw"></i>
            </a>
        </div>
    ';
}

try {
    if (!isset($session) || !$session->is_logged_in() || !in_array((string) ($session->role ?? ''), ['superuser', 'admin'], true)) {
        ref_port_datatable_error($draw, 'Ref port datatable unauthorized access', 401);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();

    $start = (int) ($input['start'] ?? 0);
    $length = (int) ($input['length'] ?? 25);
    $search_value = normalize_text((string) ($input['search']['value'] ?? ''));
    $is_active_filter = trim((string) ($input['is_active'] ?? ''));
    $province_filter = normalize_text((string) ($input['province'] ?? ''));
    $activity_filter = normalize_text((string) ($input['port_activity_type'] ?? ''));

    if ($start < 0) {
        $start = 0;
    }

    if ($length < 1) {
        $length = 25;
    }

    if ($length > 100) {
        $length = 100;
    }

    if ($is_active_filter !== '0' && $is_active_filter !== '1') {
        $is_active_filter = '';
    }

    $orderable_columns = [
        0 => 'id',
        1 => 'port_name_th',
        2 => 'license_no',
        3 => 'operator_name',
        4 => 'province',
        5 => 'port_activity_type',
        6 => 'is_active',
        7 => 'updated_at',
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? 1);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'ASC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'ASC';
    }

    $order_column = $orderable_columns[$order_column_index] ?? 'port_name_th';

    $where = [];
    $params = [];

    if ($is_active_filter !== '') {
        $where[] = 'is_active = :is_active';
        $params[':is_active'] = (int) $is_active_filter;
    }

    if ($province_filter !== '') {
        $where[] = 'LOWER(TRIM(COALESCE(province, ""))) = :province_filter';
        $params[':province_filter'] = mb_strtolower($province_filter, 'UTF-8');
    }

    if ($activity_filter !== '') {
        $where[] = 'LOWER(TRIM(COALESCE(port_activity_type, ""))) = :activity_filter';
        $params[':activity_filter'] = mb_strtolower($activity_filter, 'UTF-8');
    }

    if ($search_value !== '') {
        $where[] = '(
            COALESCE(port_name_th, "") LIKE :search_port_name_th
            OR COALESCE(port_name_en, "") LIKE :search_port_name_en
            OR COALESCE(license_no, "") LIKE :search_license_no
            OR COALESCE(pipo_center, "") LIKE :search_pipo_center
            OR COALESCE(operator_name, "") LIKE :search_operator_name
            OR COALESCE(phone_number, "") LIKE :search_phone_number
            OR COALESCE(province, "") LIKE :search_province
            OR COALESCE(port_activity_type, "") LIKE :search_activity
        )';

        $search_param = '%' . $search_value . '%';

        $params[':search_port_name_th'] = $search_param;
        $params[':search_port_name_en'] = $search_param;
        $params[':search_license_no'] = $search_param;
        $params[':search_pipo_center'] = $search_param;
        $params[':search_operator_name'] = $search_param;
        $params[':search_phone_number'] = $search_param;
        $params[':search_province'] = $search_param;
        $params[':search_activity'] = $search_param;
    }

    $where_sql = '';
    if (!empty($where)) {
        $where_sql = ' WHERE ' . implode(' AND ', $where);
    }

    $stmt_total = $database->prepare('SELECT COUNT(*) FROM ref_port');
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    $stmt_filtered = $database->prepare('SELECT COUNT(*) FROM ref_port' . $where_sql);
    foreach ($params as $name => $value) {
        $stmt_filtered->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt_filtered->execute();
    $records_filtered = (int) $stmt_filtered->fetchColumn();

    $order_sql = '';
    if ($order_column === 'port_name_th') {
        $order_sql = ' ORDER BY port_name_th ' . $order_direction . ', id ASC';
    } else {
        $order_sql = ' ORDER BY ' . $order_column . ' ' . $order_direction . ', id ASC';
    }

    $sql_data = '
        SELECT
            id,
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
            created_at,
            updated_at
        FROM ref_port'
        . $where_sql
        . $order_sql
        . ' LIMIT :length OFFSET :start';

    $stmt_data = $database->prepare($sql_data);

    foreach ($params as $name => $value) {
        $stmt_data->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }

    $stmt_data->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt_data->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt_data->execute();

    $rows = $stmt_data->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $data = [];

    foreach ($rows as $row) {
        $updated_at = trim((string) ($row['updated_at'] ?? ''));

        if ($updated_at === '') {
            $updated_at = (string) ($row['created_at'] ?? '-');
        }

        $data[] = [
            'id' => (int) ($row['id'] ?? 0),
            'port_name_th' => h((string) ($row['port_name_th'] ?? '')),
            'license_no' => h((string) (($row['license_no'] ?? '') !== '' ? $row['license_no'] : '-')),
            'operator_name' => h((string) (($row['operator_name'] ?? '') !== '' ? $row['operator_name'] : '-')),
            'province' => h((string) (($row['province'] ?? '') !== '' ? $row['province'] : '-')),
            'port_activity_type' => h((string) (($row['port_activity_type'] ?? '') !== '' ? $row['port_activity_type'] : '-')),
            'status' => ref_port_status_badge((int) ($row['is_active'] ?? 0)),
            'updated_at' => h($updated_at),
            'actions' => ref_port_actions($row),
        ];
    }

    ref_port_datatable_respond([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data,
    ]);
} catch (Throwable $exception) {
    ref_port_datatable_error($draw, 'Ref port datatable query failed', 500, $exception);
}
