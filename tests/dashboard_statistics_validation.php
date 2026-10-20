<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/private/config/config.php';
date_default_timezone_set('Asia/Bangkok');
if (APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('Dashboard regression requires a local development server.');
}

class Database
{
    public static PDO $connection;
    public static function connect(): PDO { return self::$connection; }
}

function dashboard_test_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO('mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, $options);
$name = 'urans_test_dashboard_' . bin2hex(random_bytes(6));
$log = sys_get_temp_dir() . '/' . $name . '.log';
$previousLog = ini_set('error_log', $log);
$created = false;
try {
    $admin->exec('CREATE DATABASE `' . $name . '`');
    $created = true;
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, $options);
    $db->exec("SET time_zone = '+07:00'");
    dashboard_test_assert($db->query('SELECT DATABASE()')->fetchColumn() === $name, 'Dashboard test is not isolated.');
    $db->exec('CREATE TABLE audit_logs LIKE `' . DB_NAME . '`.audit_logs');
    Database::$connection = $db;
    $services = dirname(__DIR__) . '/private/dashboard/services';
    $cases = [
        'empty' => [],
        'mixed-boundaries' => [
            ['2026-10-20 23:59:59', 'LOGIN', 1], ['2026-10-20 00:00:00', 'login', 1],
            ['2026-10-19 12:00:00', 'LOGIN', 2], ['2026-10-14 00:00:00', 'LOGIN', 3],
            ['2026-10-13 23:59:59', 'LOGIN', 4], ['2026-10-07 00:00:00', 'LOGIN', 5],
            ['2026-10-06 23:59:59', 'LOGIN', 6], ['2026-09-21 00:00:00', 'UPDATE', 1],
            ['2026-09-20 23:59:59', 'UPDATE', 1], ['2026-10-20 10:00:00', 'LOGIN', null],
            ['2026-10-20 11:00:00', 'UPDATE', 1],
        ],
        'audit-without-logins' => [['2026-10-20 12:00:00', 'UPDATE', 1]],
    ];
    foreach ($cases as $case => $rows) {
        $db->exec('DELETE FROM audit_logs');
        $insert = $db->prepare('INSERT INTO audit_logs (created_at,action,user_id) VALUES (?,?,?)');
        foreach ($rows as $row) { $insert->execute($row); }
        include $services . '/audit_summary_service.php';
        include $services . '/login_statistics_service.php';
        $asOf = (string)$db->query('SELECT DATE(MAX(created_at)) FROM audit_logs')->fetchColumn();
        $count = static function (string $sql, array $params) use ($db): int {
            $statement = $db->prepare($sql);
            $statement->execute($params);
            return (int)$statement->fetchColumn();
        };
        $expectedAudit = ['today' => 0, 'week' => 0, 'month' => 0];
        $expectedLogin = ['today' => 0, 'week' => 0, 'unique_users_week' => 0];
        $expectedTrend = array_fill(0, 14, 0);
        if ($asOf !== '') {
            foreach (['today' => 0, 'week' => 6, 'month' => 29] as $metric => $days) {
                $start = date('Y-m-d', strtotime($asOf . ' -' . $days . ' day'));
                $params = [$start, $asOf];
                $expectedAudit[$metric] = $count('SELECT COUNT(*) FROM audit_logs WHERE DATE(created_at) >= ? AND DATE(created_at) <= ?', $params);
                if ($metric !== 'month') {
                    $expectedLogin[$metric] = $count("SELECT COUNT(*) FROM audit_logs WHERE UPPER(COALESCE(action,''))='LOGIN' AND DATE(created_at) >= ? AND DATE(created_at) <= ?", $params);
                }
            }
            $expectedLogin['unique_users_week'] = $count("SELECT COUNT(DISTINCT user_id) FROM audit_logs WHERE UPPER(COALESCE(action,''))='LOGIN' AND DATE(created_at) >= ? AND DATE(created_at) <= ?", [date('Y-m-d', strtotime($asOf . ' -6 day')), $asOf]);
            for ($i = 0; $i < 14; $i++) {
                $date = date('Y-m-d', strtotime($asOf . ' -' . (13 - $i) . ' day'));
                $expectedTrend[$i] = $count("SELECT COUNT(*) FROM audit_logs WHERE UPPER(COALESCE(action,''))='LOGIN' AND DATE(created_at)=?", [$date]);
            }
        }
        foreach ($expectedAudit as $metric => $value) {
            dashboard_test_assert($audit_summary[$metric] === $value, "$case Audit $metric does not match independent SQL.");
        }
        foreach ($expectedLogin as $metric => $value) {
            dashboard_test_assert($login_statistics[$metric] === $value, "$case Login $metric does not match independent SQL.");
        }
        dashboard_test_assert($login_statistics['trend_values'] === $expectedTrend, "$case trend does not match independent per-day SQL.");
        dashboard_test_assert(count($login_statistics['trend_labels']) === 14, 'Trend must retain fourteen labels.');
        dashboard_test_assert($audit_summary['as_of'] === $asOf && $login_statistics['as_of'] === $asOf, 'As-of date changed.');
        if ($case === 'mixed-boundaries') {
            dashboard_test_assert($expectedAudit === ['today' => 4, 'week' => 6, 'month' => 10], 'Synthetic Audit boundary expectations are incorrect.');
            dashboard_test_assert($expectedLogin === ['today' => 3, 'week' => 5, 'unique_users_week' => 3] && array_sum($expectedTrend) === 7, 'Synthetic Login boundary expectations are incorrect.');
        }
        echo 'PASS: Dashboard ' . $case . ' ' . json_encode(['audit' => $expectedAudit, 'login' => $expectedLogin, 'trend' => $expectedTrend]), PHP_EOL;
    }
    dashboard_test_assert(!is_file($log) || filesize($log) === 0, 'Dashboard queries wrote unexpected errors to the isolated PHP log.');
} finally {
    if ($created) { $admin->exec('DROP DATABASE `' . $name . '`'); }
    ini_set('error_log', $previousLog);
    if (is_file($log)) { unlink($log); }
}
