<?php

require_once __DIR__ . '/dashboard_shared_service.php';

if (!function_exists('dashboard_card')) {
    function dashboard_card($label, $value, $unit, $color, $icon, array $meta = [], $link = '', $linkLabel = '')
    {
        return [
            'label' => $label,
            'value' => $value,
            'unit' => $unit,
            'color' => $color,
            'icon' => $icon,
            'meta' => $meta,
            'link' => $link,
            'link_label' => $linkLabel,
        ];
    }
}

if (!function_exists('dashboard_active_model_info')) {
    function dashboard_active_model_info()
    {
        $row = dashboard_rows(
            'SELECT COALESCE(NULLIF(TRIM(model_name), ""), NULLIF(TRIM(algorithm), ""), "") AS model_name, algorithm, version, training_status, activated_at
             FROM ml_models
             WHERE is_active = 1
             ORDER BY COALESCE(activated_at, trained_at, created_at) DESC, id DESC
             LIMIT 1'
        );

        if (empty($row)) {
            return [
                'value' => t('dashboard', 'not_available'),
                'meta' => [],
            ];
        }

        $item = $row[0];
        $displayName = trim((string) ($item['model_name'] ?? ''));
        if ($displayName === '') {
            $displayName = trim((string) ($item['algorithm'] ?? ''));
        }

        $version = trim((string) ($item['version'] ?? ''));
        $status = strtoupper(trim((string) ($item['training_status'] ?? 'READY')));
        $activatedAt = trim((string) ($item['activated_at'] ?? ''));

        $meta = [];
        if ($version !== '') {
            $meta[] = t('dashboard', 'version') . ': ' . $version;
        }
        if ($status !== '') {
            $meta[] = t('dashboard', 'status') . ': ' . $status;
        }
        if ($activatedAt !== '') {
            $meta[] = t('dashboard', 'activated_at') . ': ' . dashboard_format_as_of_date($activatedAt);
        }

        return [
            'value' => $displayName !== '' ? $displayName : t('dashboard', 'not_available'),
            'meta' => $meta,
        ];
    }
}

if (!function_exists('dashboard_data_as_of_meta')) {
    function dashboard_data_as_of_meta($originKey = 'data_origin_transactional', $asOfDate = '')
    {
        $asOf = trim((string) $asOfDate);
        if ($asOf === '') {
            $asOf = dashboard_notification_data_as_of();
        }

        $meta = [];
        if ($asOf !== '') {
            $meta[] = t('dashboard', 'data_as_of') . ': ' . dashboard_format_as_of_date($asOf);
        }

        $meta[] = t('dashboard', 'refresh_method') . ': ' . t('dashboard', 'refresh_method_batch');

        return $meta;
    }
}

if (!function_exists('dashboard_overview_superuser')) {
    function dashboard_overview_superuser()
    {
        $window = dashboard_notification_window_sql('n.notification_date', 180);

        $operationalWindowPending = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_preliminary_weight) pw ON pw.notification_id = n.id
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_port) np ON np.notification_id = n.id
             WHERE {$window['sql']}
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
               AND (pw.notification_id IS NULL OR np.notification_id IS NULL)",
            $window['params']
        );

        $legacyPending = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_preliminary_weight) pw ON pw.notification_id = n.id
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_port) np ON np.notification_id = n.id
             WHERE COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
               AND n.notification_date < :legacy_before
               AND (pw.notification_id IS NULL OR np.notification_id IS NULL)",
            [':legacy_before' => $window['params'][':window_start_date'] ?? '1900-01-01']
        );

        $dataQualityIssues = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM data_correction_messages
             WHERE UPPER(COALESCE(status, 'NEW')) IN ('NEW', 'IN_PROGRESS')"
        );

        $systemAlerts = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications
             WHERE COALESCE(UPPER(notification_status), 'ACTIVE') = 'ACTIVE'
               AND UPPER(COALESCE(risk_status, 'PENDING')) IN ('HIGH', 'MEDIUM')"
        );

        $securityActivity = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM audit_logs
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
               AND UPPER(COALESCE(action, '')) IN ('LOGIN', 'LOGOUT', 'PASSWORD_RESET', 'USER_LOGIN')"
        );

        $failedJobs = 0;
        $failedJobs += (int) dashboard_scalar_if_table_exists(
            'vessel_batches',
            "SELECT COUNT(*) FROM vessel_batches WHERE UPPER(COALESCE(status, '')) IN ('FAILED', 'ERROR')"
        );
        $failedJobs += (int) dashboard_scalar_if_table_exists(
            'pps_batches',
            "SELECT COUNT(*) FROM pps_batches WHERE UPPER(COALESCE(status, '')) IN ('FAILED', 'ERROR')"
        );

        $modelInfo = dashboard_active_model_info();
        $meta = dashboard_data_as_of_meta('data_origin_mixed');

        return [
            dashboard_card('system_alerts', $systemAlerts, 'alerts', 'danger', 'fas fa-bell', $meta),
            dashboard_card('data_quality_issues', $dataQualityIssues, 'items', 'warning', 'fas fa-exclamation-circle', $meta),
            dashboard_card('current_operational_pending', $operationalWindowPending, 'items', 'primary', 'fas fa-stream', $meta),
            dashboard_card('legacy_incomplete_records', $legacyPending, 'items', 'secondary', 'fas fa-history', $meta),
            dashboard_card('failed_jobs', $failedJobs, 'items', 'info', 'fas fa-tasks', [
                t('dashboard', 'data_origin') . ': ' . t('dashboard', 'data_origin_etl'),
                t('dashboard', 'refresh_method') . ': ' . t('dashboard', 'refresh_method_batch'),
            ]),
            dashboard_card('active_model', $modelInfo['value'], '', 'success', 'fas fa-brain', $modelInfo['meta'], url_for('/admin/models/index.php'), t('dashboard', 'view_details')),
            dashboard_card('security_activity_7_days', $securityActivity, 'activities', 'dark', 'fas fa-user-shield', []),
        ];
    }
}

if (!function_exists('dashboard_overview_admin')) {
    function dashboard_overview_admin()
    {
        VesselLicenseStatusService::syncAll(dashboard_db(), 'dashboard_admin');
        $window = dashboard_notification_window_sql('n.notification_date', 180);
        $totalUsers = (int) dashboard_scalar('SELECT COUNT(*) FROM users WHERE COALESCE(is_active, 1) = 1');
        $totalVessels = (int) dashboard_scalar('SELECT COUNT(*) FROM vessel_master WHERE COALESCE(is_active, 1) = 1 AND deleted_at IS NULL');
        $totalPorts = (int) dashboard_scalar('SELECT COUNT(*) FROM ref_port WHERE COALESCE(is_active, 1) = 1');
        $pendingIssues = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM data_correction_messages
             WHERE UPPER(COALESCE(status, 'NEW')) IN ('NEW', 'IN_PROGRESS')"
        );
        $audit7Days = (int) dashboard_scalar('SELECT COUNT(*) FROM audit_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)');

        $workflowSummary = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_preliminary_weight) pw ON pw.notification_id = n.id
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_port) np ON np.notification_id = n.id
             WHERE {$window['sql']}
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
               AND (pw.notification_id IS NULL OR np.notification_id IS NULL)",
            $window['params']
        );

        $modelInfo = dashboard_active_model_info();
        $meta = dashboard_data_as_of_meta();

        return [
            dashboard_card('users', $totalUsers, 'people', 'primary', 'fas fa-users'),
            dashboard_card('vessel_master', $totalVessels, 'vessels', 'info', 'fas fa-ship'),
            dashboard_card('port_master', $totalPorts, 'ports', 'secondary', 'fas fa-anchor'),
            dashboard_card('pending_data_issues', $pendingIssues, 'items', 'warning', 'fas fa-exclamation-circle'),
            dashboard_card('workflow_pending_current_window', $workflowSummary, 'items', 'danger', 'fas fa-stream', $meta),
            dashboard_card('active_model', $modelInfo['value'], '', 'success', 'fas fa-brain', $modelInfo['meta'], url_for('/admin/models/index.php'), t('dashboard', 'view_details')),
            dashboard_card('audit_activity_7_days', $audit7Days, 'activities', 'dark', 'fas fa-clipboard-list'),
        ];
    }
}

if (!function_exists('dashboard_overview_inspector')) {
    function dashboard_overview_inspector()
    {
        $window = dashboard_notification_window_sql('n.notification_date', 180);
        $asOf = dashboard_notification_data_as_of();

        $latestDayJobs = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             WHERE n.notification_date = :as_of_date
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'",
            [':as_of_date' => $asOf]
        );

        $pendingWeight = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_preliminary_weight) pw ON pw.notification_id = n.id
             WHERE {$window['sql']}
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
               AND pw.notification_id IS NULL",
            $window['params']
        );

        $legacyPendingWeight = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_preliminary_weight) pw ON pw.notification_id = n.id
             WHERE COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
               AND n.notification_date < :legacy_before
               AND pw.notification_id IS NULL",
            [':legacy_before' => $window['params'][':window_start_date'] ?? '1900-01-01']
        );

        $pendingPort = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_port) np ON np.notification_id = n.id
             WHERE {$window['sql']}
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
               AND np.notification_id IS NULL",
            $window['params']
        );

        $legacyPendingPort = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             LEFT JOIN (SELECT DISTINCT notification_id FROM notification_port) np ON np.notification_id = n.id
             WHERE COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'ACTIVE'
               AND n.notification_date < :legacy_before
               AND np.notification_id IS NULL",
            [':legacy_before' => $window['params'][':window_start_date'] ?? '1900-01-01']
        );

        $highMediumRecorded = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             WHERE {$window['sql']}
               AND UPPER(COALESCE(n.risk_status, 'PENDING')) IN ('HIGH', 'MEDIUM')
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'",
            $window['params']
        );

        $completed = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications n
             WHERE {$window['sql']}
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'COMPLETED'",
            $window['params']
        );

        $meta = dashboard_data_as_of_meta();
        $meta[] = t('dashboard', 'operational_window_days') . ': 180';

        return [
            dashboard_card('jobs_on_latest_data_day', $latestDayJobs, 'notifications', 'primary', 'fas fa-calendar-day', [
                t('dashboard', 'data_as_of') . ': ' . dashboard_format_as_of_date($asOf),
            ]),
            dashboard_card('pending_preliminary_weight_current', $pendingWeight, 'items', 'warning', 'fas fa-weight-hanging', $meta),
            dashboard_card('pending_port_current', $pendingPort, 'items', 'info', 'fas fa-warehouse', $meta),
            dashboard_card('historical_without_preliminary_weight', $legacyPendingWeight, 'items', 'secondary', 'fas fa-history', [
                t('dashboard', 'data_origin') . ': ' . t('dashboard', 'data_origin_legacy'),
            ]),
            dashboard_card('historical_without_port_mapping', $legacyPendingPort, 'items', 'secondary', 'fas fa-history', [
                t('dashboard', 'data_origin') . ': ' . t('dashboard', 'data_origin_legacy'),
            ]),
            dashboard_card('recorded_high_medium_assessments', $highMediumRecorded, 'cases', 'danger', 'fas fa-exclamation-triangle', $meta),
            dashboard_card('completed_in_operational_window', $completed, 'items', 'success', 'fas fa-check-circle', $meta),
        ];
    }
}

if (!function_exists('dashboard_overview_liaison')) {
    function dashboard_overview_liaison()
    {
        VesselLicenseStatusService::syncAll(dashboard_db(), 'dashboard_liaison');
        $userId = dashboard_user_id();
        $window = dashboard_notification_window_sql('notification_date', 180);

        $vessels = (int) dashboard_scalar('SELECT COUNT(*) FROM vessel_master WHERE COALESCE(is_active, 1) = 1 AND deleted_at IS NULL');
        $ports = (int) dashboard_scalar('SELECT COUNT(*) FROM ref_port WHERE COALESCE(is_active, 1) = 1');
        $notifications = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications
             WHERE {$window['sql']}
               AND COALESCE(UPPER(notification_status), 'ACTIVE') <> 'CANCELLED'",
            $window['params']
        );
        $pendingLiaison = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM data_correction_messages
             WHERE sender_user_id = :user_id
               AND UPPER(COALESCE(status, 'NEW')) IN ('NEW', 'IN_PROGRESS')",
            [':user_id' => $userId]
        );

        $meta = dashboard_data_as_of_meta();

        return [
            dashboard_card('vessel_reference_records', $vessels, 'vessels', 'primary', 'fas fa-ship'),
            dashboard_card('port_reference_records', $ports, 'ports', 'info', 'fas fa-anchor'),
            dashboard_card('notifications_180_days', $notifications, 'notifications', 'secondary', 'fas fa-file-alt', $meta),
            dashboard_card('pending_liaison_issues', $pendingLiaison, 'items', 'warning', 'fas fa-comments'),
        ];
    }
}

if (!function_exists('dashboard_overview_neighboring')) {
    function dashboard_overview_neighboring()
    {
        global $dashboard_scope_warning_message;

        $dashboard_scope_warning_message = '';

        $windowNotifications = dashboard_notification_window_sql('n.notification_date', 365);
        $windowControls = dashboard_notification_window_sql('tc.control_date', 365);

        $vessels = (int) dashboard_scalar(
            "SELECT COUNT(DISTINCT vm.id)
             FROM vessel_master vm
             WHERE vm.deleted_at IS NULL
               AND (
                    EXISTS (
                        SELECT 1
                        FROM notifications n
                        WHERE n.vessel_master_id = vm.id
                          AND {$windowNotifications['sql']}
                          AND COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM transhipment_controls tc
                        INNER JOIN notifications n2 ON n2.id = tc.notification_id
                        WHERE n2.vessel_master_id = vm.id
                          AND {$windowControls['sql']}
                    )
               )",
            array_merge($windowNotifications['params'], $windowControls['params'])
        );

        $notificationsScoped = (int) dashboard_scalar(
            "SELECT COUNT(DISTINCT n.id)
             FROM notifications n
             WHERE {$windowNotifications['sql']}
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') <> 'CANCELLED'",
            $windowNotifications['params']
        );

        $completedNotificationsScoped = (int) dashboard_scalar(
            "SELECT COUNT(DISTINCT n.id)
             FROM notifications n
             WHERE {$windowNotifications['sql']}
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') = 'COMPLETED'",
            $windowNotifications['params']
        );

        $completedControlsScoped = (int) dashboard_scalar(
            "SELECT COUNT(DISTINCT tc.id)
             FROM transhipment_controls tc
             WHERE {$windowControls['sql']}
               AND UPPER(COALESCE(tc.control_status, 'DRAFT')) = 'COMPLETED'",
            $windowControls['params']
        );

        $openNotificationsScoped = (int) dashboard_scalar(
            "SELECT COUNT(DISTINCT n.id)
             FROM notifications n
             WHERE {$windowNotifications['sql']}
               AND COALESCE(UPPER(n.notification_status), 'ACTIVE') NOT IN ('COMPLETED', 'CANCELLED')",
            $windowNotifications['params']
        );

        $openControlsScoped = (int) dashboard_scalar(
            "SELECT COUNT(DISTINCT tc.id)
             FROM transhipment_controls tc
             WHERE {$windowControls['sql']}
               AND (
                    UPPER(COALESCE(tc.control_status, 'DRAFT')) NOT IN ('COMPLETED', 'NOT_USED')
                    OR UPPER(COALESCE(tc.unloading_status, 'PENDING')) NOT IN ('COMPLETED', 'NOT_USED')
               )",
            $windowControls['params']
        );

        $completedScoped = $completedNotificationsScoped + $completedControlsScoped;
        $openScoped = $openNotificationsScoped + $openControlsScoped;

        $meta = dashboard_data_as_of_meta('data_origin_shared');
        $meta[] = t('dashboard', 'operational_window_12_months');
        $meta[] = t('dashboard', 'neighboring_scope_description_thailand');

        return [
            dashboard_card('vessel_in_scope', $vessels, 'vessels', 'primary', 'fas fa-ship', $meta),
            dashboard_card('notifications_in_scope_12_months', $notificationsScoped, 'notifications', 'info', 'fas fa-file-alt', $meta),
            dashboard_card('completed_in_scope_12_months', $completedScoped, 'items', 'success', 'fas fa-check-circle', $meta),
            dashboard_card('open_notifications_in_scope', $openScoped, 'items', 'warning', 'fas fa-hourglass-half', $meta),
        ];
    }
}

if (!function_exists('dashboard_overview_international')) {
    function dashboard_overview_international()
    {
        $window = dashboard_notification_window_sql('notification_date', 365);

        $notifications12Months = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications
             WHERE {$window['sql']}
               AND COALESCE(UPPER(notification_status), 'ACTIVE') <> 'CANCELLED'",
            $window['params']
        );
        $highMedium12Months = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications
             WHERE {$window['sql']}
               AND UPPER(COALESCE(risk_status, 'PENDING')) IN ('HIGH', 'MEDIUM')",
            $window['params']
        );
        $completed12Months = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications
             WHERE {$window['sql']}
               AND COALESCE(UPPER(notification_status), 'ACTIVE') = 'COMPLETED'",
            $window['params']
        );
        $completionRate = round(
            dashboard_safe_percent(
                $completed12Months,
                max(1, $notifications12Months)
            ),
            1
        );

        $meta = dashboard_data_as_of_meta('data_origin_shared');

        return [
            dashboard_card('notifications_12_months', $notifications12Months, 'notifications', 'primary', 'fas fa-globe-asia', $meta),
            dashboard_card('recorded_high_medium_assessments', $highMedium12Months, 'cases', 'danger', 'fas fa-exclamation-triangle', $meta),
            dashboard_card('open_notifications_12_months', max(0, $notifications12Months - $completed12Months), 'items', 'info', 'fas fa-hourglass-half', $meta),
            dashboard_card('completion_rate', $completionRate . '%', '', 'success', 'fas fa-tasks', $meta),
        ];
    }
}

if (!function_exists('dashboard_overview_executive')) {
    function dashboard_overview_executive()
    {
        $window = dashboard_notification_window_sql('notification_date', 365);
        $notifications12Months = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications
             WHERE {$window['sql']}
               AND COALESCE(UPPER(notification_status), 'ACTIVE') <> 'CANCELLED'",
            $window['params']
        );
        $completed12Months = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications
             WHERE {$window['sql']}
               AND COALESCE(UPPER(notification_status), 'ACTIVE') = 'COMPLETED'",
            $window['params']
        );
        $highRisk12Months = (int) dashboard_scalar(
            "SELECT COUNT(*)
             FROM notifications
             WHERE {$window['sql']}
               AND UPPER(COALESCE(risk_status, 'PENDING')) = 'HIGH'",
            $window['params']
        );
        $modelInfo = dashboard_active_model_info();
        $meta = dashboard_data_as_of_meta('data_origin_shared');

        return [
            dashboard_card('kpi_notifications_12_months', $notifications12Months, 'notifications', 'primary', 'fas fa-chart-line', $meta),
            dashboard_card('kpi_high_risk_12_months', $highRisk12Months, 'cases', 'danger', 'fas fa-exclamation-triangle', $meta),
            dashboard_card('completed_notifications_12_months', $completed12Months, 'notifications', 'success', 'fas fa-check-circle', $meta),
            dashboard_card('active_model', $modelInfo['value'], '', 'info', 'fas fa-brain', $modelInfo['meta'], url_for('/admin/models/index.php'), t('dashboard', 'view_details')),
        ];
    }
}

$overview = [];
$role = dashboard_role();

if ($role === 'superuser') {
    $overview = dashboard_overview_superuser();
} elseif ($role === 'admin') {
    $overview = dashboard_overview_admin();
} elseif ($role === 'inspector') {
    $overview = dashboard_overview_inspector();
} elseif ($role === 'liaison') {
    $overview = dashboard_overview_liaison();
} elseif ($role === 'neighboring') {
    $overview = dashboard_overview_neighboring();
} elseif ($role === 'international') {
    $overview = dashboard_overview_international();
} elseif ($role === 'executive') {
    $overview = dashboard_overview_executive();
}
