<?php

function pps_ui_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$root = dirname(__DIR__);
$sandbox = sys_get_temp_dir() . '/urans_pps_ui_' . bin2hex(random_bytes(6));
mkdir($sandbox . '/private', 0777, true);
mkdir($sandbox . '/public/pps/data', 0777, true);
foreach (['port_calls.php', 'port_calls_data.php', 'catch_items.php', 'catch_items_data.php'] as $file) {
    copy($root . '/public/pps/data/' . $file, $sandbox . '/public/pps/data/' . $file);
}
mkdir($sandbox . '/public/pps_vessel_mapping', 0777, true);
copy($root . '/public/pps_vessel_mapping/index.php', $sandbox . '/public/pps_vessel_mapping/index.php');
$bootstrap = <<<'PHP'
<?php
define('PRIVATE_PATH', SOURCE_ROOT . '/private');
define('SHARED_PATH', PRIVATE_PATH . '/shared');
define('WWW_ROOT', '');
define('CSRF_TOKEN_NAME', 'pps_preview_token');
session_name('URANS_PPS_UI_TEST');
session_start();
$_SESSION['lang'] = $_GET['test_lang'] ?? $_SESSION['lang'] ?? 'en';
$_SESSION['role'] = $_GET['test_role'] ?? $_SESSION['role'] ?? 'admin';
require PRIVATE_PATH . '/helpers/functions.php';
require PRIVATE_PATH . '/helpers/auth.php';
require PRIVATE_PATH . '/helpers/csrf.php';
require PRIVATE_PATH . '/helpers/role_theme_helper.php';
function current_lang() { return $_SESSION['lang']; }
function t($group, $key) {
    $strings = require PRIVATE_PATH . '/lang/' . $_SESSION['lang'] . '/' . $group . '.php';
    return $strings[$key] ?? $key;
}
$session = new class {
    public $role;
    public $full_name = 'Synthetic PPS user';
    public function __construct() { $this->role = $_SESSION['role']; }
    public function is_logged_in() { return true; }
    public function get_user_id() { return 1; }
};
class User {
    public static function find_by_id($id) { return ['profile_image' => '']; }
}
class NotificationService {
    public static function unread_count($id) { return 0; }
    public static function latest($id, $limit) { return []; }
}
class Database {
    public static function connect() {
        $db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE pps_port_calls (id INTEGER PRIMARY KEY, eta_at TEXT, vessel_name TEXT, vessel_registration_no TEXT, vessel_flag TEXT, noti_no TEXT, pir_no TEXT, inspection_office TEXT, psm_port TEXT, post_inspection_port TEXT, berth_date TEXT, departure_date TEXT, has_cargo INTEGER, will_unload INTEGER)');
        $db->exec('CREATE TABLE pps_catch_items (id INTEGER PRIMARY KEY, port_call_id INTEGER, import_batch_id INTEGER, line_no INTEGER, fishery_product TEXT, species_name TEXT, quantity_kg REAL, value_amount REAL, source_row_no INTEGER)');
        $db->exec('CREATE TABLE vessel_master (id INTEGER PRIMARY KEY, vessel_name TEXT, registry_id TEXT, license_no TEXT)');
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, full_name TEXT, username TEXT)');
        $db->exec('CREATE TABLE pps_vessel_mapping (mapping_id INTEGER PRIMARY KEY, source_vessel_name TEXT, source_registration_no TEXT, normalized_vessel_name TEXT, normalized_registration_no TEXT, vessel_id INTEGER, match_method TEXT, confidence_score REAL, verified_by INTEGER, verified_at TEXT, updated_at TEXT)');
        $db->exec("INSERT INTO vessel_master VALUES (1,'Synthetic master vessel','MASTER-REG','MASTER-LIC')");
        $db->exec("INSERT INTO users VALUES (1,'Synthetic verifier','synthetic')");
        $mapping = $db->prepare('INSERT INTO pps_vessel_mapping VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $port = $db->prepare('INSERT INTO pps_port_calls VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $catch = $db->prepare('INSERT INTO pps_catch_items VALUES (?,?,?,?,?,?,?,?,?)');
        for ($i=1; $i<=25; $i++) {
            $port->execute([$i, sprintf('2026-10-%02d 12:00:00', $i), sprintf('Synthetic long vessel name %02d', $i), sprintf('REG-123456789012345-%02d', $i), 'MYANMAR', 'NOTI-' . $i, 'PIR-' . $i, 'Synthetic inspection office with long description', 'Synthetic arrival port with long description', 'Synthetic inspection port with long description', '2026-10-26 13:00:00', '2026-10-27 14:00:00', $i % 2, 0]);
            $catch->execute([$i + 100, $i, $i % 2 + 1, $i, 'Synthetic fishery product description', sprintf('Species-%02d', $i), $i * 10, $i * 100, $i + 5]);
            $mapping->execute([$i, sprintf('Synthetic mapping vessel %02d', $i), 'REG-' . $i, 'Synthetic mapping vessel ' . $i, 'REG-' . $i, 1, 'MANUAL', 100, 1, '2026-10-22 10:00:00', '2026-10-22 10:00:00']);
        }
        return $db;
    }
}
$database = Database::connect();
PHP;
file_put_contents($sandbox . '/private/initialize.php', "<?php define('SOURCE_ROOT', " . var_export($root, true) . "); ?>\n" . $bootstrap);
$router = <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (strpos($path, '/assets/') === 0) { return false; }
if ($path === '/notifications/fetch.php') {
    header('Content-Type: application/json');
    echo '{"unread_count":0,"notifications":[]}';
    return;
}
if (in_array($path, ['/pps/data/port_calls.php', '/pps/data/port_calls_data.php', '/pps/data/catch_items.php', '/pps/data/catch_items_data.php', '/pps_vessel_mapping/index.php'], true)) {
    require __DIR__ . '/public' . $path;
    return;
}
http_response_code(404);
PHP;
file_put_contents($sandbox . '/router.php', $router);
if (in_array('--prepare', $argv, true)) {
    echo $sandbox . PHP_EOL;
    return;
}
$process = null;
try {
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    pps_ui_assert($socket !== false, 'Unable to allocate preview port: ' . $error);
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $process = proc_open([PHP_BINARY, '-S', $address, '-t', $root . '/public', $sandbox . '/router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $sandbox . '/server.log', 'a'], 2 => ['file', $sandbox . '/server.log', 'a']], $pipes);
    pps_ui_assert(is_resource($process), 'Unable to start PPS preview.');
    fclose($pipes[0]);
    for ($attempt=0; $attempt<50; $attempt++) {
        $ready = @fsockopen('127.0.0.1', (int) substr(strrchr($address, ':'), 1));
        if ($ready) { fclose($ready); break; }
        usleep(100000);
    }
    pps_ui_assert((bool) $ready, 'PPS preview not ready.');
    $request = static function (string $page, string $role, string $language, ?array $post = null) use ($address): array {
        $options = ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10];
        if ($post !== null) {
            $options += ['method' => 'POST', 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => http_build_query($post)];
        }
        $body = file_get_contents('http://' . $address . '/pps/data/' . $page . '?test_role=' . $role . '&test_lang=' . $language,
            false, stream_context_create(['http' => $options]));
        return [$http_response_header[0], $body];
    };
    foreach (['th', 'en'] as $language) {
        foreach (['admin', 'superuser', 'liaison'] as $role) {
            foreach ([1 => 10, 2 => 10, 3 => 5] as $page => $count) {
                $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0, 'timeout' => 10]]);
                $html = file_get_contents('http://' . $address . '/pps_vessel_mapping/index.php?test_role=' . $role . '&test_lang=' . $language . '&page=' . $page, false, $context);
                $document = new DOMDocument();
                @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
                $xpath = new DOMXPath($document);
                $table = '//*[@id="pps-vessel-mapping-table"]';
                pps_ui_assert($xpath->query($table . '/thead/tr/th')->length === 12
                    && $xpath->query($table . '/tbody/tr')->length === $count, 'Mapping columns or page size failed.');
                foreach ($xpath->query($table . '/tbody/tr') as $row) {
                    pps_ui_assert($xpath->query('./td', $row)->length === 12, 'Mapping row/header mismatch.');
                    $link = $xpath->query('./td[1]/a', $row)->item(0);
                    $common = require $root . '/private/lang/' . $language . '/common.php';
                    $action = $role === 'liaison' ? 'view' : 'edit';
                    pps_ui_assert($link !== null && trim($link->textContent) === ''
                        && $link->getAttribute('title') === $common[$action]
                        && $link->getAttribute('aria-label') === $common[$action]
                        && strpos($link->getAttribute('class'), 'pps-mapping-action-' . $action) !== false
                        && strpos($link->getAttribute('href'), '/pps_vessel_mapping/edit.php?mapping_id=') === 0, 'Mapping action changed.');
                }
            }
            echo 'PASS: mapping/' . $role . '/' . $language . " 10/10/5 rows, 12 aligned columns, Actions first and localized role-specific icons\n";
        }
        foreach (['admin', 'superuser'] as $role) {
            foreach (['port_calls' => 17, 'catch_items' => 12] as $page => $actionsIndex) {
                [$status, $html] = $request($page . '.php', $role, $language);
                pps_ui_assert(strpos($status, '200') !== false
                    && strpos($html, 'data-internal-id-column="0" data-actions-column="' . $actionsIndex . '"') !== false
                    && strpos($html, 'pageLength: 10') !== false
                    && strpos($html, '/assets/css/pps-data-tables.css') !== false, 'Page configuration mismatch: ' . $page);
                if ($page === 'catch_items') {
                    pps_ui_assert(strpos($html, "{ data: 'import_batch_id', visible: false }") !== false, 'Batch column must be hidden, not removed.');
                }
                $endpoint = $page . '_data.php';
                $post = ['draw' => 1, 'start' => 0, 'length' => 10, 'order' => [['column' => 2, 'dir' => 'asc']]];
                [, $body] = $request($endpoint, $role, $language, $post);
                $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                pps_ui_assert(count($data['data']) === 10 && $data['recordsTotal'] === 25
                    && $data['data'][0]['vessel_name'] === 'Synthetic long vessel name 01', 'Original vessel sort contract changed.');
                $document = new DOMDocument();
                @$document->loadHTML('<?xml encoding="UTF-8">' . $data['data'][0]['actions']);
                $xpath = new DOMXPath($document);
                $link = $xpath->query('//a[@class="pps-data-view"]')->item(0);
                $strings = require $root . '/private/lang/' . $language . '/' . ($page === 'port_calls' ? 'common' : 'pps') . '.php';
                $label = $strings[$page === 'port_calls' ? 'view' : 'view_port_call'];
                pps_ui_assert($link !== null && trim($link->textContent) === ''
                    && $link->getAttribute('title') === $label && $link->getAttribute('aria-label') === $label
                    && $link->getAttribute('href') === '/pps/data/port_call_view.php?id=1'
                    && $xpath->query('//a/i[@class="fas fa-eye"][@aria-hidden="true"]')->length === 1, 'View icon/URL mapping failed.');
                $post['search'] = ['value' => 'vessel name 17'];
                [, $body] = $request($endpoint, $role, $language, $post);
                $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                pps_ui_assert($data['recordsFiltered'] === 1 && count($data['data']) === 1
                    && $data['data'][0]['vessel_name'] === 'Synthetic long vessel name 17', 'Global search mapping failed.');
                if ($page === 'catch_items') {
                    unset($post['search']);
                    $post['import_batch_id'] = 1;
                    [, $body] = $request($endpoint, $role, $language, $post);
                    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                    pps_ui_assert($data['recordsFiltered'] === 12
                        && array_unique(array_column($data['data'], 'import_batch_id')) === ['1'], 'Existing batch filter changed.');
                }
                echo 'PASS: ' . $page . '/' . $role . '/' . $language . " hidden columns, page length, icons, original sort/search contracts\n";
            }
        }
    }
} finally {
    if (is_resource($process)) { proc_terminate($process); proc_close($process); }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir()) { rmdir($file->getPathname()); } else { unlink($file->getPathname()); }
    }
    rmdir($sandbox);
}
