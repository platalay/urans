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

$draw = (int)($input['draw'] ?? 0);

function compliance_data_respond(array $payload, int $status_code = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status_code);
    header('Content-Type: application/json; charset=utf-8');

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) {
        $json = '{"draw":0,"recordsTotal":0,"recordsFiltered":0,"data":[],"error":"Unable to load compliance records."}';
    }

    echo $json;
    exit;
}

function compliance_data_error(int $draw, string $log_message, string $user_message, int $status_code = 500, ?Throwable $exception = null): void
{
    if ($exception !== null) {
        error_log($log_message . ' | ' . $exception->getMessage());
    } else {
        error_log($log_message);
    }

    compliance_data_respond([
        'draw' => $draw,
        'recordsTotal' => 0,
        'recordsFiltered' => 0,
        'data' => [],
        'error' => $user_message,
    ], $status_code);
}

try {
    if (!isset($session) || !$session->is_logged_in() || !CompliancePermissionService::canView($session->role ?? '')) {
        compliance_data_error($draw, 'Compliance datatable unauthorized access', t('compliance', 'no_permission'), 401);
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();
    if (!ComplianceRecordService::checkJoinIntegrity($database)) {
        compliance_data_error($draw, 'Compliance datatable data integrity error: required joins missing', t('compliance', 'data_integrity_error'), 500);
    }

    $filters = ComplianceRecordService::sanitizeListFilters($input);
    $current_role = (string)($session->role ?? '');
    $current_user_id = (int)($session->get_user_id() ?? 0);

    $start = max(0, (int)($input['start'] ?? 0));
    $length = (int)($input['length'] ?? 25);
    if ($length < 1) {
        $length = 25;
    }
    if ($length > 100) {
        $length = 100;
    }

    $orderable_columns = [
        0 => 'vcr.id',
        1 => 'vcr.record_date',
        2 => 'vm.vessel_name',
        3 => 'vm.registry_id',
        4 => 'COALESCE(vfc.country_name_en, vm.flag_country)',
        6 => 'rcrt.record_name_en',
        7 => 'vcr.source_agency',
        8 => 'vcr.fine_amount',
        9 => 'vcr.fine_currency',
        10 => 'vcr.case_status',
        14 => 'COALESCE(cu.full_name, cu.username)',
        15 => 'vcr.created_at',
    ];

    $order_column_index = (int)($input['order'][0]['column'] ?? 1);
    $order_direction = strtoupper((string)($input['order'][0]['dir'] ?? 'DESC'));
    if ($order_direction !== 'ASC' && $order_direction !== 'DESC') {
        $order_direction = 'DESC';
    }
    $order_sql = 'vcr.record_date DESC, vcr.id DESC';
    if (isset($orderable_columns[$order_column_index])) {
        $order_sql = $orderable_columns[$order_column_index] . ' ' . $order_direction . ', vcr.id DESC';
    }

    $params = [];
    $where_sql = ComplianceRecordService::buildListWhere($filters, $params);
    $from_sql = ComplianceRecordService::baseListFromSql();

    $records_total = (int)$database->query('SELECT COUNT(*) FROM vessel_compliance_records')->fetchColumn();

    if ($where_sql === '') {
        $records_filtered = $records_total;
    } else {
        $stmt_filtered = $database->prepare('SELECT COUNT(*) ' . $from_sql . $where_sql);
        ComplianceRecordService::bindParams($stmt_filtered, $params);
        $stmt_filtered->execute();
        $records_filtered = (int)$stmt_filtered->fetchColumn();
    }

    $sql = '
        SELECT
            vcr.id,
            vcr.record_date,
            vcr.record_group,
            vcr.source_agency,
            vcr.fine_amount,
            vcr.fine_currency,
            vcr.case_status,
            vcr.verification_status,
            vcr.calculated_severity,
            vcr.record_status,
            vcr.created_at,
            vcr.created_by,
            vm.vessel_name,
            vm.registry_id,
            vm.flag_country,
            vfc.country_name_th AS vessel_flag_country_th,
            vfc.country_name_en AS vessel_flag_country_en,
            rcrt.record_code,
            rcrt.record_name_th,
            rcrt.record_name_en,
            cu.full_name AS created_by_name,
            cu.username AS created_by_username
        ' . $from_sql . $where_sql . '
        ORDER BY ' . $order_sql . '
        LIMIT :start, :length
    ';

    $stmt_data = $database->prepare($sql);
    ComplianceRecordService::bindParams($stmt_data, $params);
    $stmt_data->bindValue(':start', $start, PDO::PARAM_INT);
    $stmt_data->bindValue(':length', $length, PDO::PARAM_INT);
    $stmt_data->execute();
    $rows = $stmt_data->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $lang = $_SESSION['lang'] ?? 'th';
    $data = [];
    foreach ($rows as $row) {
        $id = (int)($row['id'] ?? 0);
        $record_type_text = $lang === 'en' ? trim((string)($row['record_name_en'] ?? '')) : trim((string)($row['record_name_th'] ?? ''));
        if ($record_type_text === '') {
            $record_type_text = trim((string)($row['record_code'] ?? '-'));
        }

        $flag_country = $lang === 'en' ? trim((string)($row['vessel_flag_country_en'] ?? '')) : trim((string)($row['vessel_flag_country_th'] ?? ''));
        if ($flag_country === '') {
            $flag_country = trim((string)($row['flag_country'] ?? '-'));
        }
        if ($flag_country === '') {
            $flag_country = '-';
        }

        $created_by_label = trim((string)($row['created_by_name'] ?? ''));
        if ($created_by_label === '') {
            $created_by_label = trim((string)($row['created_by_username'] ?? '-'));
        }

        $actions = '<div class="text-nowrap">';
        $actions .= '<a class="btn btn-sm btn-info mr-1" href="' . h(url_for('/compliance_records/view.php?id=' . $id)) . '" title="' . h(t('compliance', 'view_record')) . '"><i class="fas fa-eye"></i></a>';

        if (CompliancePermissionService::canEditRecord($current_role, $row, $current_user_id)) {
            $actions .= '<a class="btn btn-sm btn-warning mr-1" href="' . h(url_for('/compliance_records/edit.php?id=' . $id)) . '" title="' . h(t('compliance', 'edit_record')) . '"><i class="fas fa-edit"></i></a>';
        }

        if (CompliancePermissionService::canCancelRecord($current_role, $row, $current_user_id) && (string)($row['record_status'] ?? '') === 'ACTIVE') {
            $actions .= '<form method="post" action="' . h(url_for('/compliance_records/cancel.php')) . '" class="d-inline js-compliance-cancel-form mr-1">' . csrf_field() . '<input type="hidden" name="id" value="' . h((string)$id) . '"><input type="hidden" name="cancel_reason" value=""><input type="hidden" name="confirm_action" value="0"><button type="submit" class="btn btn-sm btn-secondary" title="' . h(t('compliance', 'cancel_record')) . '"><i class="fas fa-ban"></i></button></form>';
        }

        if (CompliancePermissionService::canDeleteRecord($current_role) && (string)($row['record_status'] ?? '') !== 'DELETED') {
            $actions .= '<form method="post" action="' . h(url_for('/compliance_records/delete.php')) . '" class="d-inline js-compliance-delete-form">' . csrf_field() . '<input type="hidden" name="id" value="' . h((string)$id) . '"><input type="hidden" name="delete_reason" value=""><input type="hidden" name="confirm_action" value="0"><button type="submit" class="btn btn-sm btn-danger" title="' . h(t('compliance', 'delete_record')) . '"><i class="fas fa-trash-alt"></i></button></form>';
        }

        $actions .= '</div>';

        $data[] = [
            'id' => $id,
            'record_date' => h((string)($row['record_date'] ?? '-')),
            'vessel_name' => h((string)($row['vessel_name'] ?? '-')),
            'registry_number' => h((string)(($row['registry_id'] ?? '') !== '' ? $row['registry_id'] : '-')),
            'flag_country' => h($flag_country),
            'record_group_html' => ComplianceRecordService::renderBadge('group', (string)($row['record_group'] ?? '')),
            'record_type' => h($record_type_text),
            'source_agency' => h((string)(($row['source_agency'] ?? '') !== '' ? $row['source_agency'] : '-')),
            'fine_amount' => $row['fine_amount'] !== null && $row['fine_amount'] !== '' ? number_format((float)$row['fine_amount'], 2) : '-',
            'fine_currency' => h((string)(($row['fine_currency'] ?? '') !== '' ? $row['fine_currency'] : '-')),
            'case_status' => h((string)(($row['case_status'] ?? '') !== '' ? $row['case_status'] : '-')),
            'verification_status_html' => ComplianceRecordService::renderBadge('verification_status', (string)($row['verification_status'] ?? '')),
            'calculated_severity_html' => ComplianceRecordService::renderBadge('severity', (string)($row['calculated_severity'] ?? '')),
            'record_status_html' => ComplianceRecordService::renderBadge('record_status', (string)($row['record_status'] ?? '')),
            'created_by' => h($created_by_label !== '' ? $created_by_label : '-'),
            'created_at' => h((string)(($row['created_at'] ?? '') !== '' ? $row['created_at'] : '-')),
            'actions_html' => $actions,
        ];
    }

    compliance_data_respond([
        'draw' => $draw,
        'recordsTotal' => $records_total,
        'recordsFiltered' => $records_filtered,
        'data' => $data,
    ]);
} catch (Throwable $exception) {
    compliance_data_error($draw, 'Compliance datatable query failed', t('compliance', 'unable_load_records'), 500, $exception);
}