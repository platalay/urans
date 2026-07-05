<?php

/**
 * Dashboard Layout Configuration
 *
 * Version : v0.6.1
 * Purpose : Define dashboard layout for each role.
 */

return [

    'superuser' => [

        [
            ['code' => 'overview',                'width' => 12],
        ],

        [
            ['code' => 'recent_activities',       'width' => 6],
            ['code' => 'audit_summary',           'width' => 6],
        ],

        [
            ['code' => 'user_statistics',         'width' => 4],
            ['code' => 'login_statistics',        'width' => 4],
            ['code' => 'notification_statistics', 'width' => 4],
        ],

        [
            ['code' => 'quick_actions',           'width' => 12],
        ],
    ],

    'admin' => [

        [
            ['code' => 'overview',                'width' => 12],
        ],

        [
            ['code' => 'recent_activities',       'width' => 6],
            ['code' => 'audit_summary',           'width' => 6],
        ],

        [
            ['code' => 'user_statistics',         'width' => 4],
            ['code' => 'login_statistics',        'width' => 4],
            ['code' => 'notification_statistics', 'width' => 4],
        ],

        [
            ['code' => 'quick_actions',           'width' => 12],
        ],
    ],

    'inspector' => [

        [
            ['code' => 'overview',                'width' => 12],
        ],

        [
            ['code' => 'recent_activities',       'width' => 8],
            ['code' => 'quick_actions',           'width' => 4],
        ],

        [
            ['code' => 'notification_statistics', 'width' => 12],
        ],
    ],

    'liaison' => [

        [
            ['code' => 'overview',                'width' => 12],
        ],

        [
            ['code' => 'recent_activities',       'width' => 8],
            ['code' => 'quick_actions',           'width' => 4],
        ],

        [
            ['code' => 'notification_statistics', 'width' => 12],
        ],
    ],

    'neighboring' => [

        [
            ['code' => 'overview',                'width' => 12],
        ],

        [
            ['code' => 'notification_statistics', 'width' => 12],
        ],
    ],

    'international' => [

        [
            ['code' => 'overview',                'width' => 12],
        ],

        [
            ['code' => 'notification_statistics', 'width' => 12],
        ],
    ],

    'executive' => [

        [
            ['code' => 'overview',                'width' => 12],
        ],

        [
            ['code' => 'notification_statistics', 'width' => 6],
            ['code' => 'login_statistics',        'width' => 6],
        ],

        [
            ['code' => 'audit_summary',           'width' => 12],
        ],
    ],

];