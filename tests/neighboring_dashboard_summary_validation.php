<?php
declare(strict_types=1);

define('PRIVATE_PATH', dirname(__DIR__) . '/private');
define('WWW_ROOT', '/URANS');
date_default_timezone_set('Asia/Bangkok');
require_once PRIVATE_PATH . '/helpers/language.php';
require_once PRIVATE_PATH . '/helpers/functions.php';
require_once PRIVATE_PATH . '/classes/StatisticsService.php';

class Database
{
    public static PDO $connection;
    public static function connect(): PDO { return self::$connection; }
}

$assertions = 0;
function summary_assert(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
Database::$connection = $db;
$db->sqliteCreateFunction('DATE_FORMAT', static function (?string $date, string $format): ?string {
    if ($format !== '%Y-%m') {
        throw new RuntimeException('Unexpected month grouping format.');
    }
    return $date === null ? null : substr($date, 0, 7);
}, 2);
$db->exec('CREATE TABLE vessel_master (id INTEGER PRIMARY KEY, deleted_at TEXT, is_active INTEGER, flag_country TEXT)');
$db->exec("INSERT INTO vessel_master VALUES (1,NULL,1,'Myanmar'),(2,NULL,0,'Myanmar'),(3,NULL,1,'Thailand'),(4,'2026-01-01',1,'Myanmar')");
$db->exec('CREATE TABLE pps_port_calls (id INTEGER PRIMARY KEY, eta_at TEXT, vessel_registration_no TEXT, vessel_name TEXT, vessel_flag TEXT)');
$db->exec('CREATE TABLE pps_catch_items (id INTEGER PRIMARY KEY, port_call_id INTEGER)');
$ranges = StatisticsService::comparisonRanges();
$start = $ranges['previous']['end'];
$end = $ranges['current']['end'];
$before = (new DateTimeImmutable($start))->modify('-1 day')->format('Y-m-d');
$after = (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d');
$insert = $db->prepare('INSERT INTO pps_port_calls VALUES (?,?,?,?,?)');
foreach ([
    [1, "$before 23:59:59", 'BEFORE', 'Before', 'Myanmar'],
    [2, "$start 00:00:00", 'R1', 'Vessel 1', 'Myanmar'],
    [3, "$end 23:59:59", 'R1', 'Renamed vessel', 'Myanmar'],
    [4, "$end 12:00:00", ' R2 ', 'Vessel 2', 'Thailand'],
    [5, "$start 12:00:00", '', 'NAME ONLY', 'Myanmar'],
    [6, "$end 12:00:00", null, ' NAME ONLY ', 'Myanmar'],
    [7, "$end 13:00:00", null, null, 'Myanmar'],
    [8, "$after 00:00:00", 'AFTER', 'After', 'Myanmar'],
    [9, null, 'NO DATE', 'No ETA', 'Myanmar'],
    [10, "$start 10:00:00", ' R1 ', 'Another trip', 'Myanmar'],
] as $row) {
    $insert->execute($row);
}
$db->exec('INSERT INTO pps_catch_items VALUES (1,2),(2,2),(3,2),(4,4),(5,4)');

$session = (object) ['role' => 'test'];
ob_start();
require_once PRIVATE_PATH . '/dashboard/services/overview_service.php';
ob_end_clean();

summary_assert(StatisticsService::portEntryCounts('1900-01-01', '1900-12-31') === [
    'trip_count' => 0, 'distinct_vessel_count' => 0,
], 'An empty period must return zero vessels and zero trips.');
summary_assert(StatisticsService::portEntryCounts($start, $end) === [
    'trip_count' => 7, 'distinct_vessel_count' => 3,
], 'PPS must include both boundary days, count calls rather than catch items, and reuse registration/name identity without a flag filter.');
$monthly = StatisticsService::monthlyUniqueVessels($start, $end);
summary_assert(count($monthly['months']) === 13 && $monthly['months'][0] === substr($start, 0, 7)
    && $monthly['months'][12] === substr($end, 0, 7), 'The unchanged rolling range must retain both partial endpoint months.');
summary_assert($monthly['values'] === array_merge([2], array_fill(0, 11, 0), [3]),
    'Deduplicate within each month, count returning vessels again in another month, and retain zero months.');
summary_assert(StatisticsService::monthlyUniqueVessels('1900-01-01', '1900-02-28') === [
    'months' => ['1900-01', '1900-02'], 'values' => [0, 0],
], 'An empty period must still supply chronological zero months.');
summary_assert(StatisticsService::rollingYearRange() === ['start' => $start, 'end' => $end], 'Cards and chart must share the same range.');

foreach (['th', 'en'] as $lang) {
    $_SESSION['lang'] = $lang;
    $session->role = 'neighboring';
    $overview = dashboard_overview_neighboring();
    summary_assert(array_column($overview, 'value') === [3, 3, 7], "$lang must count all non-deleted master vessels and PPS totals.");
    summary_assert(array_column($overview, 'unit') === ['vessels', 'vessels', 'trips'], "$lang units are incorrect.");
    summary_assert($overview[1]['meta'] === $overview[2]['meta'], 'Both PPS cards must use identical source/date metadata.');
    summary_assert(str_contains(implode(' ', $overview[0]['meta']), 'Vessel Master'), 'Master card source is missing.');
    summary_assert(str_contains(implode(' ', $overview[1]['meta']), 'PPS'), 'PPS card source is missing.');
    $expectedLabels = $lang === 'th'
        ? ['จำนวนเรือในทะเบียนเรือ', 'จำนวนเรือที่เข้าเทียบท่าในไทย (12 เดือน)', 'จำนวนเที่ยวเรือเข้าท่าในไทย (12 เดือน)']
        : ['Registered Vessels', 'Unique Vessels Entering Thai Ports (12 Months)', 'Port Entries in Thailand (12 Months)'];
    summary_assert(array_map(static fn(array $card): string => t('dashboard', $card['label']), $overview) === $expectedLabels, "$lang labels do not match the requested wording.");
    ob_start();
    include PRIVATE_PATH . '/dashboard/widgets/overview.php';
    $html = ob_get_clean();
    summary_assert(substr_count($html, 'col-xl-4 col-md-4 mb-4') === 3, 'Neighboring must render three equal columns.');
    summary_assert(substr_count($html, 'dashboard-kpi-value') === 3, 'Only three summary values may be rendered.');
    summary_assert(str_contains($html, t('dashboard', 'trips')), "$lang trip unit is missing.");
    summary_assert(!str_contains($html, t('dashboard', 'completed_in_scope_12_months'))
        && !str_contains($html, t('dashboard', 'open_notifications_in_scope')), 'Inspector operation cards must not remain.');
    include PRIVATE_PATH . '/dashboard/services/neighboring_pps_statistics_service.php';
    summary_assert(count($neighboringPpsLabels) === 13
        && $neighboringPpsLabels[0] === t('statistics', 'month_' . (int) substr($start, 5, 2)) . ' ' . substr($start, 0, 4),
        "$lang month/year labels are incorrect.");
    ob_start();
    include PRIVATE_PATH . '/dashboard/widgets/neighboring_pps_statistics.php';
    $chartHtml = ob_get_clean();
    summary_assert(str_contains($chartHtml, t('dashboard', 'neighboring_monthly_unique_vessels'))
        && !str_contains($chartHtml, 'neighboringWorkflow'), "$lang must render the PPS chart, not operational data.");
}

$session->role = 'inspector';
ob_start();
include PRIVATE_PATH . '/dashboard/widgets/overview.php';
$otherRoleHtml = ob_get_clean();
summary_assert(substr_count($otherRoleHtml, 'col-xl-3 col-md-6 mb-4') === 3, 'Other roles must retain their original column sizing.');

$accessCases = array_map(static fn(string $role): array => [$role, '/statistics/index.php'],
    ['neighboring', 'superuser', 'admin', 'inspector', 'liaison', 'international', 'executive']);
$accessCases[] = ['neighboring', '/neighboring/index.php'];
$accessCases[] = ['neighboring', '/vessel/statistics/index.php'];
foreach (['th', 'en'] as $lang) {
    foreach ($accessCases as [$role, $script]) {
        $code = 'define("PRIVATE_PATH",' . var_export(PRIVATE_PATH, true) . ');'
            . 'require PRIVATE_PATH."/helpers/language.php";require PRIVATE_PATH."/helpers/functions.php";'
            . '$_SESSION["lang"]=' . var_export($lang, true) . ';'
            . '$_SERVER["SCRIPT_FILENAME"]=PRIVATE_PATH."/../public".' . var_export($script, true) . ';'
            . '$_SERVER["REQUEST_URI"]="/URANS/%73tatistics/index.php/extra?x=1";'
            . '$session=new class {public $role=' . var_export($role, true) . ';function is_logged_in(){return true;}};'
            . 'http_response_code(200);ob_start();register_shutdown_function(function(){'
            . '$body=ob_get_clean();echo json_encode(["status"=>http_response_code(),"body"=>$body]);});'
            . 'require_login();echo "ALLOWED";';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Unable to start authorization test.');
        }
        $output = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        summary_assert(proc_close($process) === 0, 'Authorization test failed: ' . $stderr);
        $response = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        summary_assert($response === ['status' => 200, 'body' => 'ALLOWED'],
            "$lang Statistics access changed incorrectly for $role.");
    }
}
$layouts = require PRIVATE_PATH . '/dashboard/dashboard_config.php';
summary_assert($layouts['neighboring'] === [
    [['code' => 'overview', 'width' => 12]], [['code' => 'neighboring_pps_statistics', 'width' => 12]],
], 'Neighboring must not load the operational statistics widget.');
echo "PASS: $assertions neighboring dashboard assertions (SQLite memory and authorization subprocesses only).", PHP_EOL;
