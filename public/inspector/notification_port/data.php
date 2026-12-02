<?php
ini_set('display_errors', '0');
ini_set('html_errors', '0');
ob_start();

define('SKIP_INACTIVE_TIMEOUT_ENFORCEMENT', true);
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';
require_operational_records_read_request(true);

header('Content-Type: application/json; charset=utf-8');

$input = $_POST;

if (empty($input)) {
    $input = $_GET;
}

$draw = (int) ($input['draw'] ?? 0);

function respond_notification_port_data(array $payload, int $status_code = 200): void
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
        error_log('[NOTIFICATION_PORT_DATATABLE_JSON] ' . json_last_error_msg());
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load landing port data."}';
    }

    echo $json;
    exit;
}

function respond_notification_port_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    respond_notification_port_data([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => 'Unable to load landing port data.'
    ], $status_code);
}

function notification_port_bind_params(PDOStatement $stmt, array $params): void
{
    foreach ($params as $key => $value) {
        if (is_int($value)) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }
}

function notification_port_render_text($value, int $max_length = 0): string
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

function notification_port_action_buttons(array $row): string
{
    $notification_id = (int) ($row['notification_id'] ?? 0);
    $port_id = (int) ($row['id'] ?? 0);
    if (is_operational_records_read_only()) {
        return '<a href="' . h(url_for('/inspector/notification_port/view.php?id=' . $port_id)) . '"'
            . ' class="text-info" title="' . h(t('common', 'view')) . '"><i class="fas fa-eye fa-fw"></i></a>';
    }
    $notification_status = strtoupper((string) ($row['notification_status'] ?? 'ACTIVE'));
    $is_notification_completed = $notification_status === 'COMPLETED';

    $risk_url = url_for('/inspector/notification/risk_result.php?id=' . urlencode((string) $notification_id));
    $edit_url = url_for('/inspector/notification_port/edit.php?id=' . urlencode((string) $port_id));
    $delete_url = url_for('/inspector/notification_port/delete.php');

    $actions = '<div class="d-flex flex-wrap align-items-center">'
        . '<a href="' . h($risk_url) . '" class="text-primary mr-2" style="cursor:pointer;" title="' . h(t('notification_port', 'risk_result')) . '">'
        . '<i class="fas fa-chart-line fa-fw"></i></a>';

    if ($is_notification_completed) {
        $actions .= '<span class="text-muted small">' . h(t('common', 'view')) . '</span>';
    } else {
        $actions .= '<a href="' . h($edit_url) . '" class="text-warning mr-2" style="cursor:pointer;" title="' . h(t('common', 'edit')) . '">'
            . '<i class="fas fa-edit fa-fw"></i></a>'
            . '<form method="post" action="' . h($delete_url) . '" class="d-inline delete-port-form">'
            . csrf_field()
            . '<input type="hidden" name="id" value="' . h((string) $port_id) . '">'
            . '<input type="hidden" name="notification_id" value="' . h((string) $notification_id) . '">'
            . '<a href="#" class="delete-link text-danger" style="cursor:pointer;" title="' . h(t('common', 'delete')) . '">'
            . '<i class="fas fa-trash-alt fa-fw"></i></a>'
            . '</form>';
    }

    $actions .= '</div>';

    return $actions;
}

try {
    if (!isset($session) || !$session->is_logged_in() || !in_array($session->role ?? '', ['inspector', 'superuser', 'admin'], true)) {
        respond_notification_port_error($draw, 'Landing port data endpoint unauthorized access', 401);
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

    $search = trim((string) ($input['search']['value'] ?? ''));

    $where = [];
    $params = [];

    if ($search !== '') {
        $like = '%' . $search . '%';

        $where[] = '(
            CAST(np.id AS CHAR) LIKE :search_id
            OR CAST(np.notification_id AS CHAR) LIKE :search_notification_id
            OR CAST(np.port_order AS CHAR) LIKE :search_port_order
            OR n.vessel_name LIKE :search_vessel_name
            OR n.registry_no LIKE :search_registry_no
            OR rp.port_name_th LIKE :search_port_name_th
            OR rp.port_name_en LIKE :search_port_name_en
            OR rp.province LIKE :search_province
            OR np.arrival_date LIKE :search_arrival_date
            OR np.arrival_time LIKE :search_arrival_time
            OR np.unloading_date LIKE :search_unloading_date
            OR np.unloading_time LIKE :search_unloading_time
            OR np.remark LIKE :search_remark
        )';

        $params[':search_id'] = $like;
        $params[':search_notification_id'] = $like;
        $params[':search_port_order'] = $like;
        $params[':search_vessel_name'] = $like;
        $params[':search_registry_no'] = $like;
        $params[':search_port_name_th'] = $like;
        $params[':search_port_name_en'] = $like;
        $params[':search_province'] = $like;
        $params[':search_arrival_date'] = $like;
        $params[':search_arrival_time'] = $like;
        $params[':search_unloading_date'] = $like;
        $params[':search_unloading_time'] = $like;
        $params[':search_remark'] = $like;
    }

    $where_sql = '';

    if (!empty($where)) {
        $where_sql = 'WHERE ' . implode(' AND ', $where);
    }

    $from_sql = "
        FROM notification_port np
        LEFT JOIN notifications n
            ON n.id = np.notification_id
        LEFT JOIN ref_port rp
            ON rp.id = np.port_id
    ";

    $orderable_columns = [
        0 => 'np.id',
        1 => 'np.notification_id',
        2 => 'np.port_order',
        3 => 'n.vessel_name',
        4 => 'n.registry_no',
        5 => 'rp.port_name_th',
        6 => 'rp.province',
        7 => 'np.arrival_date',
        8 => 'np.arrival_time',
        9 => 'np.unloading_date',
        10 => 'np.unloading_time',
        11 => 'np.remark',
        12 => 'np.id'
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? 0);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'ASC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'ASC';
    }

    $order_sql = 'np.notification_id ASC, np.port_order ASC, np.id ASC';

    if (array_key_exists($order_column_index, $orderable_columns)) {
        $order_sql = $orderable_columns[$order_column_index] . ' ' . $order_direction . ', np.notification_id ASC, np.port_order ASC, np.id ASC';
    }

    $sql_total = 'SELECT COUNT(*) FROM notification_port';
    $stmt_total = $database->prepare($sql_total);
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    if ($where_sql === '') {
        $records_filtered = $records_total;
    } else {
        $sql_filtered = "SELECT COUNT(*) {$from_sql} {$where_sql}";
        $stmt_filtered = $database->prepare($sql_filtered);
        notification_port_bind_params($stmt_filtered, $params);
        $stmt_filtered->execute();
        $records_filtered = (int) $stmt_filtered->fetchColumn();
    }

    $sql_data = "
        SELECT
            np.id,
            np.notification_id,
            np.port_order,
            np.arrival_date,
            np.arrival_time,
            np.unloading_date,
            np.unloading_time,
            np.remark,
            n.vessel_name,
            n.registry_no,
            n.notification_status,
            rp.port_name_th,
            rp.port_name_en,
            rp.license_no AS port_license_no,
            rp.province
        {$from_sql}
        {$where_sql}
        ORDER BY {$order_sql}
        LIMIT :start, :length
    ";

    $stmt_data = $database->prepare($sql_data);
    notification_port_bind_params($stmt_data, $params);
    $stmt_data->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt_data->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt_data->execute();

    $rows = $stmt_data->fetchAll(PDO::FETCH_ASSOC);
    $data = [];

    foreach ($rows as $row) {
        $notification_status = strtoupper((string) ($row['notification_status'] ?? 'ACTIVE'));
        $is_completed = $notification_status === 'COMPLETED';

        $port_name_html = notification_port_render_text($row['port_name_th'] ?? null, 40);

        if (!empty($row['port_name_en'])) {
            $port_name_html .= '<br><small class="text-muted">' . notification_port_render_text($row['port_name_en'] ?? null, 40) . '</small>';
        }

        if (!empty($row['port_license_no'])) {
            $port_name_html .= '<br><small class="text-muted">' . notification_port_render_text($row['port_license_no'] ?? null, 40) . '</small>';
        }

        $data[] = [
            'id' => (int) ($row['id'] ?? 0),
            'notification_id' => (int) ($row['notification_id'] ?? 0),
            'port_order' => (int) ($row['port_order'] ?? 0),
            'vessel_name' => notification_port_render_text($row['vessel_name'] ?? null, 40),
            'registry_no' => notification_port_render_text($row['registry_no'] ?? null),
            'port_name' => $port_name_html,
            'province' => notification_port_render_text($row['province'] ?? null),
            'arrival_date' => notification_port_render_text($row['arrival_date'] ?? null),
            'arrival_time' => notification_port_render_text($row['arrival_time'] ?? null),
            'unloading_date' => notification_port_render_text($row['unloading_date'] ?? null),
            'unloading_time' => notification_port_render_text($row['unloading_time'] ?? null),
            'remark' => notification_port_render_text($row['remark'] ?? null, 60),
            'actions' => notification_port_action_buttons(array_merge($row, ['notification_status' => $notification_status]))
        ];
    }

    respond_notification_port_data([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data
    ]);
} catch (Throwable $exception) {
    respond_notification_port_error($draw, 'Landing port data query failed', 500, $exception);
}
