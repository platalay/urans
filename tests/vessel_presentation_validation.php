<?php

function vessel_ui_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$root = dirname(__DIR__);
$sandbox = sys_get_temp_dir() . '/urans_vessel_ui_' . bin2hex(random_bytes(6));
mkdir($sandbox . '/private', 0777, true);
mkdir($sandbox . '/public/vessel', 0777, true);
foreach (['vessel_master.php', 'view.php', 'edit.php'] as $file) { copy($root . '/public/vessel/' . $file, $sandbox . '/public/vessel/' . $file); }
$bootstrap = <<<'PHP'
<?php
define('PRIVATE_PATH', SOURCE_ROOT . '/private');
define('SHARED_PATH', PRIVATE_PATH . '/shared');
define('WWW_ROOT', '');
define('CSRF_TOKEN_NAME', 'ui_test_token');
session_name('URANS_PRESENTATION_TEST');
session_start();
$_SESSION['lang'] = ($_GET['test_lang'] ?? 'th') === 'en' ? 'en' : 'th';
require PRIVATE_PATH . '/helpers/functions.php';
require PRIVATE_PATH . '/helpers/auth.php';
require PRIVATE_PATH . '/helpers/csrf.php';
require PRIVATE_PATH . '/helpers/role_theme_helper.php';
require PRIVATE_PATH . '/classes/CompliancePermissionService.php';
function current_lang() { return $_SESSION['lang']; }
function t($group, $key) { $strings = require PRIVATE_PATH . '/lang/' . $_SESSION['lang'] . '/' . $group . '.php'; return $strings[$key] ?? $key; }
$session = new class {
    public $role;
    public $full_name = 'Synthetic UI user';
    public $username = 'synthetic_ui';
    public function __construct() { $this->role = $_GET['test_role'] ?? 'liaison'; }
    public function is_logged_in() { return $this->role !== 'guest'; }
    public function get_user_id() { return 1; }
};
class User { public static function find_by_id($id) { return ['profile_image' => '']; } }
class NotificationService {
    public static function unread_count($id) { return 0; }
    public static function latest($id, $limit) { return []; }
}
class VesselUiPDO extends PDO {
    public array $vesselQueries = [];
    public function prepare(string $query, array $options = []): PDOStatement|false {
        if (preg_match('/\bFROM\s+(vessel_master|vessel_licenses)\b/i', $query)) { $this->vesselQueries[] = $query; }
        return parent::prepare($query, $options);
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        if (preg_match('/\bFROM\s+(vessel_master|vessel_licenses)\b/i', $query)) { $this->vesselQueries[] = $query; }
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}
$database = new VesselUiPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$database->exec('CREATE TABLE vessel_master (id INTEGER PRIMARY KEY, license_no TEXT, vessel_name TEXT, owner_name TEXT, vessel_type TEXT, flag_country TEXT, registry_id TEXT, imo_number TEXT, call_sign TEXT, length_m TEXT, width_m TEXT, gross_tonnage_gt TEXT, lbr_ratio TEXT, source_system TEXT, data_status TEXT, first_seen_batch_id INTEGER, last_seen_batch_id INTEGER, last_seen_at TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT)');
$statement = $database->prepare('INSERT INTO vessel_master VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
for ($index=1; $index<=35; $index++) {
    $statement->execute([$index, sprintf('LIC-%03d',$index), sprintf('Synthetic vessel %02d',$index), $index===35 ? '<script>unsafe</script>' : 'Synthetic owner', 'Carrier', 'MYANMAR', 'REG-'.$index, null, null, (string)($index+30), '5.00', $index===35 ? '0.00' : '100.00', '6.0000', 'MYANMAR_REGISTRY', 'ACTIVE', $index===35 ? null : 7, 9, '2026-10-01 10:00:00', '2026-01-01 09:00:00', '2026-10-02 11:00:00', null]);
}
$statement->execute([937, 'Not available14', 'Synthetic acceptance vessel 937', 'Synthetic owner', 'Cargo', 'MYANMAR', 'ON-102468', null, null, '24.31', '7.28', '202.00', null, 'MYANMAR_REGISTRY', 'ACTIVE', 32, 34, '2026-10-20 05:36:16', '2026-07-22 15:55:11', '2026-10-20 05:51:47', null]);
$database->exec('CREATE TABLE vessel_licenses (id INTEGER PRIMARY KEY, vessel_id INTEGER, license_no TEXT, is_active INTEGER DEFAULT 1)');
$database->exec("INSERT INTO vessel_licenses (id,vessel_id,license_no) VALUES (1,35,'RELATED-TEST')");
$database->exec("INSERT INTO vessel_licenses (id,vessel_id,license_no) VALUES (3,35,'RELATED-NEW'),(2,35,'Not available14'),(4,34,'CANONICAL-ONLY'),(5,35,'<b>LICENSE-TEXT</b>'),(446,937,'Not available14'),(447,937,'ON-102468'),(448,937,'ON-1024681')");
$database->exec('UPDATE vessel_licenses SET is_active=0 WHERE id IN (3,4,446)');
$database->exec('CREATE TABLE vessel_compliance_records (id INTEGER, vessel_master_id INTEGER, record_date TEXT, record_group TEXT, record_type_id INTEGER, title TEXT, source_agency TEXT, case_status TEXT, fine_amount NUMERIC, fine_currency TEXT, record_status TEXT, created_by INTEGER, created_at TEXT)');
$database->exec('CREATE TABLE ref_compliance_record_types (id INTEGER, record_name_th TEXT, record_name_en TEXT, record_code TEXT)');
$database->exec('CREATE TABLE users (id INTEGER, full_name TEXT, username TEXT)');
class Database { public static function connect() { global $database; return $database; } }
register_shutdown_function(function () use ($database) { echo '<meta name="test-vessel-query-count" content="' . count($database->vesselQueries) . '">'; });
PHP;
file_put_contents($sandbox . '/private/initialize.php', "<?php define('SOURCE_ROOT', " . var_export($root, true) . "); ?>\n" . $bootstrap);
$router = <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/notifications/fetch.php') {
    header('Content-Type: application/json');
    echo '{"unread_count":0,"notifications":[]}';
    return true;
}
if (strpos($path, '/assets/') === 0) {
    $file = realpath(SOURCE_ROOT . '/public' . $path);
    $assets = realpath(SOURCE_ROOT . '/public/assets') . DIRECTORY_SEPARATOR;
    if ($file === false || strpos($file, $assets) !== 0 || !is_file($file)) { http_response_code(404); return true; }
    $types = ['css'=>'text/css','js'=>'application/javascript','svg'=>'image/svg+xml','png'=>'image/png','jpg'=>'image/jpeg','woff2'=>'font/woff2','woff'=>'font/woff','ttf'=>'font/ttf','ico'=>'image/x-icon'];
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);
    return true;
}
return false;
PHP;
file_put_contents($sandbox . '/router.php', "<?php define('SOURCE_ROOT', " . var_export($root, true) . "); ?>\n" . $router);
if (($argv[1] ?? '') === '--prepare') {
    echo $sandbox . PHP_EOL;
    exit;
}
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
$address = stream_socket_get_name($socket, false);
fclose($socket);
$server = null;
$pipes = [];
try {
    $server = proc_open([PHP_BINARY, '-S', $address, '-t', $sandbox . '/public', $sandbox . '/router.php'], [0=>['pipe','r'],1=>['file',$sandbox.'/stdout.log','a'],2=>['file',$sandbox.'/stderr.log','a']], $pipes);
    $deadline = microtime(true)+5;
    do { $ready = @stream_socket_client('tcp://'.$address, $errno, $error, 0.2); } while ($ready === false && microtime(true)<$deadline);
    vessel_ui_assert(is_resource($ready), 'UI sandbox server did not start.');
    fclose($ready);
    foreach (['th','en'] as $language) {
        foreach (['liaison','admin','superuser','inspector','neighboring','international','executive','guest'] as $role) {
            foreach (['vessel_master.php','view.php','edit.php'] as $page) {
                $context = stream_context_create(['http'=>['ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
                $body = file_get_contents('http://'.$address.'/vessel/'.$page.'?id=35&test_role='.$role.'&test_lang='.$language, false, $context);
                $allowed = $role !== 'guest' && ($page === 'view.php' || ($page === 'edit.php' ? in_array($role,['admin','superuser','liaison'],true) : !in_array($role,['international','executive'],true)));
                if (!$allowed) {
                    vessel_ui_assert(strpos($http_response_header[0], '302') !== false, 'Role denial changed: '.$role.' '.$page);
                    continue;
                }
                vessel_ui_assert(strpos($http_response_header[0], '200') !== false, 'Page failed: '.$role.' '.$page);
                vessel_ui_assert(strpos($body, '</html>') !== false && strpos($body, '/assets/jquery/jquery.min.js') !== false, 'Incomplete shared layout: '.$page);
                $document = new DOMDocument();
                @$document->loadHTML('<?xml encoding="UTF-8">'.$body);
                $xpath = new DOMXPath($document);
                if ($page === 'vessel_master.php') {
                    vessel_ui_assert($xpath->query('//table[@id="vesselMasterTable"]/thead/tr/th')->length === 12, 'List header mapping mismatch.');
                    vessel_ui_assert($xpath->query('//table[@id="vesselMasterTable"]/tbody/tr')->length === 36, 'License rows duplicated or removed vessels.');
                    vessel_ui_assert($xpath->query('//meta[@name="test-vessel-query-count"]')->item(0)->getAttribute('content') === '2', 'License loading must use two vessel queries, not N+1.');
                    foreach ([937=>['ON-102468','ON-1024681'],35=>['RELATED-TEST','Not available14','<b>LICENSE-TEXT</b>'],34=>["\u{2014}"],33=>['LIC-033']] as $vesselId=>$expectedLicenses) {
                        $row = $xpath->query('//table[@id="vesselMasterTable"]/tbody/tr[td[12]//a[contains(@href,"/vessel/view.php?id=' . $vesselId . '")]]')->item(0);
                        vessel_ui_assert($row !== null, 'Missing license-display vessel: ' . $vesselId);
                        $displayed = [];
                        foreach ($xpath->query('./td[1]/span', $row) as $item) { $displayed[] = $item->textContent; }
                        vessel_ui_assert($displayed === $expectedLicenses, 'License order, placeholder or master fallback mismatch: ' . $vesselId);
                    }
                    vessel_ui_assert(strpos($body, '&lt;b&gt;LICENSE-TEXT&lt;/b&gt;') !== false, 'License output is not escaped.');
                    foreach ($xpath->query('//table[@id="vesselMasterTable"]/tbody/tr') as $row) {
                        vessel_ui_assert($xpath->query('./td',$row)->length === 12, 'List data column mismatch.');
                    }
                    $canEdit = in_array($role,['admin','superuser','liaison'],true);
                    $canManage = in_array($role,['admin','superuser'],true);
                    vessel_ui_assert(($xpath->query('//a[contains(@href,"/vessel/edit.php?id=")]')->length>0) === $canEdit, 'Edit button permissions changed.');
                    vessel_ui_assert(($xpath->query('//form[contains(@action,"/vessel/delete.php")]')->length>0) === $canManage, 'Delete button permissions changed.');
                } elseif ($page === 'view.php') {
                    $expected = ['id'=>'35','license_no'=>'LIC-035','vessel_name'=>'Synthetic vessel 35','owner_name'=>'<script>unsafe</script>','vessel_type'=>'Carrier','flag_country'=>'MYANMAR','registry_id'=>'REG-35','imo_number'=>"\u{2014}",'call_sign'=>"\u{2014}",'length_m'=>'65','width_m'=>'5.00','gross_tonnage_gt'=>'0.00','lbr_ratio'=>'6.0000','source_system'=>'MYANMAR_REGISTRY','first_seen_batch_id'=>"\u{2014}",'last_seen_batch_id'=>'9','last_seen_at'=>'2026-10-01 10:00:00','created_at'=>'2026-01-01 09:00:00','updated_at'=>'2026-10-02 11:00:00'];
                    vessel_ui_assert($xpath->query('//*[@data-vessel-field]')->length===20, 'Detail fields missing.');
                    foreach ($expected as $field=>$value) {
                        $node=$xpath->query('//*[@data-vessel-field="'.$field.'"]/div[2]')->item(0);
                        vessel_ui_assert($node!==null && trim($node->textContent)===$value, 'Wrong field mapping: '.$field);
                    }
                    vessel_ui_assert(strpos($body,'&lt;script&gt;unsafe&lt;/script&gt;')!==false, 'Unescaped vessel data.');
                    vessel_ui_assert(strpos($body,'RELATED-TEST')!==false, 'Related licenses lost.');
                    vessel_ui_assert($xpath->query('//*[@data-license-id]')->length === 4 && $xpath->query('//*[@data-license-status="1"]')->length === 3 && $xpath->query('//*[@data-license-status="0"]')->length === 1, 'License active/inactive rows missing.');
                    $canManageLicenses = in_array($role,['admin','superuser','liaison'],true);
                    vessel_ui_assert($xpath->query('//form[contains(@class,"js-license-status-form")]')->length === ($canManageLicenses ? 4 : 0), 'License control permission mismatch.');
                } else {
                    vessel_ui_assert($xpath->query('//*[@id="vessel_licenses_display"][@aria-readonly="true"]')->length === 1 && $xpath->query('//form//*[@name="license_no"]')->length === 0, 'Edit licenses must not be submitted.');
                    foreach ([937=>['ON-102468','ON-1024681'],35=>['RELATED-TEST','Not available14','<b>LICENSE-TEXT</b>'],34=>["\u{2014}"],33=>['LIC-033']] as $vesselId=>$expectedLicenses) {
                        $detailBody = file_get_contents('http://'.$address.'/vessel/edit.php?id='.$vesselId.'&test_role='.$role.'&test_lang='.$language, false, $context);
                        $detail = new DOMDocument();
                        @$detail->loadHTML('<?xml encoding="UTF-8">'.$detailBody);
                        $detailXpath = new DOMXPath($detail);
                        $displayed = [];
                        foreach ($detailXpath->query('//*[@id="vessel_licenses_display"]/span') as $item) { $displayed[] = $item->textContent; }
                        vessel_ui_assert($displayed === $expectedLicenses, 'Edit active/fallback License mapping mismatch: '.$vesselId);
                        vessel_ui_assert($detailXpath->query('//form//*[@name="license_no"]')->length === 0, 'Edit includes submitted License control.');
                        vessel_ui_assert($detailXpath->query('//meta[@name="test-vessel-query-count"]')->item(0)->getAttribute('content') === '2', 'Edit license retrieval query count changed.');
                    }
                }
            }
        }
    }
    echo "PASS: List/View/Edit TH/EN, active-only Edit licenses, no submitted license control, fallback/all-inactive/937 fixtures, column/field mapping and eight-role permissions; SQLite memory only\n";
} finally {
    if (is_resource($server)) {
        proc_terminate($server);
        foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
        proc_close($server);
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) { $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname()); }
    rmdir($sandbox);
}