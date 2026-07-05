<?php

$overview = [
    [
        'label' => 'vessel_master',
        'value' => dashboard_total_vessels(),
        'unit'  => 'vessels',
        'color' => 'primary',
        'icon'  => 'fas fa-ship'
    ],
    [
        'label' => 'active_vessels_3_months',
        'value' => dashboard_active_vessels_by_months(3),
        'unit'  => 'vessels',
        'color' => 'success',
        'icon'  => 'fas fa-route'
    ],
    [
        'label' => 'active_vessels_6_months',
        'value' => dashboard_active_vessels_by_months(6),
        'unit'  => 'vessels',
        'color' => 'info',
        'icon'  => 'fas fa-history'
    ],
    [
        'label' => 'vessel_master_last_update',
        'value' => dashboard_vessel_master_last_update(),
        'unit'  => '',
        'color' => 'warning',
        'icon'  => 'fas fa-sync-alt'
    ],
];