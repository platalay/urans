<?php

require_once __DIR__ . '/dashboard_shared_service.php';

$recent_activities_title = t('dashboard', 'recent_activities');
$recent_activities_columns = [];
$recent_activities_rows = [];

$role = dashboard_role();

if ($role === 'superuser' || $role === 'admin') {
    $recent_activities_columns = [
        t('dashboard', 'activity'),
        t('dashboard', 'user'),
        t('dashboard', 'target'),
        t('dashboard', 'time'),
    ];

    $recent_activities_rows = dashboard_rows(
        'SELECT action, username, target_table, created_at
         FROM audit_logs
         ORDER BY created_at DESC, id DESC
         LIMIT 10'
    );
} elseif ($role === 'inspector') {
    $recent_activities_title = t('dashboard', 'recent_pending_notifications');
    $recent_activities_columns = [
        t('dashboard', 'notification_id'),
        t('dashboard', 'date'),
        t('dashboard', 'vessel'),
        t('dashboard', 'activity_type'),
        t('dashboard', 'workflow_status'),
    ];

    $window = dashboard_notification_window_sql('n.notification_date', 180);

    $recent_activities_rows = dashboard_rows(
        "SELECT n.id, n.notification_date, n.vessel_name, n.activity_type,
                UPPER(COALESCE(notification_status, 'ACTIVE')) AS notification_status,
                UPPER(COALESCE(risk_status, 'PENDING')) AS risk_status
         FROM notifications n
         WHERE {$window['sql']}
           AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
         ORDER BY n.notification_date DESC, n.id DESC
         LIMIT 10",
        $window['params']
    );
} else {
    $recent_activities_title = t('dashboard', 'recent_liaison_activity');
    $recent_activities_columns = [
        t('dashboard', 'subject'),
        t('dashboard', 'data_type'),
        t('dashboard', 'status'),
        t('dashboard', 'time'),
    ];

    if ($role === 'liaison' || $role === 'neighboring' || $role === 'international' || $role === 'executive') {
        $recent_activities_rows = dashboard_rows(
            "SELECT subject, data_type, UPPER(COALESCE(status, 'NEW')) AS status, updated_at
             FROM data_correction_messages
             WHERE sender_user_id = :user_id
             ORDER BY updated_at DESC, id DESC
             LIMIT 10",
            [':user_id' => dashboard_user_id()]
        );
    }
}
