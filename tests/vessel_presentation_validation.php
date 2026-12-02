<?php

function vessel_ui_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$root = dirname(__DIR__);
$sandbox = sys_get_temp_dir() . '/urans_vessel_ui_' . bin2hex(random_bytes(6));
mkdir($sandbox . '/private', 0777, true);
mkdir($sandbox . '/private/classes', 0777, true);
mkdir($sandbox . '/public/vessel', 0777, true);
mkdir($sandbox . '/documents',0777,true);
mkdir($sandbox . '/documents/attachments/vessels',0777,true);
foreach (['vessel_master.php', 'view.php', 'edit.php', 'add.php', 'delete.php', 'manual_status.php', 'download_excel.php'] as $file) { copy($root . '/public/vessel/' . $file, $sandbox . '/public/vessel/' . $file); }
mkdir($sandbox . '/public/vessel/import', 0777, true);
mkdir($sandbox . '/public/vessel/batches', 0777, true);
mkdir($sandbox . '/public/vessel/attachments', 0777, true);
foreach (['download.php', 'upload.php', 'deactivate.php', 'reactivate.php'] as $file) {
    copy($root . '/public/vessel/attachments/' . $file, $sandbox . '/public/vessel/attachments/' . $file);
}
$image = imagecreatetruecolor(240, 160);
imagefill($image, 0, 0, imagecolorallocate($image, 20, 120, 190));
imagepng($image, $sandbox . '/documents/attachments/vessels/' . str_repeat('e', 48) . '.png');
imagejpeg($image, $sandbox . '/documents/attachments/vessels/' . str_repeat('f', 48) . '.jpg');
imagedestroy($image);
file_put_contents($sandbox . '/documents/attachments/vessels/' . str_repeat('a', 48) . '.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
foreach (['import.php', 'upload_registry.php', 'download_import_template.php', 'batch_history.php', 'snapshot.php', 'warnings.php', 'errors.php', 'license_status.php', 'batches/index.php', 'batches/view.php', 'import/process.php'] as $file) {
    copy($root . '/public/vessel/' . $file, $sandbox . '/public/vessel/' . $file);
}
mkdir($sandbox . '/documents/templates', 0777, true);
copy($root . '/storage/templates/vessel_import_template.xlsx', $sandbox . '/documents/templates/vessel_import_template.xlsx');
$bootstrap = <<<'PHP'
<?php
define('PRIVATE_PATH', SOURCE_ROOT . '/private');
define('SHARED_PATH', PRIVATE_PATH . '/shared');
define('STORAGE_PATH', dirname(__DIR__) . '/documents');
define('WWW_ROOT', '');
define('CSRF_TOKEN_NAME', 'ui_test_token');
define('APP_ENV','development');
putenv('URANS_VESSEL_ATTACHMENTS_ENABLED=' . (isset($_GET['test_documents']) ? '1' : '0'));
putenv('URANS_VESSEL_ATTACHMENT_ROOT=' . dirname(__DIR__) . '/documents');
session_name('URANS_PRESENTATION_TEST');
session_start();
if (isset($_GET['test_documents'])) { $_SESSION['test_documents'] = true; }
if (isset($_GET['test_preview'])) { $_SESSION['test_preview'] = true; }
putenv('URANS_VESSEL_ATTACHMENTS_ENABLED=' . (!empty($_SESSION['test_documents']) ? '1' : '0'));
$_SESSION['lang'] = ($_GET['test_lang'] ?? 'th') === 'en' ? 'en' : 'th';
require PRIVATE_PATH . '/helpers/functions.php';
require PRIVATE_PATH . '/helpers/auth.php';
require PRIVATE_PATH . '/helpers/csrf.php';
require PRIVATE_PATH . '/helpers/role_theme_helper.php';
require PRIVATE_PATH . '/classes/CompliancePermissionService.php';
require SOURCE_ROOT . '/private/classes/VesselLicenseStatusService.php';
require_once SOURCE_ROOT . '/private/classes/VesselAttachmentService.php';
function current_lang() { return $_SESSION['lang']; }
function t($group, $key) { $strings = require PRIVATE_PATH . '/lang/' . $_SESSION['lang'] . '/' . $group . '.php'; return $strings[$key] ?? $key; }
$session = new class {
    public $role;
    public $full_name = 'Synthetic UI user';
    public $username = 'synthetic_ui';
    public function __construct() { $this->role = $_GET['test_role'] ?? ($_SESSION['test_role'] ?? 'liaison'); $_SESSION['test_role'] = $this->role; }
    public function is_logged_in() { return $this->role !== 'guest'; }
    public function get_user_id() { return 1; }
};
class User { public static function find_by_id($id) { return ['profile_image' => '']; } }
class Audit { public static function log($action, $target_table = null, $record_id = null, $description = null) { return true; } }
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
$database->exec('CREATE TABLE vessel_master (id INTEGER PRIMARY KEY, license_no TEXT, vessel_name TEXT, owner_name TEXT, vessel_type TEXT, flag_country TEXT, registry_id TEXT, imo_number TEXT, call_sign TEXT, length_m TEXT, width_m TEXT, gross_tonnage_gt TEXT, lbr_ratio TEXT, source_system TEXT, data_status TEXT, first_seen_batch_id INTEGER, last_seen_batch_id INTEGER, last_seen_at TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT, is_active INTEGER NOT NULL DEFAULT 1, manual_deactivated INTEGER NOT NULL DEFAULT 0)');
$statement = $database->prepare('INSERT INTO vessel_master (id,license_no,vessel_name,owner_name,vessel_type,flag_country,registry_id,imo_number,call_sign,length_m,width_m,gross_tonnage_gt,lbr_ratio,source_system,data_status,first_seen_batch_id,last_seen_batch_id,last_seen_at,created_at,updated_at,deleted_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
for ($index=1; $index<=35; $index++) {
    $statement->execute([$index, sprintf('LIC-%03d',$index), sprintf('Synthetic vessel %02d',$index), $index===35 ? '<script>unsafe</script>' : 'Synthetic owner', 'Carrier', 'MYANMAR', 'REG-'.$index, null, null, (string)($index+30), '5.00', $index===35 ? '0.00' : '100.00', '6.0000', 'MYANMAR_REGISTRY', 'ACTIVE', $index===35 ? null : 7, 9, '2026-10-01 10:00:00', '2026-01-01 09:00:00', '2026-10-02 11:00:00', null]);
}
$statement->execute([937, 'Not available14', 'Synthetic acceptance vessel 937', 'Synthetic owner', 'Cargo', 'MYANMAR', 'ON-102468', null, null, '24.31', '7.28', '202.00', null, 'MYANMAR_REGISTRY', 'ACTIVE', 32, 34, '2026-10-20 05:36:16', '2026-07-22 15:55:11', '2026-10-20 05:51:47', null]);
$database->exec('CREATE TABLE vessel_licenses (id INTEGER PRIMARY KEY, vessel_id INTEGER, license_no TEXT, is_active INTEGER DEFAULT 1, manual_deactivated INTEGER DEFAULT 0, expiry_date TEXT, updated_at TEXT)');
$database->exec("INSERT INTO vessel_licenses (id,vessel_id,license_no,expiry_date) VALUES (1,35,'RELATED-TEST','2026-12-31')");
$database->exec("INSERT INTO vessel_licenses (id,vessel_id,license_no) VALUES (3,35,'RELATED-NEW'),(2,35,'Not available14'),(4,34,'CANONICAL-ONLY'),(5,35,'<b>LICENSE-TEXT</b>'),(446,937,'Not available14'),(447,937,'ON-102468'),(448,937,'ON-1024681')");
$database->exec('UPDATE vessel_licenses SET is_active=0 WHERE id IN (3,4,446)');
if (isset($_GET['test_status_case'])) {
    $today = new DateTimeImmutable('today');
    $future = $today->modify('+1 year')->format('Y-m-d');
    $past = $today->modify('-1 day')->format('Y-m-d');
    $statusCases = [
        'valid' => [0, [[1, $future]]],
        'expires_today' => [0, [[1, $today->format('Y-m-d')]]],
        'expired' => [0, [[1, $past]]],
        'none' => [0, []],
        'inactive_license' => [0, [[0, $future]]],
        'inactive_expired_license' => [0, [[0, $past]]],
        'missing_expiry' => [0, [[1, null]]],
        'manual_valid' => [1, [[1, $future]]],
        'manual_expired' => [1, [[1, $past]]],
        'manual_none' => [1, []],
        'mixed_valid_expired' => [0, [[1, $past], [1, $future], [0, $past], [1, null]]],
        'manual_mixed' => [1, [[1, $past], [1, $future]]],
        'expired_missing' => [0, [[1, $past], [1, null]]],
        'not_latest_valid' => [0, [[1, $future]]],
        'retired_none' => [0, []],
    ];
    $case = (string) $_GET['test_status_case'];
    if (!isset($statusCases[$case])) { throw new RuntimeException('Unknown synthetic status case.'); }
    [$manual, $caseLicenses] = $statusCases[$case];
    $database->exec('DELETE FROM vessel_licenses WHERE vessel_id=35');
    $database->exec('UPDATE vessel_master SET manual_deactivated=' . $manual . ' WHERE id=35');
    $caseLicenseInsert = $database->prepare('INSERT INTO vessel_licenses (id,vessel_id,license_no,is_active,expiry_date) VALUES (?,35,?,?,?)');
    foreach ($caseLicenses as $index => [$active, $expiry]) {
        $caseLicenseInsert->execute([1000 + $index, 'STATUS-HISTORY-' . $index, $active, $expiry]);
    }
    if ($case === 'not_latest_valid' || $case === 'retired_none') {
        $database->prepare('UPDATE vessel_master SET data_status=? WHERE id=35')->execute([$case === 'not_latest_valid' ? 'NOT_IN_LATEST_FILE' : 'RETIRED']);
    }
}
$database->exec('CREATE TABLE vessel_compliance_records (id INTEGER, vessel_master_id INTEGER, record_date TEXT, record_group TEXT, record_type_id INTEGER, title TEXT, source_agency TEXT, case_status TEXT, fine_amount NUMERIC, fine_currency TEXT, record_status TEXT, created_by INTEGER, created_at TEXT)');
$database->exec('CREATE TABLE ref_compliance_record_types (id INTEGER, record_name_th TEXT, record_name_en TEXT, record_code TEXT)');
$database->exec('CREATE TABLE users (id INTEGER, full_name TEXT, username TEXT)');
$database->exec('CREATE TABLE etl_import_batches (id INTEGER PRIMARY KEY, source_system TEXT, data_type TEXT, source_year INTEGER, source_file_name TEXT, source_file_hash TEXT, status TEXT, imported_by INTEGER, imported_at TEXT, total_rows INTEGER, success_rows INTEGER, warning_rows INTEGER, error_rows INTEGER, summary_note TEXT, started_at TEXT, finished_at TEXT)');
$database->exec("INSERT INTO etl_import_batches VALUES (1,'MYANMAR_REGISTRY','VESSEL_REGISTRY',2026,'permission-test.xlsx','test-hash','SUCCESS',NULL,'2026-10-22',1,1,0,0,'Permission fixture','2026-10-22','2026-10-22')");
$database->exec('CREATE TABLE vessel_snapshot (id INTEGER, batch_id INTEGER, row_no INTEGER, vessel_id INTEGER, vessel_action TEXT, license_action TEXT, conflict_type TEXT, license_no TEXT, license_expiry_date TEXT, vessel_name TEXT, owner_name TEXT, vessel_type TEXT, flag_country TEXT, registry_id TEXT, length_m TEXT, width_m TEXT, gross_tonnage_gt TEXT, row_status TEXT, error_message TEXT, created_at TEXT)');
$database->exec('CREATE TABLE vessel_attachments (id INTEGER,vessel_id INTEGER,license_id INTEGER,document_type TEXT,original_file_name TEXT,stored_file_name TEXT,mime_type TEXT,file_size INTEGER,sha256 TEXT,description TEXT,uploaded_by INTEGER,uploaded_ip TEXT,uploaded_at TEXT,is_active INTEGER)');
$documentStatement=$database->prepare('INSERT INTO vessel_attachments VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
$documentStatement->execute([1,35,null,'VESSEL_REGISTRATION','registration-test.pdf',str_repeat('a',48).'.pdf','application/pdf',100,str_repeat('b',64),'Synthetic document',1,'127.0.0.1','2026-10-20 12:00:00',1]);
$documentStatement->execute([2,35,3,'FISHING_LICENSE','inactive-license-test.png',str_repeat('c',48).'.png','image/png',100,str_repeat('d',64),'Synthetic image',2,'127.0.0.1','2026-10-20 12:01:00',0]);
if (!empty($_SESSION['test_preview'])) {
    $database->exec('DELETE FROM vessel_attachments');
    foreach ([
        [1, null, 'VESSEL_REGISTRATION', 'registration.png', str_repeat('e', 48) . '.png', 'image/png', 1, 1],
        [2, 3, 'FISHING_LICENSE', 'license.jpg', str_repeat('f', 48) . '.jpg', 'image/jpeg', 0, 1],
        [3, null, 'VESSEL_REGISTRATION', 'registration.jpeg', str_repeat('f', 48) . '.jpg', 'image/jpeg', 1, 2],
        [4, 1, 'FISHING_LICENSE', 'license.pdf', str_repeat('a', 48) . '.pdf', 'application/pdf', 1, 1],
    ] as [$documentId, $licenseId, $type, $name, $stored, $mime, $active, $owner]) {
        $path = STORAGE_PATH . '/attachments/vessels/' . $stored;
        $documentStatement->execute([$documentId, 35, $licenseId, $type, $name, $stored, $mime, filesize($path), hash_file('sha256', $path), 'Synthetic preview', $owner, '127.0.0.1', '2026-10-22 10:00:00', $active]);
    }
}
if (isset($_GET['test_license_count'])) {
    $scenarioCount = filter_var($_GET['test_license_count'],FILTER_VALIDATE_INT);
    if (in_array($scenarioCount,[0,1,3,50],true)) {
        $database->exec('DELETE FROM vessel_attachments WHERE vessel_id=35');
        $database->exec('DELETE FROM vessel_licenses WHERE vessel_id=35');
        $licenseInsert=$database->prepare('INSERT INTO vessel_licenses (id,vessel_id,license_no,is_active) VALUES (?,?,?,?)');
        $attachmentInsert=$database->prepare('INSERT INTO vessel_attachments VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        for ($index=1;$index<=$scenarioCount;$index++) {
            $licenseId=10000+$index;
            $licenseInsert->execute([$licenseId,35,'SCENARIO-LICENSE-'.$index,$licenseId%2===0?0:1]);
            $attachmentInsert->execute([20000+$index,35,$licenseId,'FISHING_LICENSE','license-'.$licenseId.'.pdf',str_pad(dechex($licenseId),48,'a',STR_PAD_LEFT).'.pdf','application/pdf',100,str_repeat(dechex($index%16),64),'License attachment '.$licenseId,1,'127.0.0.1','2026-10-20 12:02:00',1]);
        }
    }
}
class Database { public static function connect() { global $database; return $database; } }
register_shutdown_function(function () use ($database) {
    if (in_array(basename($_SERVER['SCRIPT_NAME']), ['vessel_master.php', 'view.php', 'edit.php'], true)) {
        echo '<meta name="test-vessel-query-count" content="' . count($database->vesselQueries) . '">';
    }
});
PHP;
file_put_contents($sandbox . '/private/initialize.php', "<?php if (!defined('SOURCE_ROOT')) { define('SOURCE_ROOT', " . var_export($root, true) . "); } ?>\n" . $bootstrap);
file_put_contents($sandbox . '/public/vessel/permission_menu.php', '<?php require dirname(__DIR__, 2) . "/private/initialize.php"; include SHARED_PATH . "/sidebar.php";');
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
    if (in_array('--status-display-only', $argv, true)) {
        require $root . '/tests/vessel_status_display_validation.php';
        run_vessel_status_display_validation($address);
        return;
    }
    if (in_array('--attachment-preview-only', $argv, true)) {
        require $root . '/tests/vessel_attachment_preview_validation.php';
        run_vessel_attachment_preview_validation($address);
        return;
    }
    if (in_array('--import-license-permissions-only', $argv, true)) {
        require $root . '/tests/vessel_import_license_permissions_validation.php';
        run_vessel_import_license_permissions_validation($address);
        return;
    }
    if (in_array('--permissions-only', $argv, true)) {
        require $root . '/tests/vessel_master_permissions_validation.php';
        run_vessel_master_permissions_validation($address, $root);
        return;
    }
    foreach (['th','en'] as $language) {
        foreach (['liaison','admin','superuser','inspector','neighboring','international','executive','guest'] as $role) {
            foreach (['vessel_master.php','view.php','edit.php'] as $page) {
                $context = stream_context_create(['http'=>['ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
                $body = file_get_contents('http://'.$address.'/vessel/'.$page.'?id=35&test_role='.$role.'&test_lang='.$language, false, $context);
                $allowed = $role !== 'guest' && !in_array($role, ['international','executive'], true)
                    && ($page !== 'edit.php' || $role === 'liaison');
                if (!$allowed) {
                    vessel_ui_assert(strpos($http_response_header[0], '302') !== false, 'Role denial changed: '.$role.' '.$page);
                    continue;
                }
                vessel_ui_assert(strpos($http_response_header[0], '200') !== false, 'Page failed: '.$role.' '.$page.' | '.$http_response_header[0].' | '.substr(strip_tags($body), 0, 500).' | '.(file_get_contents($sandbox.'/stderr.log') ?: ''));
                vessel_ui_assert(strpos($body, '</html>') !== false && strpos($body, '/assets/jquery/jquery.min.js') !== false, 'Incomplete shared layout: '.$page);
                $document = new DOMDocument();
                @$document->loadHTML('<?xml encoding="UTF-8">'.$body);
                $xpath = new DOMXPath($document);
                if ($page === 'vessel_master.php') {
                    vessel_ui_assert($xpath->query('//table[@id="vesselMasterTable"]/thead/tr/th')->length === 12, 'List header mapping mismatch.');
                    vessel_ui_assert($xpath->query('//table[@id="vesselMasterTable"]/tbody/tr')->length === 36, 'License rows duplicated or removed vessels.');
                    vessel_ui_assert($xpath->query('//meta[@name="test-vessel-query-count"]')->item(0)->getAttribute('content') === '4', 'List status reconciliation and License loading must use batched queries, not N+1.');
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
                    $canEdit = $role === 'liaison';
                    $canManage = $role === 'liaison';
                    vessel_ui_assert(($xpath->query('//a[contains(@href,"/vessel/edit.php?id=")]')->length>0) === $canEdit, 'Edit button permissions changed.');
                    vessel_ui_assert(($xpath->query('//form[contains(@action,"/vessel/manual_status.php")]')->length>0) === $canManage, 'Manual status button permissions changed.');
                    vessel_ui_assert($xpath->query('//link[contains(@href,"/assets/css/vessel-master.css")]')->length === 1, 'Page-scoped action stylesheet missing.');
                    foreach ($xpath->query('//table[@id="vesselMasterTable"]//*[contains(concat(" ",normalize-space(@class)," ")," vessel-master-action ")]') as $icon) {
                        vessel_ui_assert(trim($icon->textContent) === '' && $icon->getAttribute('title') !== ''
                            && $icon->getAttribute('aria-label') === $icon->getAttribute('title'), 'Action must be icon-only with localized tooltip and accessible name.');
                        vessel_ui_assert($xpath->query('.//i[@aria-hidden="true"]|.//svg[@aria-hidden="true"]', $icon)->length === 1, 'Action icon missing.');
                    }
                    vessel_ui_assert($xpath->query('//thead//*[contains(@class,"vessel-master-actions-heading")]//button')->length === ($canManage ? 2 : 0), 'Bulk action icons missing from header.');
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
                    vessel_ui_assert(strpos($xpath->query('//*[@data-license-id="1"]')->item(0)->textContent, '2026-12-31') !== false, 'License expiry date is not displayed with its License.');
                    vessel_ui_assert(strpos($xpath->query('//*[@data-license-id="2"]')->item(0)->textContent, "\u{2014}") !== false, 'Missing License expiry must display a dash.');
                    $canManageLicenses = $role === 'liaison';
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
    foreach (['th','en'] as $language) {
        foreach (['admin','superuser','inspector','liaison','executive','neighboring','international'] as $role) {
            $context=stream_context_create(['http'=>['ignore_errors'=>true,'follow_location'=>0,'timeout'=>10]]);
            $body=file_get_contents('http://'.$address.'/vessel/view.php?id=35&test_role='.$role.'&test_lang='.$language.'&test_documents=1',false,$context);
            $document=new DOMDocument();
            @$document->loadHTML('<?xml encoding="UTF-8">'.$body);
            $xpath=new DOMXPath($document);
            $canRead=in_array($role,['admin','superuser','inspector','liaison','neighboring'],true);
            vessel_ui_assert(($xpath->query('//*[@id="vessel-documents"]')->length===1)===$canRead,'Attachment section role mismatch.');
            if ($canRead) {
                vessel_ui_assert($xpath->query('//*[@data-attachment-id]')->length===2 && $xpath->query('//*[@data-document-license="3"]//*[@data-attachment-id="2"]')->length===1,'Attachment/Inactive license group missing.');
                vessel_ui_assert($xpath->query('//a[contains(@href,"download.php") and contains(@href,"mode=preview")][@target="_blank"][@rel="noopener noreferrer"][@referrerpolicy="no-referrer"]')->length===3 && $xpath->query('//a[@aria-label="'.($language==='en'?'Preview document':'ดูตัวอย่างเอกสาร').'"]//i[contains(@class,"fa-eye")]')->length===2,'Attachment preview controls/labels/security attributes missing.');
                vessel_ui_assert(($xpath->query('//form[@data-attachment-upload]')->length>0)===($role==='liaison'),'Attachment upload controls mismatch.');
                $expectedDeactivations=$role==='liaison'?1:0;
                vessel_ui_assert($xpath->query('//form[contains(@class,"js-document-deactivate")]')->length===$expectedDeactivations,'Attachment owner controls mismatch.');
                $expectedReactivations=0;
                vessel_ui_assert($xpath->query('//form[contains(@class,"js-document-reactivate")][@method="post"]//input[@name="ui_test_token"]')->length===$expectedReactivations,'Attachment Reactivate permission/CSRF control mismatch.');
            }
        }
    }
    foreach ([0,1,3,50] as $licenseCount) {
        foreach (['liaison','executive'] as $role) {
            foreach (['th','en'] as $language) {
                $context=stream_context_create(['http'=>['ignore_errors'=>true,'follow_location'=>0,'timeout'=>15]]);
                $body=file_get_contents('http://'.$address.'/vessel/view.php?id=35&test_role='.$role.'&test_lang='.$language.'&test_documents=1&test_license_count='.$licenseCount,false,$context);
                if ($role === 'executive') {
                    vessel_ui_assert(strpos($http_response_header[0], '302') !== false, 'Executive must not access Vessel detail.');
                    continue;
                }
                vessel_ui_assert(strpos($http_response_header[0],'200')!==false,'License-count View scenario failed: '.$licenseCount.' '.$role.' '.$language);
                $document=new DOMDocument();
                @$document->loadHTML('<?xml encoding="UTF-8">'.$body);
                $xpath=new DOMXPath($document);
                $licenseNodes=$xpath->query('//*[@data-license-id]');
                vessel_ui_assert($licenseNodes->length===$licenseCount,'View truncated or added License rows for count '.$licenseCount);
                $expectedIds=$licenseCount===0?[]:range(10000+$licenseCount,10001);
                $renderedIds=[];
                foreach ($licenseNodes as $licenseNode) { $renderedIds[]=(int)$licenseNode->getAttribute('data-license-id'); }
                vessel_ui_assert($renderedIds===$expectedIds,'View License order is not newest-first for count '.$licenseCount);
                foreach ($licenseNodes as $licenseNode) {
                    $licenseId=(int)$licenseNode->getAttribute('data-license-id');
                    $status=$xpath->query('.//*[@data-license-status]',$licenseNode)->item(0);
                    vessel_ui_assert($status!==null && $status->getAttribute('data-license-status')===($licenseId%2===0?'0':'1'),'Active/Inactive state mismatch for License '.$licenseId);
                }
                $groupNodes=$xpath->query('//*[@id="vessel-documents"]/div/section[@data-document-license!=""]');
                vessel_ui_assert($groupNodes->length===$licenseCount,'Attachment License groups were truncated for count '.$licenseCount);
                $groupIds=[];
                foreach ($groupNodes as $groupNode) { $groupIds[]=(int)$groupNode->getAttribute('data-document-license'); }
                vessel_ui_assert($groupIds===$expectedIds,'Attachment groups do not follow descending License IDs for count '.$licenseCount);
                foreach ($expectedIds as $licenseId) {
                    vessel_ui_assert($xpath->query('//*[@data-document-license="'.$licenseId.'"]//*[@data-attachment-id="'.(20000+$licenseId-10000).'"]')->length===1,'Attachment was grouped under the wrong License ID '.$licenseId);
                }
                vessel_ui_assert($xpath->query('//*[@id="vessel-documents"]//*[@data-attachment-id]')->length===$licenseCount,'Attachment rows were lost for count '.$licenseCount);
                vessel_ui_assert($xpath->query('//form[@data-attachment-upload]')->length===($role==='liaison'?$licenseCount+1:0),'Upload permission mismatch for license-count scenario '.$role);
                vessel_ui_assert($xpath->query('//form[contains(@class,"js-document-deactivate")]')->length===($role==='liaison'?$licenseCount:0),'Deactivate permission mismatch for license-count scenario '.$role);
            }
        }
    }
    echo "PASS: View and attachment groups show 0/1/3/50 licenses newest-first with matching statuses, IDs and role controls; SQLite memory only\n";
    echo "PASS: attachment View TH/EN role matrix, owner controls, download links and inactive-license grouping; synthetic storage only\n";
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