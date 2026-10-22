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

function respond_catch_items(array $payload, int $status_code = 200): void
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
        error_log('[PPS_CATCH_ITEMS_JSON] ' . json_last_error_msg());
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load PPS data."}';
    }

    echo $json;
    exit;
}

function respond_catch_items_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    respond_catch_items([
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

function pps_build_catch_where(array $input): array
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
            OR ci.fishery_product LIKE :search_fishery_product
            OR ci.species_name LIKE :search_species_name
        )';

        $params[':search_vessel_name'] = $search_like;
        $params[':search_registration_no'] = $search_like;
        $params[':search_noti_no'] = $search_like;
        $params[':search_pir_no'] = $search_like;
        $params[':search_fishery_product'] = $search_like;
        $params[':search_species_name'] = $search_like;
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

    $vessel_name = trim((string) ($input['vessel_name'] ?? ''));
    if ($vessel_name !== '') {
        $where[] = 'pc.vessel_name LIKE :filter_vessel_name';
        $params[':filter_vessel_name'] = '%' . $vessel_name . '%';
    }

    $species_name = trim((string) ($input['species_name'] ?? ''));
    if ($species_name !== '') {
        $where[] = 'ci.species_name LIKE :filter_species_name';
        $params[':filter_species_name'] = '%' . $species_name . '%';
    }

    $import_batch_id = trim((string) ($input['import_batch_id'] ?? ''));
    if ($import_batch_id !== '' && ctype_digit($import_batch_id) && (int) $import_batch_id > 0) {
        $where[] = 'ci.import_batch_id = :import_batch_id';
        $params[':import_batch_id'] = (int) $import_batch_id;
    }

    $where_sql = '';

    if (!empty($where)) {
        $where_sql = 'WHERE ' . implode(' AND ', $where);
    }

    return [$where_sql, $params];
}

function pps_render_text($value, int $max_length = 0): string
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

try {
    if (!isset($session) || !$session->is_logged_in() || !in_array(($session->role ?? ''), ['superuser', 'admin'], true)) {
        respond_catch_items_error($draw, 'PPS catch items data endpoint unauthorized access', 401);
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

    [$where_sql, $where_params] = pps_build_catch_where($input);

    $orderable_columns = [
        0 => 'ci.id',
        1 => 'pc.eta_at',
        2 => 'pc.vessel_name',
        3 => 'pc.vessel_registration_no',
        4 => 'pc.noti_no',
        5 => 'pc.pir_no',
        6 => 'ci.line_no',
        7 => 'ci.fishery_product',
        8 => 'ci.species_name',
        9 => 'ci.quantity_kg',
        10 => 'ci.value_amount',
        11 => 'ci.import_batch_id',
        12 => 'ci.port_call_id'
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? -1);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'DESC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'DESC';
    }

    $order_sql = 'pc.eta_at DESC, ci.port_call_id DESC, ci.line_no ASC';

    if (array_key_exists($order_column_index, $orderable_columns)) {
        $order_sql = $orderable_columns[$order_column_index] . ' ' . $order_direction . ', ci.port_call_id DESC, ci.line_no ASC';
    }

    $sql_total = 'SELECT COUNT(*) FROM pps_catch_items ci';
    $stmt_total = $database->prepare($sql_total);
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    if ($where_sql === '') {
        $records_filtered = $records_total;
    } else {
        $sql_filtered = "
            SELECT COUNT(*)
            FROM pps_catch_items ci
            LEFT JOIN pps_port_calls pc
                ON pc.id = ci.port_call_id
            {$where_sql}
        ";

        $stmt_filtered = $database->prepare($sql_filtered);
        pps_bind_params($stmt_filtered, $where_params);
        $stmt_filtered->execute();
        $records_filtered = (int) $stmt_filtered->fetchColumn();
    }

    $sql_data = "
        SELECT
            ci.id,
            ci.port_call_id,
            ci.import_batch_id,
            ci.line_no,
            ci.fishery_product,
            ci.species_name,
            ci.quantity_kg,
            ci.value_amount,
            ci.source_row_no,
            pc.eta_at,
            pc.vessel_name,
            pc.vessel_registration_no,
            pc.noti_no,
            pc.pir_no
        FROM pps_catch_items ci
        LEFT JOIN pps_port_calls pc
            ON pc.id = ci.port_call_id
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
        $port_call_id = (int) ($row['port_call_id'] ?? 0);

        $data[] = [
            'sequence' => $sequence,
            'eta_at' => pps_render_text($row['eta_at'] ?? null),
            'vessel_name' => pps_render_text($row['vessel_name'] ?? null, 40),
            'vessel_registration_no' => pps_render_text($row['vessel_registration_no'] ?? null),
            'noti_no' => pps_render_text($row['noti_no'] ?? null),
            'pir_no' => pps_render_text($row['pir_no'] ?? null),
            'line_no' => pps_render_number($row['line_no'] ?? null),
            'fishery_product' => pps_render_text($row['fishery_product'] ?? null, 35),
            'species_name' => pps_render_text($row['species_name'] ?? null, 30),
            'quantity_kg' => pps_render_quantity($row['quantity_kg'] ?? null),
            'value_amount' => pps_render_number($row['value_amount'] ?? null),
            'import_batch_id' => pps_render_number($row['import_batch_id'] ?? null),
            'port_call_id' => $port_call_id,
            'actions' => '<a class="pps-data-view" href="'
                . h(url_for('/pps/data/port_call_view.php?id=' . $port_call_id))
                . '" title="' . h(t('pps', 'view_port_call'))
                . '" aria-label="' . h(t('pps', 'view_port_call'))
                . '"><i class="fas fa-eye" aria-hidden="true"></i></a>'
        ];

        $sequence++;
    }

    respond_catch_items([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data
    ]);
} catch (Throwable $exception) {
    respond_catch_items_error($draw, 'PPS catch items data query failed', 500, $exception);
}
