<?php

function vessel_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__);
$sandbox = sys_get_temp_dir() . '/urans_vessel_test_' . bin2hex(random_bytes(6));
mkdir($sandbox . '/public/vessel', 0777, true);
mkdir($sandbox . '/private', 0777, true);
copy($root . '/public/vessel/upload_registry.php', $sandbox . '/public/vessel/upload_registry.php');
$bootstrap = <<<'PHP'
<?php
require SOURCE_ROOT . '/private/helpers/functions.php';
require SOURCE_ROOT . '/private/helpers/auth.php';
define('WWW_ROOT', '/URANS');
$_SESSION = [];
$session = new class {
    public $role;
    public function __construct() { $this->role = $_SERVER['HTTP_X_TEST_ROLE'] ?? 'guest'; }
    public function is_logged_in() { return $this->role !== 'guest'; }
};
function t($group, $key) {
    $lang = ($_SERVER['HTTP_X_TEST_LANG'] ?? 'en') === 'th' ? 'th' : 'en';
    $strings = require SOURCE_ROOT . '/private/lang/' . $lang . '/' . $group . '.php';
    return $strings[$key] ?? $key;
}
class Database { public static function connect() { throw new RuntimeException('Unexpected database access'); } }
class Audit { public static function log(...$args) { throw new RuntimeException('Unexpected audit event'); } }
class NotificationService { public static function dispatch(...$args) { throw new RuntimeException('Unexpected notification'); } }
PHP;
file_put_contents($sandbox . '/private/initialize.php', "<?php define('SOURCE_ROOT', " . var_export($root, true) . "); ?>\n" . $bootstrap);
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
vessel_test_assert($socket !== false, 'Unable to reserve sandbox port.');
$address = stream_socket_get_name($socket, false);
fclose($socket);
$server = null;
$pipes = [];
try {
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', $sandbox . '/public'], [0 => ['pipe', 'r'], 1 => ['file', $sandbox . '/stdout.log', 'a'], 2 => ['file', $sandbox . '/stderr.log', 'a']], $pipes);
    vessel_test_assert(is_resource($server), 'Unable to start isolated PHP server.');
    $deadline = microtime(true) + 5;
    do {
        $ready = @stream_socket_client('tcp://' . $address, $errno, $error, 0.2);
    } while ($ready === false && microtime(true) < $deadline);
    vessel_test_assert(is_resource($ready), 'Sandbox HTTP server did not start.');
    fclose($ready);
    $request = static function (string $method, string $role, string $query = '', string $content = '', string $lang = 'en') use ($address): array {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => "X-Test-Role: $role\r\nX-Test-Lang: $lang\r\nContent-Type: application/x-www-form-urlencoded",
            'content' => $content,
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
        ]]);
        $body = file_get_contents('http://' . $address . '/vessel/upload_registry.php' . $query, false, $context);
        return ['headers' => implode("\n", $http_response_header), 'body' => $body];
    };
    foreach (['superuser', 'admin', 'liaison', 'neighboring'] as $role) {
        foreach (['en', 'th'] as $lang) {
            $result = $request('POST', $role, '', 'action=merge_master&batch_id=1', $lang);
            vessel_test_assert(strpos($result['headers'], '410 Gone') !== false, 'Retired merge must return 410: ' . $role);
            vessel_test_assert(strpos($result['body'], '/URANS/vessel/import.php') !== false, 'Missing current import guidance.');
            vessel_test_assert(strpos($result['body'], 'legacy_merge_retired') === false, 'Missing translation.');
        }
    }
    foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD'] as $method) {
        $result = $request($method, 'liaison', '?action=merge_master&batch_id=1', 'action=other&batch_id=1');
        vessel_test_assert(strpos($result['headers'], '302 Found') !== false && strpos($result['headers'], 'Location: /URANS/vessel/import.php') !== false, 'Alternate request must retain safe redirect: ' . $method);
    }
    foreach (['guest' => '/login.php', 'inspector' => '/index.php', 'executive' => '/index.php', 'international' => '/index.php'] as $role => $target) {
        foreach (['GET', 'POST'] as $method) {
            $result = $request($method, $role, '', 'action=merge_master');
            vessel_test_assert(strpos($result['headers'], '302 Found') !== false && strpos($result['headers'], 'Location: /URANS' . $target) !== false, 'Original permission guard failed: ' . $role);
        }
    }
    $legacy = file_get_contents($root . '/public/vessel/upload_registry.php');
    vessel_test_assert(preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE)\b/i', $legacy) === 0 && strpos($legacy, 'Database::') === false && strpos($legacy, 'Audit::') === false && strpos($legacy, 'NotificationService::') === false, 'Legacy write/event path remains.');
    echo "PASS: legacy HTTP 410, TH/EN guidance, original GET/role guards, alternate methods and no database/audit/notification calls\n";
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
        proc_close($server);
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
    rmdir($sandbox);
}