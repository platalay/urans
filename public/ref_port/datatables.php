<?php

ini_set('display_errors', '0');
ini_set('html_errors', '0');
ob_start();

define('SKIP_INACTIVE_TIMEOUT_ENFORCEMENT', true);
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';
require_once ROOT_PATH . '/private/helpers/ref_port_license.php';

function ref_port_datatable_respond(array $payload, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function ref_port_actions(array $references, string $source_id, bool $can_add): string
{
    $actions = '';
    foreach ($references as $row) {
        $id = (string) $row['id'];
        $active = (int) $row['is_active'] === 1;
        $action = $active ? 'deactivate' : 'reactivate';
        $label = $active ? t('ref_port', 'deactivate') : t('ref_port', 'reactivate');
        $actions .= '<div class="d-flex align-items-center">'
            . '<a href="#" class="js-open-view-port-modal text-info mr-2" data-id="' . h($id) . '" title="' . h(t('ref_port', 'view_port')) . '" aria-label="' . h(t('ref_port', 'view_port')) . '"><i class="fas fa-eye fa-fw"></i></a>'
            . '<a href="#" class="js-toggle-port-status ' . ($active ? 'text-danger' : 'text-success') . '" data-id="' . h($id) . '" data-action="' . h($action) . '" title="' . h($label . ' (URANS)') . '"><i class="fas ' . ($active ? 'fa-ban' : 'fa-check-circle') . ' fa-fw"></i></a>'
            . '</div>';
    }
    if ($can_add) {
        $actions .= '<button type="button" class="btn btn-primary btn-sm js-add-source-port" data-source-id="' . h($source_id) . '">'
            . h(t('ref_port', 'add_to_urans')) . '</button>';
    }
    return $actions;
}

function ref_port_reference_values(array $references, string $column): string
{
    $values = [];
    foreach ($references as $row) {
        $value = trim((string) ($row[$column] ?? ''));
        if ($value !== '' && !in_array($value, $values, true)) {
            $values[] = $value;
        }
    }
    return implode(', ', $values);
}

$input = $_POST ?: $_GET;
$draw = (int) ($input['draw'] ?? 0);

try {
    if (!isset($session) || !$session->is_logged_in() || (string) ($session->role ?? '') !== 'admin') {
        ref_port_datatable_respond(['draw' => $draw, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => [], 'error' => t('common', 'unauthorized')], 401);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_activity'] = time();
    }

    $database = Database::connect();
    $references = $database->query('SELECT id, port_name_th, port_name_en, license_no, pipo_center, operator_name, phone_number, province, port_activity_type, is_active, created_at, updated_at FROM ref_port ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $by_license = ref_port_index_by_license($references);

    $repository = PortAuditPortRepository::connect();
    $source_rows = $repository->getPortMasterRows();
    $summary = ref_port_match_summary($source_rows, $references);
    $total = count($source_rows);
    $search = ref_port_license_key((string) ($input['search']['value'] ?? ''));
    $status = (string) ($input['source_status'] ?? '');
    $province = ref_port_license_key((string) ($input['province'] ?? ''));
    $activity = ref_port_license_key((string) ($input['port_activity_type'] ?? ''));
    $rows = [];
    foreach ($source_rows as $source) {
        $license = (string) ($source['license_no'] ?? '');
        $matches = ref_port_source_references($by_license, $license);
        $usedat = (string) ($source['usedat'] ?? '');
        if (($status === 'using' || $status === 'not using') && $usedat !== $status) {
            continue;
        }
        if ($status === 'other' && in_array($usedat, ['using', 'not using'], true)) {
            continue;
        }
        if (($province !== '' && ref_port_license_key((string) ($source['province_name'] ?? '')) !== $province)
            || ($activity !== '' && ref_port_license_key((string) ($source['port_type_name'] ?? '')) !== $activity)) {
            continue;
        }
        $search_text = (string) ($source['name'] ?? '') . ' ' . $license . ' '
            . (string) ($source['province_name'] ?? '') . ' ' . (string) ($source['port_type_name'] ?? '');
        foreach ($matches as $reference) {
            foreach (['port_name_th', 'port_name_en', 'pipo_center', 'operator_name', 'phone_number', 'province', 'port_activity_type'] as $column) {
                $search_text .= ' ' . (string) ($reference[$column] ?? '');
            }
        }
        if ($search !== '' && mb_strpos(ref_port_license_key($search_text), $search) === false) {
            continue;
        }
        $rows[] = [
            'source' => $source,
            'matches' => $matches,
            'operator_name' => ref_port_reference_values($matches, 'operator_name'),
            'province' => (string) ($source['province_name'] ?? ''),
            'port_activity_type' => (string) ($source['port_type_name'] ?? ''),
            'updated_at' => ref_port_reference_values(array_map(static function (array $reference): array {
                $reference['updated_at'] = $reference['updated_at'] ?: $reference['created_at'];
                return $reference;
            }, $matches), 'updated_at'),
        ];
    }

    $filtered = count($rows);
    $order = (int) ($input['order'][0]['column'] ?? 1);
    $direction = strtolower((string) ($input['order'][0]['dir'] ?? 'asc')) === 'desc' ? -1 : 1;
    usort($rows, static function (array $a, array $b) use ($order, $direction): int {
        $columns = [0 => 'id', 1 => 'name', 2 => 'license_no'];
        $ref_columns = [3 => 'operator_name', 4 => 'province', 5 => 'port_activity_type', 7 => 'updated_at'];
        if (isset($columns[$order])) {
            $left = (string) ($a['source'][$columns[$order]] ?? '');
            $right = (string) ($b['source'][$columns[$order]] ?? '');
        } elseif (isset($ref_columns[$order])) {
            $left = $a[$ref_columns[$order]];
            $right = $b[$ref_columns[$order]];
        } else {
            $left = (string) count($a['matches']);
            $right = (string) count($b['matches']);
        }
        $comparison = strnatcasecmp($left, $right) * $direction;
        return $comparison !== 0 ? $comparison : strnatcmp((string) $a['source']['id'], (string) $b['source']['id']);
    });

    $start = max(0, (int) ($input['start'] ?? 0));
    $length = min(100, max(1, (int) ($input['length'] ?? 25)));
    $data = [];
    foreach (array_slice($rows, $start, $length) as $row) {
        $source = $row['source'];
        $matches = $row['matches'];
        $has_license = ref_port_license_key((string) ($source['license_no'] ?? '')) !== '';
        $usedat = (string) ($source['usedat'] ?? '');
        if ($usedat === 'using' || $usedat === 'not using') {
            $status_badge = '<span class="badge badge-' . ($usedat === 'using' ? 'success' : 'secondary') . '">'
                . h(t('ref_port', $usedat === 'using' ? 'source_using' : 'source_not_using')) . '</span>';
        } else {
            $status_badge = h(t('ref_port', 'source_other') . ': ' . ($usedat !== '' ? $usedat : '-'));
        }
        $presence = $has_license ? ($matches ? 'in_urans' : 'not_in_urans') : 'license_unknown';
        $data[] = [
            'id' => h((string) $source['id']),
            'port_name_th' => h((string) ($source['name'] ?? '')),
            'license_no' => h($has_license ? (string) $source['license_no'] : '-'),
            'operator_name' => h($row['operator_name'] ?: '-'),
            'province' => h($row['province'] ?: '-'),
            'port_activity_type' => h($row['port_activity_type'] ?: '-'),
            'status' => $status_badge,
            'updated_at' => h($row['updated_at'] ?: '-'),
            'presence' => h(t('ref_port', $presence)),
            'actions' => ref_port_actions($matches, (string) $source['id'], ref_port_source_can_add((string) $session->role, $source['license_no'] ?? null, $matches, $source['province_id'], $source['usedat'] ?? null)),
        ];
    }
    ref_port_datatable_respond(['draw' => $draw, 'recordsTotal' => $total, 'recordsFiltered' => $filtered, 'data' => $data, 'summary' => $summary]);
} catch (Throwable $exception) {
    error_log('Ref port datatable query failed | ' . $exception->getMessage());
    ref_port_datatable_respond(['draw' => $draw, 'recordsTotal' => 0, 'recordsFiltered' => 0, 'data' => [], 'error' => t('ref_port', 'load_failed')], 500);
}
