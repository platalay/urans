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

function ref_person_datatable_respond(array $payload, int $status_code = 200): void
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
        error_log('[REF_PERSON_DATATABLE_JSON] ' . json_last_error_msg());
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load person data."}';
    }

    echo $json;
    exit;
}

function ref_person_datatable_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    ref_person_datatable_respond([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => t('ref_person', 'load_failed'),
    ], $status_code);
}

function normalize_text($value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/\s+/u', ' ', $value);

    return $value ?? '';
}

function ref_person_type_badge(string $person_type): string
{
    if ($person_type === 'OFFICER') {
        return '<span class="badge badge-info">' . h(t('ref_person', 'officer')) . '</span>';
    }

    return '<span class="badge badge-primary">' . h(t('ref_person', 'operator')) . '</span>';
}

function ref_person_status_badge(int $is_active): string
{
    if ($is_active === 1) {
        return '<span class="badge badge-success">' . h(t('ref_person', 'active')) . '</span>';
    }

    return '<span class="badge badge-secondary">' . h(t('ref_person', 'inactive')) . '</span>';
}

function ref_person_actions(array $row): string
{
    $id = (int) ($row['id'] ?? 0);
    $is_active = (int) ($row['is_active'] ?? 0) === 1;

    $view_url = url_for('/ref_person/view.php?id=' . urlencode((string) $id));
    $edit_url = url_for('/ref_person/edit.php?id=' . urlencode((string) $id));

    $toggle_action = $is_active ? 'deactivate' : 'activate';
    $toggle_label = $is_active ? t('ref_person', 'deactivate') : t('ref_person', 'activate');
    $toggle_class = $is_active ? 'text-danger' : 'text-success';
    $toggle_icon = $is_active ? 'fa-ban' : 'fa-check-circle';

    return '
        <div class="d-flex flex-wrap align-items-center">
            <a href="' . h($view_url) . '"
               class="text-info mr-2"
               title="' . h(t('ref_person', 'view_person')) . '">
                <i class="fas fa-eye fa-fw"></i>
            </a>

            <a href="' . h($edit_url) . '"
               class="text-warning mr-2"
               title="' . h(t('ref_person', 'edit_person')) . '">
                <i class="fas fa-edit fa-fw"></i>
            </a>

            <a href="#"
               class="js-toggle-person-status ' . $toggle_class . '"
               data-id="' . h((string) $id) . '"
               data-action="' . h($toggle_action) . '"
               data-full-name="' . h((string) ($row['full_name'] ?? '')) . '"
               title="' . h($toggle_label) . '">
                <i class="fas ' . $toggle_icon . ' fa-fw"></i>
            </a>
        </div>
    ';
}

try {
    if (!isset($session) || !$session->is_logged_in() || !in_array((string) ($session->role ?? ''), ['superuser', 'admin'], true)) {
        ref_person_datatable_error($draw, 'Ref person datatable unauthorized access', 401);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();

    $start = (int) ($input['start'] ?? 0);
    $length = (int) ($input['length'] ?? 25);
    $search_value = normalize_text((string) ($input['search']['value'] ?? ''));
    $person_type_filter = strtoupper(trim((string) ($input['person_type'] ?? '')));
    $is_active_filter = trim((string) ($input['is_active'] ?? ''));

    if ($start < 0) {
        $start = 0;
    }

    if ($length < 1) {
        $length = 25;
    }

    if ($length > 100) {
        $length = 100;
    }

    $allowed_person_types = ['OFFICER', 'OPERATOR'];
    if (!in_array($person_type_filter, $allowed_person_types, true)) {
        $person_type_filter = '';
    }

    if ($is_active_filter !== '0' && $is_active_filter !== '1') {
        $is_active_filter = '';
    }

    $orderable_columns = [
        0 => 'id',
        1 => 'person_type',
        2 => 'full_name',
        3 => 'organization_name',
        4 => 'phone_number',
        5 => 'is_active',
        6 => 'updated_at',
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? 2);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'ASC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'ASC';
    }

    $order_column = $orderable_columns[$order_column_index] ?? 'full_name';

    $where = [];
    $params = [];

    if ($person_type_filter !== '') {
        $where[] = 'person_type = :person_type';
        $params[':person_type'] = $person_type_filter;
    }

    if ($is_active_filter !== '') {
        $where[] = 'is_active = :is_active';
        $params[':is_active'] = (int) $is_active_filter;
    }

    if ($search_value !== '') {
        $where[] = '(
            full_name LIKE :search_full_name
            OR COALESCE(organization_name, "") LIKE :search_organization
            OR COALESCE(phone_number, "") LIKE :search_phone
        )';

        $search_param = '%' . $search_value . '%';

        $params[':search_full_name'] = $search_param;
        $params[':search_organization'] = $search_param;
        $params[':search_phone'] = $search_param;
    }

    $where_sql = '';
    if (!empty($where)) {
        $where_sql = ' WHERE ' . implode(' AND ', $where);
    }

    $stmt_total = $database->prepare('SELECT COUNT(*) FROM ref_person');
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    $stmt_filtered = $database->prepare('SELECT COUNT(*) FROM ref_person' . $where_sql);
    foreach ($params as $name => $value) {
        $stmt_filtered->bindValue($name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt_filtered->execute();
    $records_filtered = (int) $stmt_filtered->fetchColumn();

    $order_sql = '';
    if ($order_column === 'full_name') {
        $order_sql = ' ORDER BY full_name ' . $order_direction . ', id ASC';
    } else {
        $order_sql = ' ORDER BY ' . $order_column . ' ' . $order_direction . ', id ASC';
    }

    $sql_data = '
        SELECT
            id,
            person_type,
            full_name,
            organization_name,
            phone_number,
            remark,
            is_active,
            created_at,
            updated_at
        FROM ref_person'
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
            'person_type' => ref_person_type_badge((string) ($row['person_type'] ?? '')),
            'full_name' => h((string) ($row['full_name'] ?? '')),
            'organization_name' => h((string) (($row['organization_name'] ?? '') !== '' ? $row['organization_name'] : '-')),
            'phone_number' => h((string) (($row['phone_number'] ?? '') !== '' ? $row['phone_number'] : '-')),
            'status' => ref_person_status_badge((int) ($row['is_active'] ?? 0)),
            'updated_at' => h($updated_at),
            'actions' => ref_person_actions($row),
        ];
    }

    ref_person_datatable_respond([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data,
    ]);
} catch (Throwable $exception) {
    ref_person_datatable_error($draw, 'Ref person datatable query failed', 500, $exception);
}
