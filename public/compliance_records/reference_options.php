<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

header('Content-Type: application/json; charset=utf-8');

require_login();

$current_role = (string)($session->role ?? '');
if (!CompliancePermissionService::canCreate($current_role)) {
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'message' => t('compliance', 'no_permission'),
        'notifications' => [],
        'transhipment_controls' => [],
    ]);
    exit;
}

$vessel_master_id = filter_input(INPUT_GET, 'vessel_master_id', FILTER_VALIDATE_INT);
$notification_id = filter_input(INPUT_GET, 'notification_id', FILTER_VALIDATE_INT);

if ($vessel_master_id === false || $vessel_master_id === null || $vessel_master_id <= 0) {
    echo json_encode([
        'ok' => true,
        'message' => '',
        'notifications' => [],
        'transhipment_controls' => [],
    ]);
    exit;
}

VesselLicenseStatusService::syncForVessel($database, (int) $vessel_master_id, 'compliance_reference_options');
if (!VesselLicenseStatusService::hasActiveLicenseWithValidExpiry($database, (int) $vessel_master_id)) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'message' => t('compliance', 'active_vessel_license_required'),
        'notifications' => [],
        'transhipment_controls' => [],
    ]);
    exit;
}

$vessel_stmt = $database->prepare('SELECT id FROM vessel_master WHERE id = :id AND deleted_at IS NULL LIMIT 1');
$vessel_stmt->bindValue(':id', (int)$vessel_master_id, PDO::PARAM_INT);
$vessel_stmt->execute();
$vessel_exists = (bool)$vessel_stmt->fetch(PDO::FETCH_ASSOC);

if (!$vessel_exists) {
    http_response_code(422);
    echo json_encode([
        'ok' => false,
        'message' => t('compliance', 'invalid_vessel'),
        'notifications' => [],
        'transhipment_controls' => [],
    ]);
    exit;
}

$resolved_notification_id = null;
if ($notification_id !== false && $notification_id !== null && $notification_id > 0) {
    $notify_stmt = $database->prepare('SELECT id, vessel_master_id FROM notifications WHERE id = :id LIMIT 1');
    $notify_stmt->bindValue(':id', (int)$notification_id, PDO::PARAM_INT);
    $notify_stmt->execute();
    $notification_row = $notify_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$notification_row || (int)$notification_row['vessel_master_id'] !== (int)$vessel_master_id) {
        http_response_code(422);
        echo json_encode([
            'ok' => false,
            'message' => t('compliance', 'invalid_notification_reference'),
            'notifications' => [],
            'transhipment_controls' => [],
        ]);
        exit;
    }

    $resolved_notification_id = (int)$notification_row['id'];
}

$notifications = ComplianceRecordService::fetchNotificationsByVessel($database, (int)$vessel_master_id);
$transhipment_controls = ComplianceRecordService::fetchTranshipmentControlsByVessel(
    $database,
    (int)$vessel_master_id,
    $resolved_notification_id
);

$notification_options = [];
foreach ($notifications as $notification) {
    $label_parts = [];
    $label_parts[] = '#' . (int)$notification['id'];
    if (!empty($notification['notification_date'])) {
        $label_parts[] = (string)$notification['notification_date'];
    }
    if (!empty($notification['activity_type'])) {
        $label_parts[] = (string)$notification['activity_type'];
    }
    if (!empty($notification['notification_status'])) {
        $label_parts[] = (string)$notification['notification_status'];
    }
    if (!empty($notification['registry_no'])) {
        $label_parts[] = (string)$notification['registry_no'];
    }

    $notification_options[] = [
        'id' => (int)$notification['id'],
        'label' => implode(' | ', $label_parts),
    ];
}

$transhipment_options = [];
foreach ($transhipment_controls as $control) {
    $port_name = trim((string)($control['port_name_snapshot'] ?? ''));
    if ($port_name === '') {
        $port_name = trim((string)($control['port_raw_text'] ?? ''));
    }

    $label_parts = [];
    $label_parts[] = '#' . (int)$control['id'];
    if (!empty($control['control_date'])) {
        $label_parts[] = (string)$control['control_date'];
    }
    if ($port_name !== '') {
        $label_parts[] = $port_name;
    }
    if (!empty($control['control_status'])) {
        $label_parts[] = (string)$control['control_status'];
    }

    $transhipment_options[] = [
        'id' => (int)$control['id'],
        'notification_id' => (int)$control['notification_id'],
        'label' => implode(' | ', $label_parts),
    ];
}

echo json_encode([
    'ok' => true,
    'message' => '',
    'notifications' => $notification_options,
    'transhipment_controls' => $transhipment_options,
]);
