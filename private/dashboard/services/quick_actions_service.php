<?php

require_once __DIR__ . '/dashboard_shared_service.php';

$quick_actions = [];
$role = dashboard_role();

if ($role === 'superuser') {
    $quick_actions = [
        ['url' => url_for('/admin/users/index.php'), 'label' => t('dashboard', 'manage_users'), 'style' => 'primary', 'icon' => 'fas fa-users-cog'],
        ['url' => url_for('/audit_logs/index.php'), 'label' => t('dashboard', 'view_audit_logs'), 'style' => 'secondary', 'icon' => 'fas fa-clipboard-list'],
        ['url' => url_for('/admin/risk_dashboard/index.php'), 'label' => t('dashboard', 'risk_dashboard'), 'style' => 'info', 'icon' => 'fas fa-chart-pie'],
        ['url' => url_for('/admin/models/index.php'), 'label' => t('dashboard', 'ml_models'), 'style' => 'success', 'icon' => 'fas fa-brain'],
    ];
} elseif ($role === 'admin') {
    $quick_actions = [
        ['url' => url_for('/admin/users/index.php'), 'label' => t('dashboard', 'manage_users'), 'style' => 'primary', 'icon' => 'fas fa-users-cog'],
        ['url' => url_for('/vessel/vessel_master.php'), 'label' => t('dashboard', 'vessel_master'), 'style' => 'info', 'icon' => 'fas fa-ship'],
        ['url' => url_for('/admin/risk_dashboard/index.php'), 'label' => t('dashboard', 'risk_dashboard'), 'style' => 'warning', 'icon' => 'fas fa-chart-pie'],
        ['url' => url_for('/audit_logs/index.php'), 'label' => t('dashboard', 'view_audit_logs'), 'style' => 'secondary', 'icon' => 'fas fa-clipboard-list'],
    ];
} elseif ($role === 'inspector') {
    $quick_actions = [
        ['url' => url_for('/inspector/notification/index.php'), 'label' => t('dashboard', 'go_to_notifications'), 'style' => 'primary', 'icon' => 'fas fa-ship'],
        ['url' => url_for('/inspector/preliminary_weight/index.php'), 'label' => t('dashboard', 'go_to_preliminary_weight'), 'style' => 'warning', 'icon' => 'fas fa-weight-hanging'],
        ['url' => url_for('/inspector/notification_port/index.php'), 'label' => t('dashboard', 'go_to_notification_port'), 'style' => 'info', 'icon' => 'fas fa-warehouse'],
        ['url' => url_for('/transhipment_controls/index.php'), 'label' => t('dashboard', 'go_to_transhipment_controls'), 'style' => 'secondary', 'icon' => 'fas fa-exchange-alt'],
    ];
} elseif ($role === 'liaison') {
    $quick_actions = [
        ['url' => url_for('/vessel/vessel_master.php'), 'label' => t('dashboard', 'vessel_master'), 'style' => 'primary', 'icon' => 'fas fa-ship'],
        ['url' => url_for('/port/index.php'), 'label' => t('dashboard', 'port_master'), 'style' => 'info', 'icon' => 'fas fa-anchor'],
        ['url' => url_for('/data_correction_message/index.php'), 'label' => t('dashboard', 'pending_liaison_issues'), 'style' => 'warning', 'icon' => 'fas fa-comments'],
        ['url' => url_for('/notifications/index.php'), 'label' => t('dashboard', 'view_notifications'), 'style' => 'secondary', 'icon' => 'fas fa-bell'],
    ];
}
