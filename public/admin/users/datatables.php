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

function users_datatable_respond(array $payload, int $status_code = 200): void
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
        error_log('[USERS_DATATABLE_JSON] ' . json_last_error_msg());
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load users data."}';
    }

    echo $json;
    exit;
}

function users_datatable_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    users_datatable_respond([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => t('users', 'unable_load_users'),
    ], $status_code);
}

function users_status_badge(int $is_active): string
{
    if ($is_active === 1) {
        return '<span class="badge badge-success">' . h(t('users', 'active')) . '</span>';
    }

    return '<span class="badge badge-secondary">' . h(t('users', 'inactive')) . '</span>';
}

function users_actions(array $row): string
{
    $id = (int) ($row['id'] ?? 0);
    $username = (string) ($row['username'] ?? '');
    $is_active = (int) ($row['is_active'] ?? 0) === 1;

    $edit_url = url_for('/admin/users/edit.php?id=' . urlencode((string) $id));
    $reset_url = url_for('/admin/users/reset_password.php?id=' . urlencode((string) $id));

    $toggle_action = $is_active ? 'deactivate' : 'reactivate';
    $toggle_label = $is_active ? t('users', 'deactivate') : t('users', 'reactivate');
    $toggle_icon = $is_active
        ? '<i class="fas fa-ban" aria-hidden="true"></i>'
        : '<svg class="rotate-ccw" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10a9 9 0 1 1 1 7M3 4v6h6"/></svg>';

    return '
        <div class="user-management-actions" role="group" aria-label="' . h(t('common', 'actions')) . '">
            <a class="user-management-action user-management-action-edit" href="' . h($edit_url) . '"
               title="' . h(t('common', 'edit')) . '" aria-label="' . h(t('common', 'edit')) . '">
                <i class="fas fa-edit" aria-hidden="true"></i>
            </a>

            <a class="user-management-action user-management-action-reset" href="' . h($reset_url) . '"
               title="' . h(t('users', 'reset_password')) . '" aria-label="' . h(t('users', 'reset_password')) . '">
                <i class="fas fa-key" aria-hidden="true"></i>
            </a>

            <button type="button"
                    class="user-management-action user-management-action-' . $toggle_action . ' js-toggle-user-status"
                    data-id="' . h((string) $id) . '"
                    data-username="' . h($username) . '"
                    data-action="' . h($toggle_action) . '"
                    aria-label="' . h($toggle_label) . '"
                    title="' . h($toggle_label) . '">
                ' . $toggle_icon . '
            </button>
        </div>
    ';
}

try {
    if (!isset($session) || !$session->is_logged_in() || !in_array((string) ($session->role ?? ''), ['admin', 'superuser'], true)) {
        users_datatable_error($draw, 'Users datatable unauthorized access', 401);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();

    $start = (int) ($input['start'] ?? 0);
    $length = (int) ($input['length'] ?? 25);
    $search_value = trim((string) ($input['search']['value'] ?? ''));
    $status_filter = trim((string) ($input['is_active'] ?? ''));

    if ($start < 0) {
        $start = 0;
    }

    if ($length < 1) {
        $length = 25;
    }

    if ($length > 100) {
        $length = 100;
    }

    if ($status_filter !== '0' && $status_filter !== '1') {
        $status_filter = '';
    }

    $orderable_columns = [
        0 => 'id',
        1 => 'username',
        2 => 'full_name',
        3 => 'role',
        4 => 'email',
        5 => 'is_active',
        6 => 'created_at',
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? 0);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'ASC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'ASC';
    }

    $order_column = $orderable_columns[$order_column_index] ?? 'id';

    $where = [];
    $params = [];

    if ($status_filter !== '') {
        $where[] = 'is_active = :is_active_filter';
        $params[':is_active_filter'] = (int) $status_filter;
    }

    if ($search_value !== '') {
        $where[] = '(
            COALESCE(username, "") LIKE :search_username
            OR COALESCE(full_name, "") LIKE :search_full_name
            OR COALESCE(role, "") LIKE :search_role
            OR COALESCE(email, "") LIKE :search_email
        )';

        $search_param = '%' . $search_value . '%';
        $params[':search_username'] = $search_param;
        $params[':search_full_name'] = $search_param;
        $params[':search_role'] = $search_param;
        $params[':search_email'] = $search_param;
    }

    $where_sql = '';
    if (!empty($where)) {
        $where_sql = ' WHERE ' . implode(' AND ', $where);
    }

    $stmt_total = $database->prepare('SELECT COUNT(*) FROM users');
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    $stmt_filtered = $database->prepare('SELECT COUNT(*) FROM users' . $where_sql);
    foreach ($params as $name => $value) {
        $stmt_filtered->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt_filtered->execute();
    $records_filtered = (int) $stmt_filtered->fetchColumn();

    $sql_data = '
        SELECT
            id,
            username,
            full_name,
            role,
            email,
            is_active,
            created_at
        FROM users'
        . $where_sql
        . ' ORDER BY ' . $order_column . ' ' . $order_direction . ', id ASC LIMIT :length OFFSET :start';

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
            'username' => h((string) ($row['username'] ?? '')),
            'full_name' => h((string) (($row['full_name'] ?? '') !== '' ? $row['full_name'] : '-')),
            'role' => h((string) ($row['role'] ?? '')),
            'email' => h((string) (($row['email'] ?? '') !== '' ? $row['email'] : '-')),
            'status' => users_status_badge((int) ($row['is_active'] ?? 0)),
            'created_at' => h((string) ($row['created_at'] ?? '-')),
            'actions' => users_actions($row),
        ];
    }

    users_datatable_respond([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data,
    ]);
} catch (Throwable $exception) {
    users_datatable_error($draw, 'Users datatable query failed', 500, $exception);
}
