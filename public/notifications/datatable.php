<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
define('PRIVATE_PATH', ROOT_PATH . '/private');
define('HELPER_PATH', PRIVATE_PATH . '/helpers');
define('DATABASE_PATH', PRIVATE_PATH . '/database');

$script_name = $_SERVER['SCRIPT_NAME'] ?? '';
$public_end = strpos($script_name, '/public');

if ($public_end !== false) {
    $doc_root = substr($script_name, 0, $public_end);
    define('WWW_ROOT', $doc_root);
} else {
    define('WWW_ROOT', '/URANS');
}

require_once PRIVATE_PATH . '/config/config.php';
require_once DATABASE_PATH . '/Database.php';
require_once HELPER_PATH . '/functions.php';
require_once HELPER_PATH . '/csrf.php';
require_once HELPER_PATH . '/language.php';

ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

$input = $_GET;

if (!empty($_POST)) {
    $input = array_replace_recursive($input, $_POST);
}

$draw = (int) ($input['draw'] ?? 0);

while (ob_get_level() > 0) {
    ob_end_clean();
}

function respond_notification_datatable(array $payload, int $status_code = 200): void {
    http_response_code($status_code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function notification_datatable_error(string $log_message, int $draw, int $status_code = 500, ?Throwable $exception = null): void {
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    respond_notification_datatable([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => 'Unable to load notification data'
    ], $status_code);
}

session_name(SESSION_NAME);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$session_user_id = $_SESSION['user_id'] ?? null;
$session_role = $_SESSION['role'] ?? null;
$last_activity = (int) ($_SESSION['last_activity'] ?? 0);

if ($last_activity > 0 && (time() - $last_activity) > 1800) {
    session_unset();
    session_destroy();
    notification_datatable_error('Notification datatable access denied: session expired', $draw, 401);
}

if (empty($session_user_id) || $session_role !== 'inspector') {
    notification_datatable_error('Notification datatable access denied: unauthenticated or unauthorized session', $draw, 401);
}

$_SESSION['last_activity'] = time();

try {
    $database = Database::connect();

    $start = (int) ($input['start'] ?? 0);
    $length = (int) ($input['length'] ?? 25);
    $search_value = trim((string) (($input['search']['value'] ?? '')));

    if ($start < 0) {
        $start = 0;
    }

    $allowed_lengths = [25, 50, 100];

    if (!in_array($length, $allowed_lengths, true)) {
        $length = 25;
    }

    $orderable_columns = [
        0 => 'n.notification_date',
        1 => 'n.notification_time',
        2 => 'n.vessel_name',
        3 => 'n.registry_no',
        4 => 'n.activity_type',
        6 => 'n.risk_status'
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? 0);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'DESC'));
    $order_column = $orderable_columns[$order_column_index] ?? 'n.notification_date';
    $order_direction = $order_direction === 'ASC' ? 'ASC' : 'DESC';

    $search_sql = '';
    $search_params = [];

    if ($search_value !== '') {
        $search_sql = "
            WHERE (
                CAST(n.id AS CHAR) LIKE :search
                OR n.vessel_name LIKE :search
                OR n.registry_no LIKE :search
                OR n.notification_date LIKE :search
                OR n.activity_type LIKE :search
                OR n.risk_status LIKE :search
            )
        ";
        $search_params[':search'] = '%' . $search_value . '%';
    }

    $sql_total = "
        SELECT COUNT(*)
        FROM notifications n
    ";

    $stmt_total = $database->prepare($sql_total);
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    $sql_filtered = "
        SELECT COUNT(*)
        FROM notifications n
        {$search_sql}
    ";

    $stmt_filtered = $database->prepare($sql_filtered);

    foreach ($search_params as $name => $value) {
        $stmt_filtered->bindValue($name, $value, PDO::PARAM_STR);
    }

    $stmt_filtered->execute();
    $records_filtered = (int) $stmt_filtered->fetchColumn();

    $sql_data = "
        SELECT
            n.id,
            n.vessel_name,
            n.registry_no,
            n.activity_type,
            n.risk_status,
            n.notification_date,
            n.notification_time,
            (
                SELECT GROUP_CONCAT(DISTINCT rs.th_name ORDER BY rs.th_name SEPARATOR ' / ')
                FROM notification_species ns
                INNER JOIN ref_species rs
                    ON rs.id = ns.species_id
                WHERE ns.notification_id = n.id
            ) AS species_list,
            EXISTS (
                SELECT 1
                FROM notification_preliminary_weight pw
                WHERE pw.notification_id = n.id
            ) AS has_weight,
            EXISTS (
                SELECT 1
                FROM notification_port np
                WHERE np.notification_id = n.id
            ) AS has_port
        FROM notifications n
        {$search_sql}
        ORDER BY {$order_column} {$order_direction}, n.id DESC
        LIMIT :length OFFSET :start
    ";

    $stmt_data = $database->prepare($sql_data);

    foreach ($search_params as $name => $value) {
        $stmt_data->bindValue($name, $value, PDO::PARAM_STR);
    }

    $stmt_data->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt_data->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt_data->execute();

    $rows = $stmt_data->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $exception) {
    notification_datatable_error('Notification datatable query failed', $draw, 500, $exception);
}

function render_notification_activity($activity_type) {
    if ($activity_type === 'TRANSSHIPMENT') {
        return '<span class="badge badge-primary">' . h(t('notification', 'transshipment')) . '</span>';
    }

    if ($activity_type === 'ICE_SUPPLY') {
        return '<span class="badge badge-info">' . h(t('notification', 'ice_supply')) . '</span>';
    }

    return '<span class="badge badge-secondary">' . h(t('notification', 'other')) . '</span>';
}

function render_notification_species($species_list) {
    $species = $species_list !== null && $species_list !== '' ? $species_list : '-';
    $display = $species;

    if (mb_strlen($species, 'UTF-8') > 30) {
        $display = mb_substr($species, 0, 30, 'UTF-8') . '...';
    }

    return '<span title="' . h($species) . '">' . h($display) . '</span>';
}

function render_notification_risk($row, $is_complete) {
    $risk_url = url_for('/inspector/notification/risk_result.php?id=' . urlencode((string) $row['id']));

    if (!$is_complete) {
        return '<span class="badge badge-secondary"><i class="fas fa-clock"></i> ' . h(t('notification', 'pending')) . '</span>';
    }

    if ($row['risk_status'] === 'PENDING') {
        return '<a href="' . h($risk_url) . '" class="badge badge-info"><i class="fas fa-play-circle"></i> ' . h(t('notification', 'assess')) . '</a>';
    }

    if ($row['risk_status'] === 'HIGH') {
        return '<a href="' . h($risk_url) . '" class="badge badge-danger"><i class="fas fa-exclamation-triangle"></i> ' . h(t('notification', 'high')) . '</a>';
    }

    if ($row['risk_status'] === 'MEDIUM') {
        return '<a href="' . h($risk_url) . '" class="badge badge-warning"><i class="fas fa-exclamation-circle"></i> ' . h(t('notification', 'medium')) . '</a>';
    }

    if ($row['risk_status'] === 'LOW') {
        return '<a href="' . h($risk_url) . '" class="badge badge-success"><i class="fas fa-check-circle"></i> ' . h(t('notification', 'low')) . '</a>';
    }

    return '<span class="badge badge-secondary">' . h(t('notification', 'pending')) . '</span>';
}

function render_notification_step_link($path, $notification_id, $is_done) {
    $badge_class = $is_done ? 'badge-success' : 'badge-secondary';
    $icon_class = $is_done ? 'fa-check-circle' : 'fa-clock';
    $label = $is_done ? t('notification', 'done') : t('notification', 'pending');
    $url = url_for($path . '?notification_id=' . urlencode((string) $notification_id));

    return '<a href="' . h($url) . '" class="badge ' . $badge_class . '"><i class="fas ' . $icon_class . '"></i> ' . h($label) . '</a>';
}

function render_notification_status($is_complete) {
    if ($is_complete) {
        return '<span class="badge badge-success"><i class="fas fa-check-circle"></i> ' . h(t('notification', 'complete')) . '</span>';
    }

    return '<span class="badge badge-warning"><i class="fas fa-clock"></i> ' . h(t('notification', 'pending')) . '</span>';
}

function render_notification_actions($notification_id) {
    $view_url = url_for('/inspector/notification/view.php?id=' . urlencode((string) $notification_id));
    $edit_url = url_for('/inspector/notification/edit.php?id=' . urlencode((string) $notification_id));
    $delete_url = url_for('/inspector/notification/delete.php');

    return '
        <div class="d-flex flex-wrap align-items-center">
            <a href="' . h($view_url) . '"
               class="text-secondary me-2"
               style="cursor:pointer;"
               title="' . h(t('notification', 'view')) . '">
                <i class="fas fa-eye fa-fw"></i>
            </a>

            <a href="' . h($edit_url) . '"
               class="text-warning me-2"
               style="cursor:pointer;"
               title="' . h(t('notification', 'edit')) . '">
                <i class="fas fa-edit fa-fw"></i>
            </a>

            <form method="post"
                action="' . h($delete_url) . '"
                class="d-inline delete-form">
                ' . csrf_field() . '
                <input type="hidden" name="id" value="' . h((string) $notification_id) . '">
                <a href="#"
                   class="delete-link text-danger"
                   style="cursor:pointer;"
                   onclick="event.preventDefault(); $(this).closest(\'form\').trigger(\'submit\');"
                   title="' . h(t('notification', 'delete')) . '">
                    <i class="fas fa-trash-alt fa-fw"></i>
                </a>
            </form>
        </div>
    ';
}

$data = [];

foreach ($rows as $row) {
    $has_weight = (int) $row['has_weight'] === 1;
    $has_port = (int) $row['has_port'] === 1;
    $is_complete = $has_weight && $has_port;

    $data[] = [
        'DT_RowId' => 'row-' . (int) $row['id'],
        'notification_date' => h($row['notification_date']),
        'notification_time' => h($row['notification_time']),
        'vessel_name' => h($row['vessel_name']),
        'registry_no' => h($row['registry_no']),
        'activity' => render_notification_activity($row['activity_type']),
        'species' => render_notification_species($row['species_list']),
        'risk' => render_notification_risk($row, $is_complete),
        'weight' => render_notification_step_link('/inspector/preliminary_weight/add.php', $row['id'], $has_weight),
        'port' => render_notification_step_link('/inspector/notification_port/add.php', $row['id'], $has_port),
        'status' => render_notification_status($is_complete),
        'actions' => render_notification_actions($row['id'])
    ];

    if (isset($_GET['highlight']) && (string) $_GET['highlight'] === (string) $row['id']) {
        $data[count($data) - 1]['DT_RowClass'] = 'table-warning';
    }
}

respond_notification_datatable([
    'draw' => $draw,
    'recordsTotal' => (int) $records_total,
    'recordsFiltered' => (int) $records_filtered,
    'data' => $data
]);