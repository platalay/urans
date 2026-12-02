<?php
declare(strict_types=1);

define('PRIVATE_PATH', dirname(__DIR__) . '/private');
require_once PRIVATE_PATH . '/helpers/language.php';

function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function url_for($path): string { return '/URANS' . $path; }
function csrf_field(): string { return ''; }
function display_errors(array $errors): string { return '<div class="errors">' . h(implode(' ', $errors)) . '</div>'; }

if (($argv[1] ?? '') === '--worker') {
    $_GET = json_decode($argv[3], true, 512, JSON_THROW_ON_ERROR);
    $_SESSION = ['lang' => $argv[4] ?? 'en'];
    $session = new class($argv[2]) {
        public function __construct(public string $role) {}
        public function is_logged_in(): bool { return $this->role !== 'anonymous'; }
    };
    $redirect = null;
    function redirect_to($path): void { global $redirect; $redirect = $path; exit; }
    $helpers = file_get_contents(PRIVATE_PATH . '/helpers/functions.php');
    $start = strpos($helpers, 'function require_role(');
    $end = strpos($helpers, '// Role Redirect', $start);
    if ($start === false || $end === false) { throw new RuntimeException('Role helper not found'); }
    eval(substr($helpers, $start, $end - $start));

    class Database {
        public static PDO $connection;
        public static function connect(): PDO { return self::$connection; }
    }
    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, vessel_name TEXT, registry_no TEXT, notification_date TEXT, notification_time TEXT)');
    $stmt = $db->prepare('INSERT INTO notifications VALUES (?, ?, ?, ?, ?)');
    foreach ([
        [41, 'Same <Vessel>', 'REG/"1"', '2026-05-31', '09:00:00'],
        [42, 'Same <Vessel>', 'REG/"1"', '2026-05-31', '20:22:00'],
        [43, 'Other date', 'REG/2', '2026-06-01', '10:00:00'],
    ] as $row) {
        $stmt->execute($row);
    }
    Database::$connection = $db;
    if (isset($_GET['simulate_sql_failure'])) {
        $db->exec('DROP TABLE notifications');
    }

    http_response_code(200);
    ob_start();
    register_shutdown_function(static function (): void {
        global $redirect;
        echo json_encode([
            'status' => http_response_code(),
            'redirect' => $redirect,
            'html' => ob_get_clean(),
        ], JSON_THROW_ON_ERROR);
    });
    $source = file_get_contents(dirname(__DIR__) . '/public/inspector/notification/select_task.php');
    $start = strpos($source, 'require_role(');
    if ($start === false) { throw new RuntimeException('Selection guard not found'); }
    $source = substr($source, $start);
    $source = preg_replace("/^include\\(SHARED_PATH\\s*\\.\\s*'\\/[^']+'\\);\\s*$/m", '', $source);
    eval($source);
    exit;
}

$assertions = 0;
function entry_check(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
    echo 'PASS: ' . $message . PHP_EOL;
}
function entry_request(string $role, array $query, string $lang = 'en'): array
{
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', $role, json_encode($query, JSON_THROW_ON_ERROR), $lang], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Unable to start selection fixture'); }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) { throw new RuntimeException('Fixture failed: ' . $errors); }
    $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
    $expectedSqlFailure = isset($query['simulate_sql_failure']);
    $taskLabel = is_string($query['task'] ?? null) ? $query['task'] : 'invalid task';
    entry_check($expectedSqlFailure ? str_contains($errors, '[NOTIFICATION_TASK_SELECTION]') : $errors === '', 'technical error handling for ' . $taskLabel);
    return $result;
}

$routes = [
    'preliminary_weight' => '/inspector/preliminary_weight/add.php',
    'notification_port' => '/inspector/notification_port/add.php',
    'transhipment_control' => '/transhipment_controls/create.php',
];
foreach ($routes as $task => $route) {
    foreach (['th', 'en'] as $lang) {
        $base = ['task' => $task, 'date' => '2026-05-31'];
        $result = entry_request('inspector', $base, $lang);
        $html = $result['html'];
        entry_check($result['status'] === 200 && str_contains($html, 'value="41"') && str_contains($html, 'value="42"') && !str_contains($html, 'value="43"'), "$task/$lang date filters all matching notifications");
        entry_check(str_contains($html, 'Same &lt;Vessel&gt;') && str_contains($html, 'REG/&quot;1&quot;') && str_contains($html, '09:00:00') && str_contains($html, '20:22:00'), "$task/$lang escaped vessel, registry and distinct times");
        $dom = new DOMDocument();
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        entry_check($xpath->query('//*[@id="selection-vessels"]//*[@id="selection-date"]')->length === 0
            && $xpath->query('//*[@id="selection-vessels"]//*[@id="selection-notification"]')->length === 1,
            "$task/$lang clearing stale vessels preserves the date controls");
        $opened = entry_request('inspector', $base + ['open' => '1', 'notification_id' => '42'], $lang);
        $expected = '/URANS' . $route . '?notification_id=42' . ($task === 'transhipment_control' ? '&return_to=transhipment_control_list' : '');
        entry_check($opened['redirect'] === $expected, "$task/$lang routes to existing form with selected ID");
        $mismatch = entry_request('inspector', $base + ['open' => '1', 'notification_id' => '43'], $lang);
        entry_check($mismatch['status'] === 400 && $mismatch['redirect'] === null, "$task/$lang rejects notification from another date");
    }
}
foreach (['', '2026-02-29', '2026-13-01', '0000-01-01', '2026-5-31', ['2026-05-31']] as $date) {
    $result = entry_request('inspector', ['task' => 'notification_port', 'date' => $date, 'open' => '1', 'notification_id' => '41']);
    entry_check($result['status'] === 400 && $result['redirect'] === null, 'invalid/empty/array date rejected');
}
foreach (['', '0', '-1', '41oops', '0041', ['41']] as $id) {
    $result = entry_request('inspector', ['task' => 'notification_port', 'date' => '2026-05-31', 'open' => '1', 'notification_id' => $id]);
    entry_check($result['status'] === 400 && $result['redirect'] === null, 'invalid/empty/array ID rejected');
}
foreach (['admin', 'superuser', 'liaison', 'neighboring', 'international', 'executive', 'anonymous'] as $role) {
    foreach ($routes as $task => $route) {
        $result = entry_request($role, ['task' => $task, 'date' => '2026-05-31']);
        $allowed = $role === 'superuser' && $task === 'notification_port';
        $denied = $role === 'admin'
            ? $result['status'] === 403 && $result['redirect'] === null
            : $result['redirect'] === ($role === 'anonymous' ? '/URANS/login.php' : '/URANS/index.php');
        entry_check($allowed ? $result['redirect'] === null && $result['status'] === 200 : $denied, "$role/$task enforces operational form permissions");
    }
}
foreach (['', 'unknown', ['notification_port']] as $task) {
    $result = entry_request('inspector', ['task' => $task]);
    entry_check($result['status'] === 404 && $result['redirect'] === null, 'unknown/array task rejected');
}
foreach (['th', 'en'] as $lang) {
    $_SESSION = ['lang' => $lang];
    $empty = entry_request('inspector', ['task' => 'notification_port', 'date' => '2027-01-01'], $lang);
    entry_check(str_contains($empty['html'], t('notification_task_selection', 'no_notifications')) && !str_contains($empty['html'], 'name="notification_id"'), "$lang empty date has explicit message and no selectable vessel");
    $failure = entry_request('inspector', ['task' => 'notification_port', 'date' => '2026-05-31', 'simulate_sql_failure' => '1'], $lang);
    entry_check($failure['status'] === 500 && str_contains($failure['html'], t('notification_task_selection', 'load_failed')) && !str_contains($failure['html'], 'SQLSTATE'), "$lang SQL failure logged with safe localized message");
}

$helpers = file_get_contents(PRIVATE_PATH . '/helpers/functions.php');
$start = strpos($helpers, 'function is_operational_records_read_only(');
$end = strpos($helpers, '// Role Redirect', $start);
eval(substr($helpers, $start, $end - $start));
$session = (object) ['role' => 'inspector'];
$source = file_get_contents(dirname(__DIR__) . '/public/inspector/notification/data.php');
$start = strpos($source, 'function respond_notification_data(');
$end = strpos($source, "\ntry {", $start);
if ($start === false || $end === false) { throw new RuntimeException('Notification render functions not found'); }
eval(substr($source, $start, $end - $start));
foreach (['th', 'en'] as $lang) {
    $_SESSION = ['lang' => $lang];
    foreach ([[0, 0, 'pending', 'secondary'], [0, 2, 'pending', 'secondary'], [1, 2, 'partial', 'warning'], [2, 2, 'complete', 'success'], [3, 2, 'complete', 'success'], [1, 0, 'complete', 'success']] as [$count, $ports, $state, $color]) {
        entry_check(get_transhipment_state($count, $ports) === $state, "$lang count $count/$ports retains existing status rule");
        $html = render_transhipment_badge(42, $count, $ports, true);
        entry_check(str_contains($html, 'notification_id=42&amp;return_to=notification_list') && str_contains($html, 'badge-' . $color) && str_contains($html, t('notification', 'transhipment_' . $state)), "$lang count $count/$ports button routes and styles match status");
    }
    foreach (['ACTIVE', 'CANCELLED', 'COMPLETED'] as $status) {
        $canManage = !in_array($status, ['CANCELLED', 'COMPLETED'], true);
        $badge = render_transhipment_badge(42, 1, 2, $canManage);
        entry_check(str_contains($badge, '<a ') === $canManage, "$lang/$status retains control-create availability");
        $actions = render_action_buttons(['id' => 42, 'notification_status' => $status, 'has_weight' => 1, 'has_port' => 1]);
        entry_check(!str_contains($actions, 'transhipment_controls/create.php') && !str_contains($actions, 'fa-exchange-alt'), "$lang/$status removes duplicate control action");
    }
}
$session->role = 'admin';
foreach (['th', 'en'] as $lang) {
    $_SESSION['lang'] = $lang;
    $input = ['records' => 'risk'];
    $actions = render_action_buttons(['id' => 42, 'notification_status' => 'ACTIVE']);
    entry_check(substr_count($actions, '<a ') === 1 && str_contains($actions, 'risk_result.php?id=42')
        && !str_contains($actions, 'edit.php') && !str_contains($actions, 'delete'),
        "$lang Admin risk actions contain only stored-result View");
    entry_check(!str_contains(render_weight_badge(42, false), '<a ')
        && !str_contains(render_port_badge(42, true), '<a ')
        && !str_contains(render_risk_badge(['risk_status' => 'PENDING'], true), '<a '),
        "$lang Admin status badges cannot open mutation or assessment routes");
}
echo 'Assertions: ' . $assertions . '; failures: 0' . PHP_EOL;
