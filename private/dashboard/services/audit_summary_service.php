<?php

require_once __DIR__ . '/dashboard_shared_service.php';

$audit_summary = [
    'today' => 0,
    'week' => 0,
    'month' => 0,
    'as_of' => (string) dashboard_scalar('SELECT DATE(MAX(created_at)) FROM audit_logs', [], ''),
    'top_actions' => dashboard_rows(
        'SELECT action, COUNT(*) AS total
         FROM audit_logs
         WHERE created_at >= DATE_SUB((SELECT COALESCE(MAX(created_at), NOW()) FROM audit_logs), INTERVAL 30 DAY)
         GROUP BY action
         ORDER BY total DESC, action ASC
         LIMIT 5'
    ),
    'has_more' => false,
    'view_more_url' => function_exists('url_for') ? url_for('/audit_logs/index.php') : '',
];

$recentActionTotal = (int) dashboard_scalar(
    'SELECT COUNT(*)
     FROM (
         SELECT action
         FROM audit_logs
         WHERE created_at >= DATE_SUB((SELECT COALESCE(MAX(created_at), NOW()) FROM audit_logs), INTERVAL 30 DAY)
         GROUP BY action
     ) AS grouped_actions'
);

$audit_summary['has_more'] = $recentActionTotal > 5;

if ($audit_summary['as_of'] !== '') {
    $audit_summary['today'] = (int) dashboard_scalar(
        'SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at) = :as_of_date',
        [':as_of_date' => $audit_summary['as_of']]
    );

    $audit_summary['week'] = (int) dashboard_scalar(
        'SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at) BETWEEN DATE_SUB(:as_of_week, INTERVAL 6 DAY) AND :as_of_week_end',
        [':as_of_week' => $audit_summary['as_of'], ':as_of_week_end' => $audit_summary['as_of']]
    );

    $audit_summary['month'] = (int) dashboard_scalar(
        'SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at) BETWEEN DATE_SUB(:as_of_month, INTERVAL 29 DAY) AND :as_of_month_end',
        [':as_of_month' => $audit_summary['as_of'], ':as_of_month_end' => $audit_summary['as_of']]
    );
}
