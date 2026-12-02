<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/classes/NotificationFormValidation.php';

if (($argv[1] ?? '') === '--worker') {
    $role = $argv[2];
    $route = $argv[3];
    $_SERVER['REQUEST_METHOD'] = $argv[4];
    $_SESSION = [];
    $_GET = ['id' => $route === 'view' ? '10' : '5'];
    $_POST = [
        'id' => '5',
        'port_id' => $argv[5] ?? '20',
        'port_order' => '1',
    ];
    $session = new class($role) {
        public function __construct(public string $role) {}
        public function is_logged_in(): bool { return true; }
        public function get_user_id(): int { return 1; }
    };

    $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE ref_port (id INTEGER PRIMARY KEY, port_name_th TEXT, port_name_en TEXT, license_no TEXT, pipo_center TEXT, operator_name TEXT, province TEXT, port_activity_type TEXT, is_active INTEGER, created_at TEXT, updated_at TEXT)');
    $db->exec("INSERT INTO ref_port (id, port_name_th, is_active) VALUES (10, 'Original', 1), (20, 'Inactive', 0)");
    $db->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY, vessel_name TEXT, registry_no TEXT, notification_status TEXT)');
    $db->exec("INSERT INTO notifications VALUES (3, 'Fixture vessel', '', 'ACTIVE')");
    $db->exec('CREATE TABLE notification_port (id INTEGER PRIMARY KEY, notification_id INTEGER, port_id INTEGER, port_order INTEGER, arrival_date TEXT, arrival_time TEXT, unloading_date TEXT, unloading_time TEXT, remark TEXT)');
    $db->exec('INSERT INTO notification_port (id, notification_id, port_id, port_order) VALUES (5, 3, 10, 1)');

    class Database {
        public static PDO $connection;
        public static function connect(): PDO { return self::$connection; }
    }
    class PortAuditPortRepository {
        public static function connect(): self { return new self(); }
        public function getPortMasterRows(): array { return []; }
    }
    class Audit {
        public static function log(...$args): bool { return true; }
    }
    class NotificationService {
        public static function dispatch(...$args): void {}
    }
    function t($group, $key): string { return $key; }
    function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
    function url_for($path): string { return $path; }
    function redirect_to($path): void {
        global $redirect;
        $redirect = $path;
        port_access_finish();
        exit;
    }
    function set_flash_message($message): void {}
    function is_post_request(): bool { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
    function csrf_verify(): bool { return true; }
    function csrf_field(): string { return ''; }
    function require_login(): void {
        global $session;
        if (!$session->is_logged_in()) { redirect_to('/login.php'); }
    }

    $functions = file_get_contents(dirname(__DIR__) . '/private/helpers/functions.php');
    $start = strpos($functions, 'function require_role(');
    $end = strpos($functions, '// Role Redirect', $start);
    if ($start === false || $end === false) { throw new RuntimeException('Role helper not found'); }
    eval(substr($functions, $start, $end - $start));
    require_once dirname(__DIR__) . '/private/helpers/auth.php';
    Database::$connection = $db;

    function port_access_finish(): void
    {
        global $db, $redirect, $fixture_finished;
        if ($fixture_finished) { return; }
        $fixture_finished = true;
        $output = ob_get_clean();
        echo json_encode([
            'status' => http_response_code(),
            'redirect' => $redirect,
            'has_table' => str_contains($output, 'id="portTable"'),
            'has_comparison' => str_contains($output, 'id="refPortTable"'),
            'has_delete' => str_contains($output, 'btn-delete-port') || str_contains($output, '/port/delete.php'),
            'has_invalid_port_error' => str_contains($output, 'invalid_port_selection'),
            'port_id' => (int) $db->query('SELECT port_id FROM notification_port WHERE id = 5')->fetchColumn(),
            'port_count' => (int) $db->query('SELECT COUNT(*) FROM ref_port')->fetchColumn(),
        ], JSON_THROW_ON_ERROR);
    }

    $paths = [
        'comparison' => '/public/ref_port/index.php',
        'comparison_create' => '/public/ref_port/create.php',
        'comparison_edit' => '/public/ref_port/edit.php',
        'comparison_view' => '/public/ref_port/view.php',
        'list' => '/public/port/index.php',
        'view' => '/public/port/view.php',
        'legacy_add' => '/public/port/add.php',
        'legacy_edit' => '/public/port/edit.php',
        'legacy_delete' => '/public/port/delete.php',
        'notification_edit' => '/public/inspector/notification_port/edit.php',
    ];
    $code = file_get_contents(dirname(__DIR__) . $paths[$route]);
    $start = strpos($code, 'require_role');
    if ($route === 'legacy_delete') {
        $start = strpos($code, 'require_login');
    }
    if ($start === false) { throw new RuntimeException('Route guard not found'); }
    $code = substr($code, $start);
    $code = preg_replace("/^\\s*include\\(SHARED_PATH\\s*\\.\\s*'\\/[^']+'\\);\\s*$/m", '', $code);
    if ($route === 'legacy_add' || $route === 'legacy_edit') {
        $code = str_replace('    exit;', "    throw new RuntimeException('fixture_exit');", $code);
    }

    http_response_code(200);
    $redirect = null;
    $fixture_finished = false;
    ob_start();
    register_shutdown_function('port_access_finish');
    try {
        eval('?><?php ' . $code);
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'fixture_exit') {
            throw $exception;
        }
    }
    port_access_finish();
    exit;
}

function port_access_check(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException('FAIL: ' . $message); }
    echo 'PASS: ' . $message . PHP_EOL;
}

function port_access_request(string $role, string $route, string $method = 'GET', string $portId = '20'): array
{
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', $role, $route, $method, $portId], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) { throw new RuntimeException('Unable to start fixture'); }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) { throw new RuntimeException('Fixture failed: ' . $errors); }
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

$roles = ['admin', 'superuser', 'inspector', 'liaison', 'neighboring', 'international', 'executive'];
foreach ($roles as $role) {
    $comparison = port_access_request($role, 'comparison');
    port_access_check(($role === 'admin' && $comparison['has_comparison'] && $comparison['redirect'] === null)
        || ($role !== 'admin' && !$comparison['has_comparison'] && $comparison['redirect'] !== null),
        $role . ' comparison page permission');
    foreach (['comparison_create', 'comparison_edit', 'comparison_view'] as $route) {
        $result = port_access_request($role, $route);
        port_access_check($result['redirect'] !== null && ($role === 'admin'
            ? str_starts_with($result['redirect'], '/ref_port/index.php')
            : $result['redirect'] === '/index.php'), $role . ' ' . $route . ' URL permission');
    }
    $list = port_access_request($role, 'list');
    $canView = in_array($role, ['admin', 'superuser', 'inspector', 'liaison'], true);
    port_access_check($canView ? ($list['has_table'] && !$list['has_delete']) : (!$list['has_table'] && $list['redirect'] !== null),
        $role . ' reference list is read-only and respects existing access');
    $view = port_access_request($role, 'view');
    port_access_check($canView ? $view['redirect'] === null : $view['redirect'] !== null,
        $role . ' reference details permission');
    foreach (['legacy_add', 'legacy_edit', 'legacy_delete'] as $route) {
        $result = port_access_request($role, $route, 'POST');
        port_access_check(($result['status'] === 403 || $result['redirect'] !== null) && $result['port_count'] === 2,
            $role . ' cannot write through ' . $route);
    }
}
$legacyAdd = port_access_request('admin', 'legacy_add');
port_access_check($legacyAdd['redirect'] === '/ref_port/index.php', 'legacy add URL directs admin to PIPO flow');
foreach (['GET', 'POST'] as $method) {
    $result = port_access_request('admin', 'notification_edit', $method, '20');
    port_access_check($result['status'] === 403 && $result['port_id'] === 10,
        'admin operational landing-port edit is forbidden for ' . $method);
}
foreach (['999', '0', '10x'] as $invalidId) {
    $result = port_access_request('inspector', 'notification_edit', 'POST', $invalidId);
    port_access_check($result['has_invalid_port_error'] && $result['port_id'] === 10,
        'notification edit rejects invalid port ID ' . $invalidId);
}
$valid = port_access_request('inspector', 'notification_edit', 'POST', '20');
port_access_check($valid['port_id'] === 20 && $valid['redirect'] !== null,
    'notification edit accepts an existing inactive reference port');
