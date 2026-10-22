<?php
ini_set('display_errors', '0');
ini_set('html_errors', '0');
ob_start();

define('SKIP_INACTIVE_TIMEOUT_ENFORCEMENT', true);
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

$input = $_POST;

if (empty($input)) {
    $input = $_GET;
}

$draw = (int) ($input['draw'] ?? 0);

function respond_port_calls(array $payload, int $status_code = 200): void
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
        error_log('[PPS_PORT_CALLS_JSON] ' . json_last_error_msg());
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load PPS data."}';
    }

    echo $json;
    exit;
}

function respond_port_calls_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    respond_port_calls([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => 'Unable to load PPS data.'
    ], $status_code);
}

function pps_is_valid_date(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $date = DateTime::createFromFormat('Y-m-d', $value);

    return $date instanceof DateTime && $date->format('Y-m-d') === $value;
}

function pps_build_port_call_where(array $input): array
{
    $where = [];
    $params = [];

    $search = trim((string) ($input['search']['value'] ?? ''));

    if ($search !== '') {
        $search_like = '%' . $search . '%';

        $where[] = '(
            pc.vessel_name LIKE :search_vessel_name
            OR pc.vessel_registration_no LIKE :search_registration_no
            OR pc.noti_no LIKE :search_noti_no
            OR pc.pir_no LIKE :search_pir_no
            OR pc.inspection_office LIKE :search_inspection_office
            OR pc.psm_port LIKE :search_psm_port
            OR pc.post_inspection_port LIKE :search_post_inspection_port
            OR pc.vessel_flag LIKE :search_vessel_flag
        )';

        $params[':search_vessel_name'] = $search_like;
        $params[':search_registration_no'] = $search_like;
        $params[':search_noti_no'] = $search_like;
        $params[':search_pir_no'] = $search_like;
        $params[':search_inspection_office'] = $search_like;
        $params[':search_psm_port'] = $search_like;
        $params[':search_post_inspection_port'] = $search_like;
        $params[':search_vessel_flag'] = $search_like;
    }

    $eta_from = trim((string) ($input['eta_from'] ?? ''));
    if ($eta_from !== '' && pps_is_valid_date($eta_from)) {
        $where[] = 'DATE(pc.eta_at) >= :eta_from';
        $params[':eta_from'] = $eta_from;
    }

    $eta_to = trim((string) ($input['eta_to'] ?? ''));
    if ($eta_to !== '' && pps_is_valid_date($eta_to)) {
        $where[] = 'DATE(pc.eta_at) <= :eta_to';
        $params[':eta_to'] = $eta_to;
    }

    $inspection_office = trim((string) ($input['inspection_office'] ?? ''));
    if ($inspection_office !== '') {
        $where[] = 'pc.inspection_office = :inspection_office';
        $params[':inspection_office'] = $inspection_office;
    }

    $vessel_flag = trim((string) ($input['vessel_flag'] ?? ''));
    if ($vessel_flag !== '') {
        $where[] = 'pc.vessel_flag = :vessel_flag';
        $params[':vessel_flag'] = $vessel_flag;
    }

    $has_cargo = trim((string) ($input['has_cargo'] ?? ''));
    if ($has_cargo === '1' || $has_cargo === '0') {
        $where[] = 'pc.has_cargo = :has_cargo';
        $params[':has_cargo'] = (int) $has_cargo;
    }

    $will_unload = trim((string) ($input['will_unload'] ?? ''));
    if ($will_unload === '1' || $will_unload === '0') {
        $where[] = 'pc.will_unload = :will_unload';
        $params[':will_unload'] = (int) $will_unload;
    }

    $where_sql = '';

    if (!empty($where)) {
        $where_sql = 'WHERE ' . implode(' AND ', $where);
    }

    return [$where_sql, $params];
}

function pps_render_badge_bool($value, string $true_label, string $false_label): string
{
    if ($value === null || $value === '') {
        return '<span class="badge badge-secondary">' . h(t('pps', 'not_specified')) . '</span>';
    }

    if ((string) $value === '1') {
        return '<span class="badge badge-success">' . h($true_label) . '</span>';
    }

    if ((string) $value === '0') {
        return '<span class="badge badge-danger">' . h($false_label) . '</span>';
    }

    return '<span class="badge badge-secondary">' . h(t('pps', 'not_specified')) . '</span>';
}

function pps_render_text_cell($value, int $max_length = 0): string
{
    if ($value === null || trim((string) $value) === '') {
        return '-';
    }

    $text = (string) $value;

    if ($max_length > 0 && mb_strlen($text) > $max_length) {
        $short = mb_substr($text, 0, $max_length - 1) . '...';

        return '<span title="' . h($text) . '">' . h($short) . '</span>';
    }

    return h($text);
}

function pps_render_number($value, int $decimals = 0): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    return number_format((float) $value, $decimals);
}

function pps_render_quantity($value): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    $number = (float) $value;
    $decimals = (fmod($number, 1.0) === 0.0) ? 0 : 2;

    return number_format($number, $decimals);
}

function pps_bind_params(PDOStatement $stmt, array $params): void
{
    foreach ($params as $key => $value) {
        if (is_int($value)) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }
}

try {
    if (!isset($session) || !$session->is_logged_in() || !in_array(($session->role ?? ''), ['superuser', 'admin'], true)) {
        respond_port_calls_error($draw, 'PPS port calls data endpoint unauthorized access', 401);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();

    $start = (int) ($input['start'] ?? 0);
    $length = (int) ($input['length'] ?? 25);

    if ($start < 0) {
        $start = 0;
    }

    if ($length < 1) {
        $length = 25;
    }

    if ($length > 100) {
        $length = 100;
    }

    [$where_sql, $where_params] = pps_build_port_call_where($input);

    $orderable_columns = [
        0 => 'pc.id',
        1 => 'pc.eta_at',
        2 => 'pc.vessel_name',
        3 => 'pc.vessel_registration_no',
        4 => 'pc.vessel_flag',
        5 => 'pc.noti_no',
        6 => 'pc.pir_no',
        7 => 'pc.inspection_office',
        8 => 'pc.psm_port',
        9 => 'pc.post_inspection_port',
        10 => 'pc.berth_date',
        11 => 'pc.departure_date',
        12 => 'pc.has_cargo',
        13 => 'pc.will_unload',
        14 => 'COALESCE(ci.item_count, 0)',
        15 => 'COALESCE(ci.total_quantity_kg, 0)',
        16 => 'COALESCE(ci.total_value_amount, 0)'
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? -1);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'DESC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'DESC';
    }

    $order_sql = 'pc.eta_at DESC, pc.id DESC';

    if (array_key_exists($order_column_index, $orderable_columns)) {
        $order_sql = $orderable_columns[$order_column_index] . ' ' . $order_direction . ', pc.id DESC';
    }

    $sql_total = 'SELECT COUNT(*) FROM pps_port_calls pc';
    $stmt_total = $database->prepare($sql_total);
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    if ($where_sql === '') {
        $records_filtered = $records_total;
    } else {
        $sql_filtered = "
            SELECT COUNT(*)
            FROM pps_port_calls pc
            {$where_sql}
        ";

        $stmt_filtered = $database->prepare($sql_filtered);
        pps_bind_params($stmt_filtered, $where_params);
        $stmt_filtered->execute();
        $records_filtered = (int) $stmt_filtered->fetchColumn();
    }

    $sql_data = "
        SELECT
            pc.id,
            pc.eta_at,
            pc.vessel_name,
            pc.vessel_registration_no,
            pc.vessel_flag,
            pc.noti_no,
            pc.pir_no,
            pc.inspection_office,
            pc.psm_port,
            pc.post_inspection_port,
            pc.berth_date,
            pc.departure_date,
            pc.has_cargo,
            pc.will_unload,
            COALESCE(ci.item_count, 0) AS item_count,
            COALESCE(ci.total_quantity_kg, 0) AS total_quantity_kg,
            COALESCE(ci.total_value_amount, 0) AS total_value_amount
        FROM pps_port_calls pc
        LEFT JOIN (
            SELECT
                port_call_id,
                COUNT(*) AS item_count,
                COALESCE(SUM(quantity_kg), 0) AS total_quantity_kg,
                COALESCE(SUM(value_amount), 0) AS total_value_amount
            FROM pps_catch_items
            GROUP BY port_call_id
        ) ci
            ON ci.port_call_id = pc.id
        {$where_sql}
        ORDER BY {$order_sql}
        LIMIT :start, :length
    ";

    $stmt_data = $database->prepare($sql_data);
    pps_bind_params($stmt_data, $where_params);
    $stmt_data->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt_data->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt_data->execute();

    $rows = $stmt_data->fetchAll(PDO::FETCH_ASSOC);

    $data = [];
    $sequence = $start + 1;

    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);

        $data[] = [
            'sequence' => $sequence,
            'eta_at' => pps_render_text_cell($row['eta_at'] ?? null),
            'vessel_name' => pps_render_text_cell($row['vessel_name'] ?? null, 45),
            'vessel_registration_no' => pps_render_text_cell($row['vessel_registration_no'] ?? null),
            'vessel_flag' => pps_render_text_cell($row['vessel_flag'] ?? null),
            'noti_no' => pps_render_text_cell($row['noti_no'] ?? null),
            'pir_no' => pps_render_text_cell($row['pir_no'] ?? null),
            'inspection_office' => pps_render_text_cell($row['inspection_office'] ?? null, 50),
            'psm_port' => pps_render_text_cell($row['psm_port'] ?? null, 35),
            'post_inspection_port' => pps_render_text_cell($row['post_inspection_port'] ?? null, 35),
            'berth_date' => pps_render_text_cell($row['berth_date'] ?? null),
            'departure_date' => pps_render_text_cell($row['departure_date'] ?? null),
            'has_cargo' => pps_render_badge_bool(
                $row['has_cargo'] ?? null,
                t('pps', 'yes_cargo'),
                t('pps', 'no_cargo')
            ),
            'will_unload' => pps_render_badge_bool(
                $row['will_unload'] ?? null,
                t('pps', 'yes_text'),
                t('pps', 'no_text')
            ),
            'item_count' => pps_render_number($row['item_count'] ?? 0, 0),
            'total_quantity_kg' => pps_render_quantity($row['total_quantity_kg'] ?? 0),
            'total_value_amount' => pps_render_number($row['total_value_amount'] ?? 0, 0),
            'actions' => '<a class="pps-data-view" href="'
                . h(url_for('/pps/data/port_call_view.php?id=' . $id))
                . '" title="' . h(t('common', 'view'))
                . '" aria-label="' . h(t('common', 'view'))
                . '"><i class="fas fa-eye" aria-hidden="true"></i></a>'
        ];

        $sequence++;
    }

    respond_port_calls([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data
    ]);
} catch (Throwable $exception) {
    respond_port_calls_error($draw, 'PPS port calls data query failed', 500, $exception);
}
