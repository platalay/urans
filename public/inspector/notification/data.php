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

function respond_notification_data(array $payload, int $status_code = 200): void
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
        error_log(
            '[NOTIFICATION_DATATABLE_JSON] '
            . json_last_error_msg()
        );

        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"JSON encoding failed."}';
    }

    echo $json;
    exit;
}

function respond_notification_error(int $draw, string $log_message, int $status_code = 500, ?Throwable $exception = null): void {
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    respond_notification_data([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => 'Unable to load notification data.'
    ], $status_code);
}

function render_activity_badge(string $activity_type): string {
    if ($activity_type === 'TRANSSHIPMENT') {
        return '<span class="badge badge-primary">' . h(t('notification', 'transshipment')) . '</span>';
    }

    if ($activity_type === 'ICE_SUPPLY') {
        return '<span class="badge badge-info">' . h(t('notification', 'ice_supply')) . '</span>';
    }

    return '<span class="badge badge-secondary">' . h(t('notification', 'other')) . '</span>';
}

function get_transhipment_state(int $control_count, int $port_count): string {
    if ($control_count <= 0) {
        return 'pending';
    }

    if ($port_count > 0 && $control_count < $port_count) {
        return 'partial';
    }

    return 'complete';
}

function render_transhipment_badge(int $notification_id, int $control_count, int $port_count, bool $can_manage): string {
    $state = get_transhipment_state($control_count, $port_count);
    $badge_class = 'badge-secondary';
    $icon_class = 'fa-clock';
    $label = t('notification', 'transhipment_pending');

    if ($state === 'partial') {
        $badge_class = 'badge-warning';
        $icon_class = 'fa-hourglass-half';
        $label = t('notification', 'transhipment_partial');
    } elseif ($state === 'complete') {
        $badge_class = 'badge-success';
        $icon_class = 'fa-check-circle';
        $label = t('notification', 'transhipment_complete');
    }

    $content = '<i class="fas ' . $icon_class . '"></i> ' . h($label);
    if (!$can_manage) {
        return '<span class="badge ' . $badge_class . '">' . $content . '</span>';
    }

    $url = url_for('/transhipment_controls/create.php?notification_id=' . urlencode((string) $notification_id) . '&return_to=notification_list');
    $tooltip = t('notification', $state === 'pending' ? 'transhipment_add_tooltip' : 'transhipment_manage_tooltip');

    return '<a href="' . h($url) . '" class="badge ' . $badge_class . '" title="' . h($tooltip) . '">' . $content . '</a>';
}

function render_risk_badge(array $row, bool $is_complete): string {
    if (is_operational_records_read_only()) {
        $level = in_array($row['risk_status'], ['HIGH', 'MEDIUM', 'LOW'], true) ? strtolower($row['risk_status']) : 'pending';
        $colors = ['high' => 'danger', 'medium' => 'warning', 'low' => 'success', 'pending' => 'secondary'];
        return '<span class="badge badge-' . $colors[$level] . '">' . h(t('notification', $level)) . '</span>';
    }
    if (!$is_complete) {
        return '<span class="badge badge-secondary"><i class="fas fa-clock"></i> ' . h(t('notification', 'pending')) . '</span>';
    }

    $risk_url = url_for('/inspector/notification/risk_result.php?id=' . urlencode((string) $row['id']));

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

function render_weight_badge(int $notification_id, bool $has_weight): string {
    $url = url_for('/inspector/preliminary_weight/add.php?notification_id=' . urlencode((string) $notification_id));
    $badge_class = $has_weight ? 'badge-success' : 'badge-secondary';
    $icon_class = $has_weight ? 'fa-check-circle' : 'fa-clock';
    $label = $has_weight ? t('notification', 'done') : t('notification', 'pending');

    if (is_operational_records_read_only()) {
        return '<span class="badge ' . $badge_class . '"><i class="fas ' . $icon_class . '"></i> ' . h($label) . '</span>';
    }
    return '<a href="' . h($url) . '" class="badge ' . $badge_class . '"><i class="fas ' . $icon_class . '"></i> ' . h($label) . '</a>';
}

function render_port_badge(int $notification_id, bool $has_port): string {
    $url = url_for('/inspector/notification_port/add.php?notification_id=' . urlencode((string) $notification_id));
    $badge_class = $has_port ? 'badge-success' : 'badge-secondary';
    $icon_class = $has_port ? 'fa-check-circle' : 'fa-clock';
    $label = $has_port ? t('notification', 'done') : t('notification', 'pending');

    if (is_operational_records_read_only()) {
        return '<span class="badge ' . $badge_class . '"><i class="fas ' . $icon_class . '"></i> ' . h($label) . '</span>';
    }
    return '<a href="' . h($url) . '" class="badge ' . $badge_class . '"><i class="fas ' . $icon_class . '"></i> ' . h($label) . '</a>';
}

function render_notification_status_badge(string $notification_status, bool $is_complete): string {
    if ($notification_status === 'CANCELLED') {
        return '<span class="badge badge-dark"><i class="fas fa-ban"></i> ' . h(t('notification', 'cancelled')) . ' (CANCELLED)</span>';
    }

    if ($notification_status === 'COMPLETED') {
        return '<span class="badge badge-success"><i class="fas fa-check-circle"></i> ' . h(t('notification', 'complete')) . ' (COMPLETED)</span>';
    }

    return '<span class="badge badge-primary"><i class="fas fa-circle"></i> ' . h(t('notification', 'active')) . ' (ACTIVE)</span>';
}

function render_action_buttons(array $row): string {
    global $input;
    $notification_id = (int) ($row['id'] ?? 0);
    $notification_status = strtoupper((string) ($row['notification_status'] ?? 'ACTIVE'));
    $has_weight = (int) ($row['has_weight'] ?? 0) === 1;
    $has_port = (int) ($row['has_port'] ?? 0) === 1;

    $view_url = url_for('/inspector/notification/view.php?id=' . urlencode((string) $notification_id));
    if (is_operational_records_read_only() && ($input['records'] ?? '') === 'risk') {
        $view_url = url_for('/inspector/notification/risk_result.php?id=' . urlencode((string) $notification_id));
    }
    if (is_operational_records_read_only() || $notification_status === 'CANCELLED' || $notification_status === 'COMPLETED') {
        return '
            <div class="d-flex flex-wrap align-items-center">
                <a href="' . h($view_url) . '"
                   class="text-secondary me-2"
                   style="cursor:pointer;"
                   title="' . h(t('notification', 'view')) . '">
                    <i class="fas fa-eye fa-fw"></i>
                </a>
            </div>
        ';
    }

    $edit_url = url_for('/inspector/notification/edit.php?id=' . urlencode((string) $notification_id));
    $action_url = url_for('/inspector/notification/delete.php');
    $complete_url = url_for('/inspector/notification/complete.php');

    $cancel_and_delete_html = '';
    if (!$has_weight && !$has_port) {
        $cancel_and_delete_html = '
            <form method="post"
                  action="' . h($action_url) . '"
                  class="d-inline cancel-form me-2">
                ' . csrf_field() . '
                <input type="hidden" name="id" value="' . h((string) $notification_id) . '">
                <input type="hidden" name="operation" value="cancel">
                <button type="submit"
                        class="text-danger btn btn-link p-0 m-0 align-baseline"
                        title="' . h(t('notification', 'cancel_notification_tooltip')) . '">
                    <i class="fas fa-ban fa-fw"></i>
                </button>
            </form>

            <form method="post"
                  action="' . h($action_url) . '"
                  class="d-inline delete-form">
                ' . csrf_field() . '
                <input type="hidden" name="id" value="' . h((string) $notification_id) . '">
                <input type="hidden" name="operation" value="delete">
                <button type="submit"
                        class="text-danger btn btn-link p-0 m-0 align-baseline"
                        title="' . h(t('notification', 'delete')) . '">
                    <i class="fas fa-trash-alt fa-fw"></i>
                </button>
            </form>
        ';
    }

    $complete_html = '';
    if ($has_weight && $has_port) {
        $complete_html = '
            <form method="post"
                  action="' . h($complete_url) . '"
                  class="d-inline complete-form">
                ' . csrf_field() . '
                <input type="hidden" name="id" value="' . h((string) $notification_id) . '">
                <button type="submit"
                        class="text-success btn btn-link p-0 m-0 align-baseline"
                        title="' . h(t('notification', 'complete_notification_tooltip')) . '">
                    <i class="fas fa-check-circle fa-fw"></i>
                </button>
            </form>
        ';
    }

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

            ' . $cancel_and_delete_html . '
            ' . $complete_html . '
        </div>
    ';
}

try {
    if (
        !isset($session)
        || !$session->is_logged_in()
        || !in_array($session->role ?? '', ['inspector', 'admin'], true)
    ) {
        respond_notification_error(
            $draw,
            'Inspector notification data endpoint unauthorized access',
            401
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();

    $start = (int) ($input['start'] ?? 0);
    $length = (int) ($input['length'] ?? 25);
    $length = $length > 100 ? 100 : $length;

    if ($start < 0) {
        $start = 0;
    }

    if ($length < 1) {
        $length = 25;
    }

    $search = trim((string) ($input['search']['value'] ?? ''));

    $orderable_columns_inner = [
        0 => 'n.notification_date',
        1 => 'n.notification_time',
        2 => 'n.vessel_name',
        3 => 'n.registry_no'
    ];

    $orderable_columns_outer = [
        0 => 'page_rows.notification_date',
        1 => 'page_rows.notification_time',
        2 => 'page_rows.vessel_name',
        3 => 'page_rows.registry_no'
    ];

    $order_column_index = (int) ($input['order'][0]['column'] ?? -1);
    $order_direction = strtoupper((string) ($input['order'][0]['dir'] ?? 'DESC'));

    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'DESC';
    }

    $order_column_inner = $orderable_columns_inner[$order_column_index] ?? 'n.id';
    $order_column_outer = $orderable_columns_outer[$order_column_index] ?? 'page_rows.id';

    $where_sql = '';
    $search_params = [];

    if ($search !== '') {
        $where_sql = "
            WHERE (
                n.vessel_name LIKE :search_vessel_name
                OR n.registry_no LIKE :search_registry_no
                OR n.activity_type LIKE :search_activity_type
                OR n.risk_status LIKE :search_risk_status
                OR n.notification_date LIKE :search_notification_date
                OR n.notification_time LIKE :search_notification_time
                OR EXISTS (
                    SELECT 1
                    FROM notification_species ns_search
                    INNER JOIN ref_species rs_search
                        ON rs_search.id = ns_search.species_id
                    WHERE ns_search.notification_id = n.id
                      AND rs_search.th_name LIKE :search_species
                )
            )
        ";

        $search_like = '%' . $search . '%';
        $search_params = [
            ':search_vessel_name' => $search_like,
            ':search_registry_no' => $search_like,
            ':search_activity_type' => $search_like,
            ':search_risk_status' => $search_like,
            ':search_notification_date' => $search_like,
            ':search_notification_time' => $search_like,
            ':search_species' => $search_like
        ];
    }

    $sql_total = "
        SELECT COUNT(*)
        FROM notifications
    ";

    $stmt_total = $database->prepare($sql_total);
    $stmt_total->execute();
    $records_total = (int) $stmt_total->fetchColumn();

    if ($search === '') {
        $records_filtered = $records_total;
    } else {
        $sql_filtered = "
            SELECT COUNT(*)
            FROM notifications n
            {$where_sql}
        ";

        $stmt_filtered = $database->prepare($sql_filtered);

        foreach ($search_params as $param => $value) {
            $stmt_filtered->bindValue($param, $value, PDO::PARAM_STR);
        }

        $stmt_filtered->execute();
        $records_filtered = (int) $stmt_filtered->fetchColumn();
    }

    $v2_reference = VesselRiskFeature::LIVE_ENABLED ? 'n.vessel_risk_reference_at' : 'NULL';
    $v2_snapshot = VesselRiskFeature::LIVE_ENABLED ? 'vrs.request_snapshot_json IS NOT NULL' : '0';
    $sql_data = "
        SELECT
            page_rows.id,
            page_rows.vessel_master_id,
            page_rows.vessel_name,
            page_rows.registry_no,
            page_rows.activity_type,
            page_rows.risk_status,
            page_rows.vessel_risk_revision,
            page_rows.vessel_risk_reference_at,
            vrs.assessment_status AS vessel_risk_status,
            {$v2_snapshot} AS vessel_risk_has_snapshot,
            vra.final_level AS vessel_risk_level,
            page_rows.notification_status,
            page_rows.notification_date,
            page_rows.notification_time,
            COALESCE(np_counts.port_count, 0) AS port_count,
            COALESCE(tc_counts.control_count, 0) AS control_count,
            EXISTS (
                SELECT 1
                FROM notification_preliminary_weight pw
                WHERE pw.notification_id = page_rows.id
            ) AS has_weight,
            EXISTS (
                SELECT 1
                FROM notification_port np
                WHERE np.notification_id = page_rows.id
            ) AS has_port
        FROM (
            SELECT
                n.id,
                n.vessel_master_id,
                n.vessel_name,
                n.registry_no,
                n.activity_type,
                n.risk_status,
                n.vessel_risk_revision,
                {$v2_reference} AS vessel_risk_reference_at,
                n.notification_status,
                n.notification_date,
                n.notification_time
            FROM notifications n
            {$where_sql}
            ORDER BY {$order_column_inner} {$order_direction}, n.id DESC
            LIMIT :start, :length
        ) AS page_rows
        LEFT JOIN vessel_risk_status vrs ON vrs.notification_id = page_rows.id AND vrs.request_token = page_rows.vessel_risk_revision
        LEFT JOIN vessel_risk_assessments vra ON vra.id = vrs.assessment_id
            AND vra.notification_id = page_rows.id AND vrs.assessment_status = 'READY'
        LEFT JOIN (
            SELECT
                notification_id,
                COUNT(*) AS port_count
            FROM notification_port
            GROUP BY notification_id
        ) np_counts
            ON np_counts.notification_id = page_rows.id
        LEFT JOIN (
            SELECT
                notification_id,
                COUNT(*) AS control_count
            FROM transhipment_controls
            GROUP BY notification_id
        ) tc_counts
            ON tc_counts.notification_id = page_rows.id
        ORDER BY {$order_column_outer} {$order_direction}, page_rows.id DESC
    ";

    $stmt_data = $database->prepare($sql_data);

    foreach ($search_params as $param => $value) {
        $stmt_data->bindValue($param, $value, PDO::PARAM_STR);
    }

    $stmt_data->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt_data->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt_data->execute();

    $rows = $stmt_data->fetchAll(PDO::FETCH_ASSOC);

    $highlight_id = (string) ($input['highlight_id'] ?? '');
    $data = [];

    foreach ($rows as $row) {
        $has_weight = (int) $row['has_weight'] === 1;
        $has_port = (int) $row['has_port'] === 1;
        $is_complete = $has_weight && $has_port;
        $notification_status = strtoupper((string) ($row['notification_status'] ?? 'ACTIVE'));

        $item = [
            'notification_date' => h((string) $row['notification_date']),
            'notification_time' => h((string) $row['notification_time']),
            'vessel_name' => h((string) $row['vessel_name']),
            'registry_no' => h((string) $row['registry_no']),
            'activity_html' => render_activity_badge((string) $row['activity_type']),
            'vessel_risk_html' => '<a href="' . h(url_for('/inspector/notification/view.php?id=' . (int) $row['id'] . '#vessel-risk')) . '">'
                . h(t('notification', $row['vessel_risk_level'] !== null
                    ? 'vr_level_' . strtolower($row['vessel_risk_level'])
                    : ($row['vessel_risk_status'] === null ? ($row['vessel_risk_revision'] === null ? 'vr_not_assessed'
                        : ($row['vessel_risk_reference_at'] !== null ? 'vr_status_unavailable_no_snapshot' : 'vr_status_pending'))
                        : (VesselRiskFeature::LIVE_ENABLED && $row['vessel_risk_reference_at'] !== null
                            && $row['vessel_risk_status'] === 'PENDING' && !(bool) $row['vessel_risk_has_snapshot']
                            ? 'vr_status_unavailable_no_snapshot'
                            : (in_array($row['vessel_risk_status'], ['PENDING', 'FAILED'], true)
                            ? 'vr_status_' . strtolower($row['vessel_risk_status']) : 'vr_status_unavailable'))))) . '</a>',
            'risk_html' => render_risk_badge($row, $is_complete),
            'weight_html' => render_weight_badge((int) $row['id'], $has_weight),
            'port_html' => render_port_badge((int) $row['id'], $has_port),
            'transhipment_html' => render_transhipment_badge(
                (int) $row['id'],
                (int) ($row['control_count'] ?? 0),
                (int) ($row['port_count'] ?? 0),
                !is_operational_records_read_only() && !in_array($notification_status, ['CANCELLED', 'COMPLETED'], true)
            ),
            'status_html' => render_notification_status_badge($notification_status, $is_complete),
            'actions_html' => render_action_buttons($row),
            'DT_RowId' => 'row-' . (int) $row['id']
        ];

        if ($highlight_id !== '' && $highlight_id === (string) $row['id']) {
            $item['DT_RowClass'] = 'table-warning';
        }

        $data[] = $item;
    }

    respond_notification_data([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data
    ]);
} catch (Throwable $exception) {
    error_log(
        '[NOTIFICATION_DATATABLE] '
        . get_class($exception)
        . ' | File: ' . $exception->getFile()
        . ' | Line: ' . $exception->getLine()
        . ' | Message: ' . $exception->getMessage()
    );

    respond_notification_data([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => get_class($exception)
            . ': '
            . $exception->getMessage()
            . ' at line '
            . $exception->getLine()
    ], 500);
}
