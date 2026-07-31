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

function respond_preliminary_weight(array $payload, int $status_code = 200): void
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
        error_log('[PRELIMINARY_WEIGHT_JSON] ' . json_last_error_msg());
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load preliminary weight data."}';
    }

    echo $json;
    exit;
}

function respond_preliminary_weight_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    respond_preliminary_weight([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => 'Unable to load preliminary weight data.'
    ], $status_code);
}

function preliminary_bind_params(PDOStatement $stmt, array $params): void
{
    foreach ($params as $key => $value) {
        if (is_int($value)) {
            $stmt->bindValue($key, $value, PDO::PARAM_INT);
        } else {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
    }
}

function preliminary_render_text($value, int $max_length = 0): string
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

function preliminary_render_weight($value): string
{
    if ($value === null || $value === '') {
        return '-';
    }

    return number_format((float) $value, 2);
}

try {
    if (!isset($session) || !$session->is_logged_in() || ($session->role ?? '') !== 'inspector') {
        respond_preliminary_weight_error($draw, 'Preliminary weight data endpoint unauthorized access', 401);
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
            CAST(npw.id AS CHAR) LIKE :search_id
            OR CAST(npw.notification_id AS CHAR) LIKE :search_notification_id
            OR DATE_FORMAT(npw.assessment_date, "%Y-%m-%d") LIKE :search_assessment_date
            OR n.vessel_name LIKE :search_vessel_name
            OR n.registry_no LIKE :search_registry_no
            OR importers.importer_names LIKE :search_importers
            OR assessors.assessor_names LIKE :search_assessors
            OR npw.remark LIKE :search_remark
        )';

        $params[':search_id'] = $like;
        $params[':search_notification_id'] = $like;
        $params[':search_assessment_date'] = $like;
        $params[':search_vessel_name'] = $like;
        $params[':search_registry_no'] = $like;
        $params[':search_importers'] = $like;
        $params[':search_assessors'] = $like;
        $params[':search_remark'] = $like;
    }

    $where_sql = '';

    if (!empty($where)) {
        $where_sql = 'WHERE ' . implode(' AND ', $where);
    }

    $from_sql = "
        FROM notification_preliminary_weight npw
        LEFT JOIN notifications n
            ON n.id = npw.notification_id
        LEFT JOIN (
            SELECT
                npi.notification_preliminary_weight_id,
                GROUP_CONCAT(DISTINCT rp.full_name ORDER BY rp.full_name SEPARATOR ', ') AS importer_names
            FROM notification_preliminary_weight_importers npi
            INNER JOIN ref_person rp
                ON rp.id = npi.person_id
               AND rp.person_type = 'OPERATOR'
            GROUP BY npi.notification_preliminary_weight_id
        ) importers
            ON importers.notification_preliminary_weight_id = npw.id
        LEFT JOIN (
            SELECT
                npa.notification_preliminary_weight_id,
                GROUP_CONCAT(DISTINCT u.full_name ORDER BY u.full_name SEPARATOR ', ') AS assessor_names
            FROM notification_preliminary_weight_assessors npa
            INNER JOIN users u
                ON u.id = npa.user_id
               AND u.role = 'inspector'
               AND u.is_active = 1
            GROUP BY npa.notification_preliminary_weight_id
        ) assessors
            ON assessors.notification_preliminary_weight_id = npw.id
    ";

    $orderable_columns = [
        0 => 'npw.id',
        1 => 'npw.notification_id',
        2 => 'npw.assessment_date',
        3 => 'n.vessel_name',
        4 => 'n.registry_no',
        5 => 'importers.importer_names',
        6 => 'npw.cc_weight_kg',
        7 => 'npw.estimated_weight_kg',
        8 => 'npw.excess_weight_kg',
        9 => 'npw.excess_percent',
        10 => 'assessors.assessor_names',
        11 => 'npw.remark',
        12 => 'npw.id'
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? 0);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'DESC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'DESC';
    }

    $order_sql = 'npw.id DESC';

    if (array_key_exists($order_column_index, $orderable_columns)) {
        $order_sql = $orderable_columns[$order_column_index] . ' ' . $order_direction . ', npw.id DESC';
    }

    $sql_total = 'SELECT COUNT(*) FROM notification_preliminary_weight';
    $stmt_total = $database->prepare($sql_total);
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    if ($where_sql === '') {
        $records_filtered = $records_total;
    } else {
        $sql_filtered = "SELECT COUNT(*) {$from_sql} {$where_sql}";

        $stmt_filtered = $database->prepare($sql_filtered);
        preliminary_bind_params($stmt_filtered, $params);
        $stmt_filtered->execute();
        $records_filtered = (int) $stmt_filtered->fetchColumn();
    }

    $sql_data = "
        SELECT
            npw.id,
            npw.notification_id,
            npw.assessment_date,
            npw.cc_weight_kg,
            npw.estimated_weight_kg,
            npw.excess_weight_kg,
            npw.excess_percent,
            npw.remark,
            n.vessel_name,
            n.registry_no,
            n.notification_status,
            importers.importer_names,
            assessors.assessor_names
        {$from_sql}
        {$where_sql}
        ORDER BY {$order_sql}
        LIMIT :start, :length
    ";

    $stmt_data = $database->prepare($sql_data);
    preliminary_bind_params($stmt_data, $params);
    $stmt_data->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt_data->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt_data->execute();

    $rows = $stmt_data->fetchAll(PDO::FETCH_ASSOC);

    $data = [];

    foreach ($rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        $notification_id = (int) ($row['notification_id'] ?? 0);
        $excess_percent = (float) ($row['excess_percent'] ?? 0);
        $notification_status = strtoupper((string) ($row['notification_status'] ?? 'ACTIVE'));

        $row_class = 'table-success';

        if ($excess_percent > 10) {
            $row_class = 'table-danger';
        } elseif ($excess_percent > 5) {
            $row_class = 'table-warning';
        }

        $excess_percent_html = number_format($excess_percent, 2) . ' %';

        if ($excess_percent > 10) {
            $excess_percent_html = '<span class="badge badge-danger">' . $excess_percent_html . '</span>';
        }

        $edit_delete_actions = '';
        if ($notification_status !== 'COMPLETED') {
            $edit_delete_actions = '<a href="' . url_for('/inspector/preliminary_weight/edit.php?id=' . $id) . '"'
                . ' class="text-warning mr-2" style="cursor:pointer;" title="' . h(t('common', 'edit')) . '">'
                . '<i class="fas fa-edit fa-fw"></i></a>'
                . '<form method="post" action="' . url_for('/inspector/preliminary_weight/delete.php') . '" class="d-inline delete-weight-form">'
                . csrf_field()
                . '<input type="hidden" name="id" value="' . h((string) $id) . '">'
                . '<a href="#" class="delete-link text-danger" style="cursor:pointer;" title="' . h(t('common', 'delete')) . '">'
                . '<i class="fas fa-trash-alt fa-fw"></i></a>'
                . '</form>';
        }

        $actions = '<div class="d-flex flex-wrap align-items-center">'
            . '<a href="' . url_for('/inspector/preliminary_weight/view.php?id=' . $id) . '"'
            . ' class="text-info mr-2" style="cursor:pointer;" title="' . h(t('common', 'view')) . '">'
            . '<i class="fas fa-eye fa-fw"></i></a>'
            . '<a href="' . url_for('/inspector/notification/risk_result.php?id=' . $notification_id) . '"'
            . ' class="text-primary mr-2" style="cursor:pointer;" title="' . h(t('preliminary_weight', 'risk_assessment')) . '">'
            . '<i class="fas fa-chart-line fa-fw"></i></a>'
            . $edit_delete_actions
            . '</div>';

        $data[] = [
            'id' => $id,
            'notification_id' => $notification_id,
            'assessment_date' => preliminary_render_text($row['assessment_date'] ?? null),
            'vessel_name' => preliminary_render_text($row['vessel_name'] ?? null, 40),
            'registry_no' => preliminary_render_text($row['registry_no'] ?? null),
            'importer_names' => preliminary_render_text($row['importer_names'] ?? null, 60),
            'cc_weight_kg' => preliminary_render_weight($row['cc_weight_kg'] ?? null),
            'estimated_weight_kg' => preliminary_render_weight($row['estimated_weight_kg'] ?? null),
            'excess_weight_kg' => preliminary_render_weight($row['excess_weight_kg'] ?? null),
            'excess_percent' => $excess_percent_html,
            'assessor_names' => preliminary_render_text($row['assessor_names'] ?? null, 60),
            'remark' => preliminary_render_text($row['remark'] ?? null, 60),
            'actions' => $actions,
            'row_class' => $row_class,
        ];
    }

    respond_preliminary_weight([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data
    ]);
} catch (Throwable $exception) {
    respond_preliminary_weight_error($draw, 'Preliminary weight data query failed', 500, $exception);
}
