<?php

require_once __DIR__ . '/dashboard_shared_service.php';

if (!function_exists('dashboard_build_trend_series')) {
    function dashboard_build_trend_series($days, $dateColumn = 'notification_date', $table = 'notifications', $whereSql = '1=1', array $whereParams = [], $endDateOverride = '')
    {
        $days = max(7, min(730, (int) $days));
        $endDate = trim((string) $endDateOverride);
        if ($endDate === '') {
            $endDate = dashboard_notification_data_as_of();
        }

        if ($endDate === '') {
            return [[], []];
        }

        $startDate = date('Y-m-d', strtotime($endDate . ' -' . ($days - 1) . ' day'));
        if ($startDate === false) {
            return [[], []];
        }

        $sql = "SELECT {$dateColumn} AS report_date, COUNT(*) AS total
                FROM {$table}
                WHERE {$dateColumn} BETWEEN :trend_start_date AND :trend_end_date
                  AND {$whereSql}
                GROUP BY {$dateColumn}
                ORDER BY {$dateColumn} ASC";

        $params = array_merge([
            ':trend_start_date' => $startDate,
            ':trend_end_date' => $endDate,
        ], $whereParams);

        $rows = dashboard_rows($sql, $params);

        $map = [];
        foreach ($rows as $row) {
            $map[(string) ($row['report_date'] ?? '')] = (int) ($row['total'] ?? 0);
        }

        $labels = [];
        $values = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime($endDate . ' -' . $i . ' day'));
            $labels[] = date('d/m', strtotime($date));
            $values[] = $map[$date] ?? 0;
        }

        return [$labels, $values];
    }
}

if (!function_exists('dashboard_group_distribution')) {
    function dashboard_group_distribution($sql, array $params = [])
    {
        $rows = dashboard_rows($sql, $params);
        $labels = [];
        $values = [];

        foreach ($rows as $row) {
            $labels[] = (string) ($row['label'] ?? '-');
            $values[] = (int) ($row['total'] ?? 0);
        }

        return [$labels, $values, $rows];
    }
}

if (!function_exists('dashboard_stats_meta')) {
    function dashboard_stats_meta($originKey = 'data_origin_transactional', $windowLabel = '', $asOfDate = '')
    {
        $asOf = trim((string) $asOfDate);
        if ($asOf === '') {
            $asOf = dashboard_notification_data_as_of();
        }

        $meta = [
            'data_origin' => t('dashboard', $originKey),
            'data_as_of' => dashboard_format_as_of_date($asOf),
            'last_updated' => dashboard_iso_datetime_as_of('notifications', 'updated_at'),
            'refresh_method' => t('dashboard', 'refresh_method_batch'),
        ];

        if ($windowLabel !== '') {
            $meta['window'] = $windowLabel;
        }

        return $meta;
    }
}

$dashboard_notification_statistics = [
    'summary_cards' => [],
    'charts' => [],
    'tables' => [],
    'meta' => dashboard_stats_meta(),
    'empty_message' => t('dashboard', 'no_data_in_selected_period'),
];

$role = dashboard_role();

if ($role === 'inspector') {
    $window = dashboard_notification_window_sql('n.notification_date', 180);

    list($trendLabels, $trendValues) = dashboard_build_trend_series(
        90,
        'n.notification_date',
        'notifications n',
        "COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'"
    );

    list($statusLabels, $statusValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(n.notification_status, 'ACTIVE')) AS label, COUNT(*) AS total
         FROM notifications n
         WHERE {$window['sql']}
         GROUP BY UPPER(COALESCE(n.notification_status, 'ACTIVE'))
         ORDER BY total DESC",
        $window['params']
    );

    list($activityLabels, $activityValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(n.activity_type, 'OTHER')) AS label, COUNT(*) AS total
         FROM notifications n
         WHERE {$window['sql']}
           AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
         GROUP BY UPPER(COALESCE(n.activity_type, 'OTHER'))
         ORDER BY total DESC",
        $window['params']
    );

    list($riskLabels, $riskValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(n.risk_status, 'PENDING')) AS label, COUNT(*) AS total
         FROM notifications n
         WHERE {$window['sql']}
           AND UPPER(COALESCE(n.risk_status, 'PENDING')) <> 'PENDING'
         GROUP BY UPPER(COALESCE(n.risk_status, 'PENDING'))
         ORDER BY total DESC",
        $window['params']
    );

    $legacyWeight = (int) dashboard_scalar(
        "SELECT COUNT(*)
         FROM notifications n
         LEFT JOIN (SELECT DISTINCT notification_id FROM notification_preliminary_weight) pw ON pw.notification_id = n.id
         WHERE COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
           AND n.notification_date < :legacy_before_w
           AND pw.notification_id IS NULL",
        [':legacy_before_w' => $window['params'][':window_start_date'] ?? '1900-01-01']
    );

    $legacyPort = (int) dashboard_scalar(
        "SELECT COUNT(*)
         FROM notifications n
         LEFT JOIN (SELECT DISTINCT notification_id FROM notification_port) np ON np.notification_id = n.id
         WHERE COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
           AND n.notification_date < :legacy_before_p
           AND np.notification_id IS NULL",
        [':legacy_before_p' => $window['params'][':window_start_date'] ?? '1900-01-01']
    );

    $dashboard_notification_statistics['meta'] = dashboard_stats_meta('data_origin_mixed', t('dashboard', 'operational_window_180_days'));
    $dashboard_notification_statistics['summary_cards'] = [
        ['label' => t('dashboard', 'notifications_90_days'), 'value' => array_sum($trendValues)],
        ['label' => t('dashboard', 'legacy_without_preliminary_weight'), 'value' => $legacyWeight],
        ['label' => t('dashboard', 'legacy_without_port_mapping'), 'value' => $legacyPort],
    ];

    $dashboard_notification_statistics['charts'] = [
        ['id' => 'inspectorTrend', 'title' => t('dashboard', 'notification_trend_90_days'), 'type' => 'line', 'labels' => $trendLabels, 'values' => $trendValues],
        ['id' => 'inspectorWorkflow', 'title' => t('dashboard', 'workflow_status_distribution_current'), 'type' => 'doughnut', 'labels' => $statusLabels, 'values' => $statusValues],
        ['id' => 'inspectorActivity', 'title' => t('dashboard', 'activity_distribution_current'), 'type' => 'bar', 'labels' => $activityLabels, 'values' => $activityValues],
    ];

    if (!empty($riskValues)) {
        $dashboard_notification_statistics['charts'][] = [
            'id' => 'inspectorRiskRecorded',
            'title' => t('dashboard', 'recorded_risk_distribution'),
            'type' => 'bar',
            'labels' => $riskLabels,
            'values' => $riskValues,
        ];
    }
} elseif ($role === 'admin') {
    $window = dashboard_notification_window_sql('n.notification_date', 180);

    list($trendLabels, $trendValues) = dashboard_build_trend_series(
        90,
        'n.notification_date',
        'notifications n',
        "COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'"
    );

    list($statusLabels, $statusValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(n.notification_status, 'ACTIVE')) AS label, COUNT(*) AS total
         FROM notifications n
         WHERE {$window['sql']}
         GROUP BY UPPER(COALESCE(n.notification_status, 'ACTIVE'))
         ORDER BY total DESC",
        $window['params']
    );

    list($dqLabels, $dqValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(status, 'NEW')) AS label, COUNT(*) AS total
         FROM data_correction_messages
         GROUP BY UPPER(COALESCE(status, 'NEW'))
         ORDER BY total DESC"
    );

    list($roleLabels, $roleValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(role, 'UNKNOWN')) AS label, COUNT(*) AS total
         FROM users
         GROUP BY UPPER(COALESCE(role, 'UNKNOWN'))
         ORDER BY total DESC"
    );

    $dashboard_notification_statistics['meta'] = dashboard_stats_meta('data_origin_mixed', t('dashboard', 'operational_window_180_days'));
    $dashboard_notification_statistics['summary_cards'] = [
        ['label' => t('dashboard', 'notifications_90_days'), 'value' => array_sum($trendValues)],
        ['label' => t('dashboard', 'open_data_quality_issues'), 'value' => (int) dashboard_scalar("SELECT COUNT(*) FROM data_correction_messages WHERE UPPER(COALESCE(status, 'NEW')) IN ('NEW', 'IN_PROGRESS')")],
    ];

    $dashboard_notification_statistics['charts'] = [
        ['id' => 'adminTrend', 'title' => t('dashboard', 'notification_trend_90_days'), 'type' => 'line', 'labels' => $trendLabels, 'values' => $trendValues],
        ['id' => 'adminWorkflow', 'title' => t('dashboard', 'workflow_status_distribution_current'), 'type' => 'doughnut', 'labels' => $statusLabels, 'values' => $statusValues],
        ['id' => 'adminDQ', 'title' => t('dashboard', 'data_quality_status_distribution'), 'type' => 'bar', 'labels' => $dqLabels, 'values' => $dqValues],
        ['id' => 'adminUsersRole', 'title' => t('dashboard', 'active_users_by_role'), 'type' => 'bar', 'labels' => $roleLabels, 'values' => $roleValues],
    ];
} elseif ($role === 'superuser') {
    $window = dashboard_notification_window_sql('n.notification_date', 365);

    list($trendLabels, $trendValues) = dashboard_build_trend_series(
        180,
        'n.notification_date',
        'notifications n',
        "COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'"
    );

    list($workflowLabels, $workflowValues) = dashboard_group_distribution(
        "SELECT CASE
                    WHEN pw.notification_id IS NULL OR np.notification_id IS NULL THEN 'INCOMPLETE'
                    ELSE 'READY'
                END AS label,
                COUNT(*) AS total
         FROM notifications n
         LEFT JOIN (SELECT DISTINCT notification_id FROM notification_preliminary_weight) pw ON pw.notification_id = n.id
         LEFT JOIN (SELECT DISTINCT notification_id FROM notification_port) np ON np.notification_id = n.id
         WHERE {$window['sql']}
         GROUP BY CASE
                    WHEN pw.notification_id IS NULL OR np.notification_id IS NULL THEN 'INCOMPLETE'
                    ELSE 'READY'
                  END
         ORDER BY total DESC",
        $window['params']
    );

    list($auditLabels, $auditValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(action, 'UNKNOWN')) AS label, COUNT(*) AS total
         FROM audit_logs
         WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         GROUP BY UPPER(COALESCE(action, 'UNKNOWN'))
         ORDER BY total DESC
         LIMIT 8"
    );

    $dashboard_notification_statistics['meta'] = dashboard_stats_meta('data_origin_mixed', t('dashboard', 'operational_window_12_months'));
    $dashboard_notification_statistics['summary_cards'] = [
        ['label' => t('dashboard', 'notifications_180_days'), 'value' => array_sum($trendValues)],
        ['label' => t('dashboard', 'failed_jobs'), 'value' => (int) dashboard_scalar_if_table_exists('vessel_batches', "SELECT COUNT(*) FROM vessel_batches WHERE UPPER(COALESCE(status,'')) IN ('FAILED','ERROR')") + (int) dashboard_scalar_if_table_exists('pps_batches', "SELECT COUNT(*) FROM pps_batches WHERE UPPER(COALESCE(status,'')) IN ('FAILED','ERROR')")],
    ];

    $dashboard_notification_statistics['charts'] = [
        ['id' => 'superTrend', 'title' => t('dashboard', 'notification_trend_180_days'), 'type' => 'line', 'labels' => $trendLabels, 'values' => $trendValues],
        ['id' => 'superWorkflowQuality', 'title' => t('dashboard', 'workflow_completeness_distribution'), 'type' => 'doughnut', 'labels' => $workflowLabels, 'values' => $workflowValues],
        ['id' => 'superAuditSecurity', 'title' => t('dashboard', 'audit_security_activity_30_days'), 'type' => 'bar', 'labels' => $auditLabels, 'values' => $auditValues],
    ];
} elseif ($role === 'liaison') {
    list($trendLabels, $trendValues) = dashboard_build_trend_series(
        180,
        'notification_date',
        'notifications',
        "COALESCE(UPPER(notification_status), 'ACTIVE') <> 'CANCELLED'"
    );

    list($requestLabels, $requestValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(status, 'NEW')) AS label, COUNT(*) AS total
         FROM data_correction_messages
         WHERE sender_user_id = :liaison_user_id
         GROUP BY UPPER(COALESCE(status, 'NEW'))
         ORDER BY total DESC",
        [':liaison_user_id' => dashboard_user_id()]
    );

    $dashboard_notification_statistics['meta'] = dashboard_stats_meta('data_origin_mixed', t('dashboard', 'operational_window_6_months'));
    $dashboard_notification_statistics['summary_cards'] = [
        ['label' => t('dashboard', 'notifications_180_days'), 'value' => array_sum($trendValues)],
        ['label' => t('dashboard', 'your_correction_requests'), 'value' => array_sum($requestValues)],
    ];

    $dashboard_notification_statistics['charts'] = [
        ['id' => 'liaisonTrend', 'title' => t('dashboard', 'notification_trend_180_days'), 'type' => 'line', 'labels' => $trendLabels, 'values' => $trendValues],
        ['id' => 'liaisonRequests', 'title' => t('dashboard', 'correction_request_status_distribution'), 'type' => 'doughnut', 'labels' => $requestLabels, 'values' => $requestValues],
    ];
} elseif ($role === 'neighboring') {
    global $dashboard_scope_warning_message;

    $dashboard_scope_warning_message = '';

    $window = dashboard_notification_window_sql('n.notification_date', 365);
    $windowControls = dashboard_notification_window_sql('tc.control_date', 365);

    list($trendLabels, $trendValues) = dashboard_build_trend_series(
        365,
        'n.notification_date',
        'notifications n',
        "COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'"
    );

    $completedNotifications = (int) dashboard_scalar(
        "SELECT COUNT(DISTINCT n.id)
         FROM notifications n
         WHERE {$window['sql']}
           AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'COMPLETED'",
        $window['params']
    );

    $openNotifications = (int) dashboard_scalar(
        "SELECT COUNT(DISTINCT n.id)
         FROM notifications n
         WHERE {$window['sql']}
           AND COALESCE(UPPER(n.notification_status), 'ACTIVE') NOT IN ('COMPLETED', 'CANCELLED')",
        $window['params']
    );

    $completedControls = (int) dashboard_scalar(
        "SELECT COUNT(DISTINCT tc.id)
         FROM transhipment_controls tc
         WHERE {$windowControls['sql']}
           AND UPPER(COALESCE(tc.control_status, 'DRAFT')) = 'COMPLETED'",
        $windowControls['params']
    );

    $openControls = (int) dashboard_scalar(
        "SELECT COUNT(DISTINCT tc.id)
         FROM transhipment_controls tc
         WHERE {$windowControls['sql']}
           AND (
                UPPER(COALESCE(tc.control_status, 'DRAFT')) NOT IN ('COMPLETED', 'NOT_USED')
                OR UPPER(COALESCE(tc.unloading_status, 'PENDING')) NOT IN ('COMPLETED', 'NOT_USED')
           )",
        $windowControls['params']
    );

    $statusLabels = [
        t('dashboard', 'workflow_notifications_completed'),
        t('dashboard', 'workflow_notifications_open'),
        t('dashboard', 'workflow_transhipment_completed'),
        t('dashboard', 'workflow_transhipment_open'),
    ];
    $statusValues = [
        $completedNotifications,
        $openNotifications,
        $completedControls,
        $openControls,
    ];

    $dashboard_notification_statistics['meta'] = dashboard_stats_meta('data_origin_shared', t('dashboard', 'operational_window_12_months'));
    $dashboard_notification_statistics['meta']['scope_description'] = t('dashboard', 'neighboring_scope_description_thailand');
    $dashboard_notification_statistics['summary_cards'] = [
        ['label' => t('dashboard', 'notifications_in_scope_12_months'), 'value' => array_sum($trendValues)],
        ['label' => t('dashboard', 'completed_in_scope_12_months'), 'value' => $completedNotifications + $completedControls],
        ['label' => t('dashboard', 'open_notifications_in_scope'), 'value' => $openNotifications + $openControls],
    ];

    $dashboard_notification_statistics['charts'] = [
        ['id' => 'neighboringTrend', 'title' => t('dashboard', 'notification_trend_12_months'), 'type' => 'line', 'labels' => $trendLabels, 'values' => $trendValues],
        ['id' => 'neighboringWorkflow', 'title' => t('dashboard', 'workflow_status_distribution'), 'type' => 'doughnut', 'labels' => $statusLabels, 'values' => $statusValues],
    ];
} elseif ($role === 'international' || $role === 'executive') {
    $window = dashboard_notification_window_sql('n.notification_date', 365);

    list($trendLabels, $trendValues) = dashboard_build_trend_series(
        365,
        'n.notification_date',
        'notifications n',
        "COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'"
    );

    list($activityLabels, $activityValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(n.activity_type, 'OTHER')) AS label, COUNT(*) AS total
         FROM notifications n
         WHERE {$window['sql']}
           AND COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'
         GROUP BY UPPER(COALESCE(n.activity_type, 'OTHER'))
         ORDER BY total DESC",
        $window['params']
    );

    list($workflowLabels, $workflowValues) = dashboard_group_distribution(
        "SELECT UPPER(COALESCE(n.notification_status, 'ACTIVE')) AS label, COUNT(*) AS total
         FROM notifications n
         WHERE {$window['sql']}
         GROUP BY UPPER(COALESCE(n.notification_status, 'ACTIVE'))
         ORDER BY total DESC",
        $window['params']
    );

    $dashboard_notification_statistics['meta'] = dashboard_stats_meta('data_origin_shared', t('dashboard', 'operational_window_12_months'));
    $dashboard_notification_statistics['summary_cards'] = [
        ['label' => t('dashboard', 'notifications_12_months'), 'value' => array_sum($trendValues)],
        ['label' => t('dashboard', 'open_notifications_12_months'), 'value' => (int) dashboard_scalar(
            "SELECT COUNT(*) FROM notifications n WHERE {$window['sql']} AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'",
            $window['params']
        )],
    ];

    $dashboard_notification_statistics['charts'] = [
        ['id' => $role . 'Trend', 'title' => t('dashboard', 'notification_trend_12_months'), 'type' => 'line', 'labels' => $trendLabels, 'values' => $trendValues],
        ['id' => $role . 'Activity', 'title' => t('dashboard', 'activity_distribution'), 'type' => 'bar', 'labels' => $activityLabels, 'values' => $activityValues],
        ['id' => $role . 'Workflow', 'title' => t('dashboard', 'workflow_status_distribution_scope'), 'type' => 'doughnut', 'labels' => $workflowLabels, 'values' => $workflowValues],
    ];
}
