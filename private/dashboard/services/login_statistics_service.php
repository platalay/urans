<?php

require_once __DIR__ . '/dashboard_shared_service.php';

$login_statistics = [
    'today' => 0,
    'week' => 0,
    'unique_users_week' => 0,
    'trend_labels' => [],
    'trend_values' => [],
    'as_of' => '',
];

$asOfDate = (string) dashboard_scalar('SELECT DATE(MAX(created_at)) FROM audit_logs', [], '');
$login_statistics['as_of'] = $asOfDate;

if ($asOfDate !== '') {
    $login_statistics['today'] = (int) dashboard_scalar(
        "SELECT COUNT(*)
         FROM audit_logs
         WHERE UPPER(COALESCE(action, '')) = 'LOGIN'
           AND DATE(created_at) = :as_of_date",
        [':as_of_date' => $asOfDate]
    );

    $login_statistics['week'] = (int) dashboard_scalar(
        "SELECT COUNT(*)
         FROM audit_logs
         WHERE UPPER(COALESCE(action, '')) = 'LOGIN'
           AND DATE(created_at) BETWEEN DATE_SUB(:as_of_date_week, INTERVAL 6 DAY) AND :as_of_date_week_end",
        [':as_of_date_week' => $asOfDate, ':as_of_date_week_end' => $asOfDate]
    );

    $login_statistics['unique_users_week'] = (int) dashboard_scalar(
        "SELECT COUNT(DISTINCT user_id)
         FROM audit_logs
         WHERE UPPER(COALESCE(action, '')) = 'LOGIN'
           AND DATE(created_at) BETWEEN DATE_SUB(:as_of_date_unique, INTERVAL 6 DAY) AND :as_of_date_unique_end
           AND user_id IS NOT NULL",
        [':as_of_date_unique' => $asOfDate, ':as_of_date_unique_end' => $asOfDate]
    );
}

$trendRows = dashboard_rows(
    "SELECT DATE(created_at) AS report_date, COUNT(*) AS total
     FROM audit_logs
     WHERE UPPER(COALESCE(action, '')) = 'LOGIN'
             AND DATE(created_at) BETWEEN DATE_SUB(:as_of_date_trend, INTERVAL 13 DAY) AND :as_of_date_trend_end
     GROUP BY DATE(created_at)
         ORDER BY DATE(created_at) ASC",
        [
            ':as_of_date_trend' => $asOfDate !== '' ? $asOfDate : date('Y-m-d'),
            ':as_of_date_trend_end' => $asOfDate !== '' ? $asOfDate : date('Y-m-d'),
        ]
);

$trendMap = [];
foreach ($trendRows as $row) {
    $trendMap[(string) ($row['report_date'] ?? '')] = (int) ($row['total'] ?? 0);
}

for ($i = 13; $i >= 0; $i--) {
    $baseDate = $asOfDate !== '' ? $asOfDate : date('Y-m-d');
    $date = date('Y-m-d', strtotime($baseDate . ' -' . $i . ' day'));
    $login_statistics['trend_labels'][] = date('d/m', strtotime($date));
    $login_statistics['trend_values'][] = $trendMap[$date] ?? 0;
}
