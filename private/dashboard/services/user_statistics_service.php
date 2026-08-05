<?php

require_once __DIR__ . '/dashboard_shared_service.php';

$user_statistics = [
    'total' => (int) dashboard_scalar('SELECT COUNT(*) FROM users'),
    'active' => (int) dashboard_scalar('SELECT COUNT(*) FROM users WHERE COALESCE(is_active, 1) = 1'),
    'by_role' => dashboard_rows(
        'SELECT role, COUNT(*) AS total
         FROM users
         GROUP BY role
         ORDER BY total DESC, role ASC'
    ),
];
