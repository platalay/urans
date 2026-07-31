<?php

function dashboard_count_table($table)
{
    global $database;

    $allowed_tables = [
        'users',
        'notifications',
        'audit_logs',
    ];

    if (!in_array($table, $allowed_tables, true)) {
        return 0;
    }

    $sql = "SELECT COUNT(*) AS total FROM {$table}";
    $stmt = $database->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return (int)($row['total'] ?? 0);
}

function dashboard_count_today($table, $date_column = 'created_at')
{
    global $database;

    $allowed_tables = [
        'notifications',
        'audit_logs',
    ];

    $allowed_date_columns = [
        'created_at',
        'updated_at',
        'notification_date',
    ];

    if (
        !in_array($table, $allowed_tables, true) ||
        !in_array($date_column, $allowed_date_columns, true)
    ) {
        return 0;
    }

    $extra_where = '';
    if ($table === 'notifications') {
        $extra_where = " AND COALESCE(UPPER(notification_status), 'ACTIVE') <> 'CANCELLED'";
    }

    $sql = "SELECT COUNT(*) AS total
            FROM {$table}
            WHERE DATE({$date_column}) = CURDATE(){$extra_where}";

    $stmt = $database->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return (int)($row['total'] ?? 0);
}

function dashboard_today_logins()
{
    global $database;

    $sql = "SELECT COUNT(*) AS total
            FROM audit_logs
            WHERE action = 'login'
              AND DATE(created_at) = CURDATE()";

    $stmt = $database->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return (int)($row['total'] ?? 0);
}

function dashboard_finished_notifications_today()
{
    global $database;

    $sql = "SELECT COUNT(DISTINCT n.id) AS total
            FROM notifications n
            WHERE DATE(n.notification_date) = CURDATE()
                            AND COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'
              AND EXISTS (
                  SELECT 1
                  FROM notification_preliminary_weight pw
                  WHERE pw.notification_id = n.id
              )
              AND EXISTS (
                  SELECT 1
                  FROM notification_port np
                  WHERE np.notification_id = n.id
              )";

    $stmt = $database->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return (int)($row['total'] ?? 0);
}

function dashboard_risk_notifications_today($risk_status)
{
    global $database;

    $allowed_status = ['HIGH', 'MEDIUM', 'LOW'];

    if (!in_array($risk_status, $allowed_status, true)) {
        return 0;
    }

    $sql = "SELECT COUNT(*) AS total
            FROM notifications
            WHERE risk_status = ?
                            AND COALESCE(UPPER(notification_status), 'ACTIVE') <> 'CANCELLED'
              AND DATE(notification_date) = CURDATE()";

    $stmt = $database->prepare($sql);
    $stmt->execute([$risk_status]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return (int)($row['total'] ?? 0);
}


function dashboard_total_vessels()
{
    global $database;

    $sql = "SELECT COUNT(*) AS total
            FROM vessel_master
            WHERE is_active = 1
              AND deleted_at IS NULL";

    $stmt = $database->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return (int)($row['total'] ?? 0);
}

function dashboard_active_vessels_by_months($months)
{
    global $database;

    $allowed_months = [3, 6];

    if (!in_array((int)$months, $allowed_months, true)) {
        return 0;
    }

    $sql = "SELECT COUNT(DISTINCT vessel_master_id) AS total
            FROM notifications
            WHERE vessel_master_id IS NOT NULL
              AND notification_date >= DATE_SUB(CURDATE(), INTERVAL {$months} MONTH)";

    $stmt = $database->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return (int)($row['total'] ?? 0);
}

function dashboard_vessel_master_last_update()
{
    global $database;

    $sql = "SELECT MAX(updated_at) AS last_update
            FROM vessel_master
            WHERE is_active = 1
              AND deleted_at IS NULL";

    $stmt = $database->query($sql);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (empty($row['last_update'])) {
        return '-';
    }

    return date('Y-m-d', strtotime($row['last_update']));
}


$role = $session->role ?? '';

$overview_file = __DIR__ . '/overview/default.php';

if (in_array($role, [
    'superuser',
    'admin',
    'inspector',
    'liaison',
    'neighboring',
    'international',
    'executive'
], true)) {
    $overview_file = __DIR__ . '/overview/' . $role . '.php';
}

require $overview_file;