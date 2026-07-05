<?php

$overview = [
    [
        'label' => 'users',
        'value' => dashboard_count_table('users'),
        'unit'  => 'users',
        'color' => 'primary',
        'icon'  => 'fas fa-users'
    ],
    [
        'label' => 'notifications_today',
        'value' => dashboard_count_today('notifications'),
        'unit'  => 'notifications',
        'color' => 'info',
        'icon'  => 'fas fa-file-alt'
    ],
    [
        'label' => 'audit_logs_today',
        'value' => dashboard_count_today('audit_logs'),
        'unit'  => 'times',
        'color' => 'warning',
        'icon'  => 'fas fa-clipboard-list'
    ],
    [
        'label' => 'logins_today',
        'value' => dashboard_today_logins(),
        'unit'  => 'times',
        'color' => 'success',
        'icon'  => 'fas fa-sign-in-alt'
    ],
];