<?php

$overview = [
    [
        'label' => 'noti_today',
        'value' => dashboard_count_today('notifications', 'notification_date'),
        'unit'  => 'notifications',
        'color' => 'primary',
        'icon'  => 'fas fa-file-alt'
    ],
    [
        'label' => 'finished_noti_today',
        'value' => dashboard_finished_notifications_today(),
        'unit'  => 'notifications',
        'color' => 'success',
        'icon'  => 'fas fa-check-circle'
    ],
    [
        'label' => 'high_risk_today',
        'value' => dashboard_risk_notifications_today('HIGH'),
        'unit'  => 'vessels',
        'color' => 'danger',
        'icon'  => 'fas fa-exclamation-triangle'
    ],
    [
        'label' => 'medium_risk_today',
        'value' => dashboard_risk_notifications_today('MEDIUM'),
        'unit'  => 'vessels',
        'color' => 'warning',
        'icon'  => 'fas fa-exclamation-circle'
    ],
];