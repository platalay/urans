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

function dcm_datatable_respond(array $payload, int $status_code = 200): void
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
        error_log('[DCM_DATATABLE_JSON] ' . json_last_error_msg());
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load messages."}';
    }

    echo $json;
    exit;
}

function dcm_datatable_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    dcm_datatable_respond([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => t('data_correction_message', 'load_failed'),
    ], $status_code);
}

function normalize_text($value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/u', ' ', $value);

    return $value ?? '';
}

function dcm_status_badge(string $status): string
{
    if ($status === 'NEW') {
        return '<span class="badge badge-primary">NEW</span>';
    }

    if ($status === 'IN_PROGRESS') {
        return '<span class="badge badge-warning">IN_PROGRESS</span>';
    }

    if ($status === 'RESOLVED') {
        return '<span class="badge badge-success">RESOLVED</span>';
    }

    return '<span class="badge badge-secondary">REJECTED</span>';
}

function dcm_actions(array $row): string
{
    $id = (int) ($row['id'] ?? 0);

    return '<a href="#" class="btn btn-sm btn-info js-view-dcm" data-id="' . h((string) $id) . '"><i class="fas fa-eye"></i></a>';
}

try {
    if (!isset($session) || !$session->is_logged_in() || !in_array((string) ($session->role ?? ''), DataCorrectionRecipient::ROLES, true)) {
        dcm_datatable_error($draw, 'DCM datatable unauthorized access', 401);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();
    $current_role = (string) ($session->role ?? '');
    $current_user_id = (int) ($session->get_user_id() ?? 0);

    $start = (int) ($input['start'] ?? 0);
    $length = (int) ($input['length'] ?? 25);
    $search_value = normalize_text((string) ($input['search']['value'] ?? ''));
    $status_filter = strtoupper(trim((string) ($input['status'] ?? '')));
    $data_type_filter = normalize_text((string) ($input['data_type'] ?? ''));

    if ($start < 0) {
        $start = 0;
    }

    if ($length < 1) {
        $length = 25;
    }

    if ($length > 100) {
        $length = 100;
    }

    $allowed_status = ['NEW', 'IN_PROGRESS', 'RESOLVED', 'REJECTED'];
    if (!in_array($status_filter, $allowed_status, true)) {
        $status_filter = '';
    }

    $orderable_columns = [
        0 => 'm.id',
        1 => 'm.subject',
        2 => 'm.data_type',
        3 => 'm.reference_value',
        4 => 'sender_name',
        5 => 'm.status',
        6 => 'm.created_at',
        7 => 'm.updated_at',
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? 0);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'DESC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'DESC';
    }

    $order_column = $orderable_columns[$order_column_index] ?? 'm.id';

    $where = [];
    $params = [];

    $where[] = '(m.sender_user_id = :sender_user_id OR COALESCE(m.recipient_role, "admin") = :recipient_role)';
    $params[':sender_user_id'] = $current_user_id;
    $params[':recipient_role'] = $current_role;
    $visibility_sql = ' WHERE ' . $where[0];
    $visibility_params = $params;

    if ($status_filter !== '') {
        $where[] = 'm.status = :status_filter';
        $params[':status_filter'] = $status_filter;
    }

    if ($data_type_filter !== '') {
        $where[] = 'LOWER(TRIM(COALESCE(m.data_type, ""))) LIKE :data_type_filter';
        $params[':data_type_filter'] = '%' . mb_strtolower($data_type_filter, 'UTF-8') . '%';
    }

    if ($search_value !== '') {
        $where[] = '(
            COALESCE(m.subject, "") LIKE :search_subject
            OR COALESCE(m.data_type, "") LIKE :search_data_type
            OR COALESCE(m.reference_value, "") LIKE :search_reference_value
            OR COALESCE(m.current_data_detail, "") LIKE :search_current_data_detail
            OR COALESCE(m.requested_data_detail, "") LIKE :search_requested_data_detail
            OR COALESCE(m.note, "") LIKE :search_note
            OR COALESCE(sender.full_name, sender.username, "") LIKE :search_sender_name
        )';

        $search_param = '%' . $search_value . '%';
        $params[':search_subject'] = $search_param;
        $params[':search_data_type'] = $search_param;
        $params[':search_reference_value'] = $search_param;
        $params[':search_current_data_detail'] = $search_param;
        $params[':search_requested_data_detail'] = $search_param;
        $params[':search_note'] = $search_param;
        $params[':search_sender_name'] = $search_param;
    }

    $where_sql = '';
    if (!empty($where)) {
        $where_sql = ' WHERE ' . implode(' AND ', $where);
    }

    $from_sql = '
        FROM data_correction_messages m
        INNER JOIN users sender ON sender.id = m.sender_user_id
        LEFT JOIN users responder ON responder.id = m.responded_by';

    $stmt_total = $database->prepare('SELECT COUNT(*) FROM data_correction_messages m' . $visibility_sql);
    $stmt_total->execute($visibility_params);
    $records_total = (int) $stmt_total->fetchColumn();

    $stmt_filtered = $database->prepare('SELECT COUNT(*) ' . $from_sql . $where_sql);
    foreach ($params as $name => $value) {
        $stmt_filtered->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt_filtered->execute();
    $records_filtered = (int) $stmt_filtered->fetchColumn();

    $sql_data = '
        SELECT
            m.id,
            m.subject,
            m.category_code,
            m.recipient_role,
            m.data_type,
            m.reference_value,
            m.status,
            m.created_at,
            m.updated_at,
            COALESCE(sender.full_name, sender.username) AS sender_name
        '
        . $from_sql
        . $where_sql
        . ' ORDER BY ' . $order_column . ' ' . $order_direction . ', m.id DESC LIMIT :length OFFSET :start';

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
        $data[] = [
            'id' => (int) ($row['id'] ?? 0),
            'subject' => h((string) ($row['subject'] ?? ''))
                . '<small class="d-block text-muted">' . h(t('data_correction_message', 'category')) . ': '
                . h(DataCorrectionCategory::label($row['category_code'])) . '</small>'
                . '<small class="d-block text-muted">' . h(t('data_correction_message', 'recipient_role')) . ': '
                . h(DataCorrectionRecipient::label($row['recipient_role'])) . '</small>',
            'data_type' => h((string) (($row['data_type'] ?? '') !== '' ? $row['data_type'] : '-')),
            'reference_value' => h((string) (($row['reference_value'] ?? '') !== '' ? $row['reference_value'] : '-')),
            'sender_name' => h((string) (($row['sender_name'] ?? '') !== '' ? $row['sender_name'] : '-')),
            'status' => dcm_status_badge((string) ($row['status'] ?? 'NEW')),
            'created_at' => h((string) ($row['created_at'] ?? '-')),
            'updated_at' => h((string) ($row['updated_at'] ?? '-')),
            'actions' => dcm_actions($row),
        ];
    }

    dcm_datatable_respond([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data,
    ]);
} catch (Throwable $exception) {
    dcm_datatable_error($draw, 'DCM datatable query failed', 500, $exception);
}
