<?php

require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/database/Database.php';
require_once dirname(__DIR__) . '/private/classes/SimpleXLSX.php';

function vessel_db_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

function vessel_db_seed(PDO $database, string $table, array $values): void
{
    foreach ($database->query('SHOW COLUMNS FROM `' . $table . '`')->fetchAll() as $column) {
        if (array_key_exists($column['Field'], $values) || $column['Null'] === 'YES' || $column['Default'] !== null || strpos($column['Extra'], 'auto_increment') !== false || strpos($column['Extra'], 'GENERATED') !== false) {
            continue;
        }
        $type = $column['Type'];
        if (strpos($type, 'enum(') === 0) {
            preg_match("/enum\('([^']+)'/", $type, $match);
            $values[$column['Field']] = $match[1];
        } elseif (preg_match('/int|decimal|float|double/', $type)) {
            $values[$column['Field']] = 1;
        } elseif (preg_match('/date|time/', $type)) {
            $values[$column['Field']] = '2026-01-01 00:00:00';
        } else {
            $values[$column['Field']] = 'TEST';
        }
    }
    $fields = array_keys($values);
    $statement = $database->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', $fields) . '`) VALUES (' . implode(',', array_fill(0, count($fields), '?')) . ')');
    $statement->execute(array_values($values));
}

function vessel_db_xlsx(array $data, bool $expiryLast = true): string
{
    $headers = ['id', 'vessel_name', 'owner_name', 'license_no', 'license_expiry_date', 'flag_country', 'vessel_type', 'registry_id', 'length_m', 'width_m', 'gross_tonnage_gt'];
    $defaultExpiry = (new DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d');
    foreach ($data as &$row) {
        if (count($row) === 10) {
            array_splice($row, 4, 0, [trim((string) ($row[3] ?? '')) === '' ? '' : $defaultExpiry]);
        }
    }
    unset($row);
    if ($expiryLast) {
        $headers[] = array_splice($headers, 4, 1)[0];
        foreach ($data as &$row) {
            // Existing test inputs use the former Column E order; emit the current Column K template.
            $row[] = array_splice($row, 4, 1)[0];
        }
        unset($row);
    }
    $xml = new DOMDocument('1.0', 'UTF-8');
    $sheet = $xml->appendChild($xml->createElementNS('http://schemas.openxmlformats.org/spreadsheetml/2006/main', 'worksheet'));
    $sheetData = $sheet->appendChild($xml->createElement('sheetData'));
    foreach (array_merge([$headers], $data) as $rowIndex => $values) {
        $row = $sheetData->appendChild($xml->createElement('row'));
        $row->setAttribute('r', (string) ($rowIndex + 1));
        foreach ($values as $columnIndex => $value) {
            $cell = $row->appendChild($xml->createElement('c'));
            $cell->setAttribute('r', chr(65 + $columnIndex) . ($rowIndex + 1));
            $cell->setAttribute('t', 'inlineStr');
            $inline = $cell->appendChild($xml->createElement('is'));
            $text = $inline->appendChild($xml->createElement('t'));
            $text->appendChild($xml->createTextNode((string) $value));
        }
    }
    $template = new PharData(dirname(__DIR__) . '/storage/templates/vessel_import_template.xlsx', 0, null, Phar::ZIP);
    $body = '';
    $central = '';
    $count = 0;
    foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/worksheets/sheet1.xml'] as $name) {
        $content = $template[$name]->getContent();
        if ($name === 'xl/worksheets/sheet1.xml') { $content = $xml->saveXML(); }
        $length = strlen($content);
        $crc = crc32($content);
        $offset = strlen($body);
        $body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 0, 0, 0, $crc, $length, $length, strlen($name), 0) . $name . $content;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 0, 0, 0, $crc, $length, $length, strlen($name), 0, 0, 0, 0, 0, $offset) . $name;
        $count++;
    }
    return $body . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($body), 0);
}

$root = dirname(__DIR__);
vessel_db_assert(PHP_SAPI === 'cli' && APP_ENV === 'development' && in_array(DB_HOST, ['localhost', '127.0.0.1'], true), 'Run only against a local development database server.');
$source = Database::connect();
$testName = 'urans_test_vessel_' . bin2hex(random_bytes(6));
vessel_db_assert(preg_match('/^urans_test_vessel_[a-f0-9]{12}$/D', $testName) === 1 && $testName !== DB_NAME, 'Unsafe test database name.');
$admin = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$test = null;
$server = null;
$created = false;
$sandbox = sys_get_temp_dir() . '/' . $testName;
$pipes = [];
try {
    $admin->exec('CREATE DATABASE `' . $testName . '`');
    $created = true;
    $test = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $testName . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    vessel_db_assert($test->query('SELECT DATABASE()')->fetchColumn() === $testName, 'Test connection is not isolated.');
    $test->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach ($source->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $table) {
        $ddl = $source->query('SHOW CREATE TABLE `' . $table[0] . '`')->fetch(PDO::FETCH_NUM)[1];
        $ddl = str_replace('`' . DB_NAME . '`.', '`' . $testName . '`.', $ddl);
        $test->exec($ddl);
    }
    $test->exec('SET FOREIGN_KEY_CHECKS=1');
    if (!(int)$test->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vessel_attachments'")->fetchColumn()) {
        $test->exec(file_get_contents($root . '/private/database/migrations/20261020_vessel_attachments.sql'));
    }
    if (!(int)$test->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='data_correction_message_attachments'")->fetchColumn()) {
        $test->exec(file_get_contents($root . '/private/database/migrations/20261020_data_correction_message_attachments.sql'));
    }
    if (!(int)$test->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='data_correction_message_attachments' AND COLUMN_NAME='attachment_type'")->fetchColumn()) {
        $test->exec(file_get_contents($root . '/private/database/migrations/20261021_data_correction_reply_attachments.sql'));
    }
    $test->exec(file_get_contents($root . '/private/database/migrations/20261022_vessel_license_expiry.sql'));
    $test->exec(file_get_contents($root . '/private/database/migrations/20261022_vessel_license_expiry.sql'));
    foreach ([1, 2] as $migrationRun) {
        foreach (explode(';', file_get_contents($root . '/private/database/migrations/20261022_vessel_manual_deactivation.sql')) as $statement) {
            if (trim($statement) === '') { continue; }
            $migrationStatement = $test->query($statement);
            if ($migrationStatement->columnCount() > 0) { $migrationStatement->fetchAll(); }
            $migrationStatement->closeCursor();
        }
    }
    $expiryColumnCount = (int)$test->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vessel_licenses' AND COLUMN_NAME='expiry_date'")->fetchColumn();
    $snapshotExpiryColumnCount = (int)$test->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vessel_snapshot' AND COLUMN_NAME='license_expiry_date'")->fetchColumn();
    $expiryIndexColumns = (string)$test->query("SELECT GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vessel_licenses' AND INDEX_NAME='idx_vessel_licenses_status_expiry'")->fetchColumn();
    vessel_db_assert($expiryColumnCount === 1 && $snapshotExpiryColumnCount === 1 && $expiryIndexColumns === 'vessel_id,is_active,expiry_date', sprintf('Expiry migration did not create the expected columns and index: %d/%d/%s', $expiryColumnCount, $snapshotExpiryColumnCount, $expiryIndexColumns));
    $hasCategory = (int)$test->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='data_correction_messages' AND COLUMN_NAME='category_code'")->fetchColumn();
    vessel_db_seed($test, 'ref_countries', ['id' => 1, 'country_code' => 'TST', 'country_code_alpha2' => 'TT', 'country_name_en' => 'Test country']);
    vessel_db_seed($test, 'ref_countries', ['id' => 2, 'country_code' => 'MMR', 'country_code_alpha2' => 'MM', 'country_name_en' => 'Myanmar']);
    foreach (['admin', 'superuser', 'liaison', 'neighboring', 'inspector', 'executive', 'international'] as $index => $role) {
        vessel_db_seed($test, 'users', ['id' => $index + 1, 'username' => 'synthetic_' . $role, 'full_name' => 'Synthetic ' . $role, 'email' => $role . '@example.invalid', 'password_hash' => password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT), 'role' => $role, 'country_id' => 1, 'is_active' => 1]);
    }
    vessel_db_seed($test, 'data_correction_messages', [
        'id' => 800001, 'subject' => 'Legacy request without category', 'data_type' => 'Legacy document',
        'current_data_detail' => 'Original description', 'requested_data_detail' => '', 'status' => 'NEW',
        'sender_user_id' => 3, 'created_at' => '2026-01-01 10:00:00', 'updated_at' => '2026-01-01 10:00:00'
    ]);
    if (!$hasCategory) {
        $legacyBefore = $test->query('SELECT * FROM data_correction_messages WHERE id=800001')->fetch();
        $test->exec(file_get_contents($root . '/private/database/migrations/20261021_data_correction_message_category.sql'));
        $legacyAfter = $test->query('SELECT * FROM data_correction_messages WHERE id=800001')->fetch();
        vessel_db_assert($legacyAfter['category_code'] === null, 'Migration classified a legacy request.');
        unset($legacyAfter['category_code']);
        vessel_db_assert($legacyBefore === $legacyAfter, 'Category migration changed existing request data.');
        echo "PASS: Category migration preserves every legacy value and adds NULL without backfill\n";
    }
    if (!(int)$test->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='data_correction_messages' AND COLUMN_NAME='recipient_role'")->fetchColumn()) {
        $legacyBefore = $test->query('SELECT * FROM data_correction_messages WHERE id=800001')->fetch();
        $test->exec(file_get_contents($root . '/private/database/migrations/20261021_data_correction_message_recipient.sql'));
        $legacyAfter = $test->query('SELECT * FROM data_correction_messages WHERE id=800001')->fetch();
        vessel_db_assert($legacyAfter['recipient_role'] === null, 'Recipient migration backfilled a legacy request.');
        unset($legacyAfter['recipient_role']);
        vessel_db_assert($legacyBefore === $legacyAfter, 'Recipient migration changed original request values.');
        echo "PASS: Recipient migration preserves all legacy values and adds nullable role without backfill\n";
    }
    $events = $source->query("SELECT * FROM system_notification_events WHERE event_code LIKE 'VESSEL_IMPORT_%' OR event_code LIKE 'DATA_CORRECTION_%'")->fetchAll();
    foreach ($events as $event) {
        vessel_db_seed($test, 'system_notification_events', $event);
        $roleQuery = $source->prepare('SELECT * FROM system_notification_event_roles WHERE event_id = ?');
        $roleQuery->execute([$event['id']]);
        foreach ($roleQuery->fetchAll() as $role) { vessel_db_seed($test, 'system_notification_event_roles', $role); }
    }
    $eventFingerprint = serialize($test->query('SELECT * FROM system_notification_events ORDER BY id')->fetchAll()) . serialize($test->query('SELECT * FROM system_notification_event_roles ORDER BY id')->fetchAll());
    vessel_db_seed($test, 'vessel_master', ['id' => 1, 'license_no' => 'SYN-LIC', 'vessel_name' => 'Synthetic vessel', 'owner_name' => 'Original owner', 'vessel_type' => 'Carrier', 'flag_country' => 'MYANMAR', 'registry_id' => 'SYN-REG', 'length_m' => '30', 'width_m' => '5', 'gross_tonnage_gt' => '100', 'source_system' => 'MYANMAR_REGISTRY', 'data_status' => 'ACTIVE']);
    vessel_db_seed($test, 'vessel_master', ['license_no'=>'CONCURRENT-TEST-MASTER','vessel_name'=>'Concurrent status test vessel','registry_id'=>'CONCURRENT-TEST-REG','vessel_type'=>'Carrier','flag_country'=>'MYANMAR','is_active'=>0]);
    $concurrentVesselId = (int) $test->lastInsertId();
    vessel_db_seed($test, 'vessel_licenses', ['vessel_id'=>$concurrentVesselId,'license_no'=>'CONCURRENT-TEST-LICENSE','source_system'=>'MYANMAR_REGISTRY','is_active'=>1,'expiry_date'=>(new DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d')]);
    vessel_db_seed($test, 'ref_compliance_record_types', ['id'=>900,'record_group'=>'ABNORMAL_EVENT','record_code'=>'TST-ABN','record_name_th'=>'เหตุการณ์ทดสอบ','record_name_en'=>'Synthetic abnormal event','is_active'=>1,'sort_order'=>1]);
    vessel_db_seed($test, 'vessel_compliance_records', ['id'=>900001,'vessel_master_id'=>1,'record_type_id'=>900,'record_group'=>'ABNORMAL_EVENT','record_date'=>'2026-01-15','title'=>'Synthetic liaison abnormal record','description'=>'Read-only role fixture','verification_status'=>'UNVERIFIED','record_status'=>'ACTIVE','created_by'=>3]);
    vessel_db_seed($test, 'vessel_compliance_records', ['id'=>900002,'vessel_master_id'=>1,'record_type_id'=>900,'record_group'=>'ABNORMAL_EVENT','record_date'=>'2026-01-16','title'=>'Synthetic inspector abnormal record','description'=>'Inspector permission fixture','verification_status'=>'UNVERIFIED','record_status'=>'ACTIVE','created_by'=>5]);
    vessel_db_seed($test, 'vessel_licenses', ['vessel_id'=>1,'license_no'=>'COMPLIANCE-GATE-LIC','source_system'=>'MYANMAR_REGISTRY','is_active'=>1,'expiry_date'=>(new DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d')]);
    mkdir($sandbox . '/public/vessel/import', 0777, true);
    mkdir($sandbox . '/public/compliance_records',0777,true);
    mkdir($sandbox . '/public/data_correction_message',0777,true);
    mkdir($sandbox . '/public/notifications',0777,true);
    foreach (['fetch.php','mark_read.php'] as $file) { copy($root . '/public/notifications/' . $file,$sandbox . '/public/notifications/' . $file); }
    mkdir($sandbox . '/dcm_documents',0777,true);
    mkdir($sandbox . '/private/shared', 0777, true);
    mkdir($sandbox . '/public/vessel/attachments',0777,true);
    mkdir($sandbox . '/documents',0777,true);
    mkdir($sandbox . '/documents/templates',0777,true);
    copy($root . '/storage/templates/vessel_import_template.xlsx', $sandbox . '/documents/templates/vessel_import_template.xlsx');
    foreach (['import.php', 'download_import_template.php', 'download_excel.php'] as $file) {
        copy($root . '/public/vessel/' . $file, $sandbox . '/public/vessel/' . $file);
    }
    foreach (['upload.php','download.php','deactivate.php','reactivate.php'] as $file) { copy($root . '/public/vessel/attachments/' . $file,$sandbox . '/public/vessel/attachments/' . $file); }
    copy($root . '/public/vessel/view.php',$sandbox . '/public/vessel/view.php');
    copy($root . '/public/vessel/vessel_master.php',$sandbox . '/public/vessel/vessel_master.php');
    copy($root . '/private/shared/vessel_attachments.php',$sandbox . '/private/shared/vessel_attachments.php');
    foreach (['edit.php', 'upload_registry.php', 'add.php', 'delete.php', 'license_status.php', 'manual_status.php'] as $file) { copy($root . '/public/vessel/' . $file, $sandbox . '/public/vessel/' . $file); }
    mkdir($sandbox . '/public/vessel/statistics');
    copy($root . '/public/vessel/statistics/index.php', $sandbox . '/public/vessel/statistics/index.php');
    copy($root . '/public/vessel/import/process.php', $sandbox . '/public/vessel/import/process.php');
    foreach (['index.php','data.php','view.php','add.php','edit.php','cancel.php','delete.php','reference_options.php'] as $file) { copy($root . '/public/compliance_records/' . $file,$sandbox . '/public/compliance_records/' . $file); }
    foreach (['index.php','datatables.php','process.php','attachment.php'] as $file) { copy($root . '/public/data_correction_message/' . $file,$sandbox . '/public/data_correction_message/' . $file); }
    foreach (['header.php', 'sidebar.php', 'topbar.php', 'footer.php', 'footer_script.php'] as $file) { file_put_contents($sandbox . '/private/shared/' . $file, ''); }
    putenv('URANS_VESSEL_TEST_DB=' . $testName);
    putenv('URANS_VESSEL_TEST_HOST=' . DB_HOST);
    putenv('URANS_VESSEL_TEST_USER=' . DB_USER);
    putenv('URANS_VESSEL_TEST_PASS=' . DB_PASS);
    putenv('URANS_VESSEL_ATTACHMENTS_ENABLED=1');
    putenv('URANS_VESSEL_ATTACHMENT_ROOT=' . $sandbox . '/documents');
    putenv('URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED=1');
    putenv('URANS_DATA_CORRECTION_ATTACHMENT_ROOT=' . $sandbox . '/dcm_documents');
    $bootstrap = <<<'PHP'
<?php
if (!preg_match('/^urans_test_vessel_[a-f0-9]{12}$/D', getenv('URANS_VESSEL_TEST_DB'))) { throw new RuntimeException('Unsafe HTTP test database'); }
define('PRIVATE_PATH', SOURCE_ROOT . '/private');
define('SHARED_PATH', __DIR__ . '/shared');
define('WWW_ROOT', '');
define('STORAGE_PATH', dirname(__DIR__) . '/documents');
define('CSRF_TOKEN_NAME', 'test_token');
define('APP_ENV',getenv('URANS_DCM_TEST_APP_ENV') ?: 'development');
session_name('URANS_VESSEL_ISOLATED_TEST');
session_start();
$_SESSION['test_token'] = 'valid-test-token';
require PRIVATE_PATH . '/helpers/functions.php';
require PRIVATE_PATH . '/helpers/auth.php';
require PRIVATE_PATH . '/helpers/csrf.php';
require PRIVATE_PATH . '/database/ActiveRecord.php';
require PRIVATE_PATH . '/models/Auditlog.php';
require PRIVATE_PATH . '/classes/Audit.php';
require PRIVATE_PATH . '/classes/NotificationService.php';
require PRIVATE_PATH . '/classes/VesselLicenseStatusService.php';
require PRIVATE_PATH . '/classes/VesselAttachmentService.php';
require PRIVATE_PATH . '/classes/DataCorrectionAttachmentService.php';
require PRIVATE_PATH . '/classes/DataCorrectionCategory.php';
require PRIVATE_PATH . '/classes/DataCorrectionRecipient.php';
require PRIVATE_PATH . '/classes/CompliancePermissionService.php';
require PRIVATE_PATH . '/classes/ComplianceRecordService.php';
$database = new PDO('mysql:host=' . getenv('URANS_VESSEL_TEST_HOST') . ';dbname=' . getenv('URANS_VESSEL_TEST_DB') . ';charset=utf8mb4', getenv('URANS_VESSEL_TEST_USER'), getenv('URANS_VESSEL_TEST_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
if ($database->query('SELECT DATABASE()')->fetchColumn() !== getenv('URANS_VESSEL_TEST_DB')) { throw new RuntimeException('Wrong HTTP database'); }
ActiveRecord::set_database($database);
class Database { public static function connect() { global $database; return $database; } }
$session = new class {
    public $role;
    public function __construct() { $this->role = $_SERVER['HTTP_X_TEST_ROLE'] ?? 'guest'; }
    public function is_logged_in() { return $this->role !== 'guest'; }
    public function get_user_id() {
        if (!empty($_SERVER['HTTP_X_TEST_USER_ID'])) {
            global $database;
            $statement = $database->prepare('SELECT id FROM users WHERE id=? AND role=? AND is_active=1');
            $statement->execute([(int)$_SERVER['HTTP_X_TEST_USER_ID'], $this->role]);
            return (int)$statement->fetchColumn();
        }
        return ['admin'=>1,'superuser'=>2,'liaison'=>3,'neighboring'=>4,'inspector'=>5,'executive'=>6,'international'=>7][$this->role] ?? 0;
    }
};
$_SESSION['user_id'] = $session->get_user_id();
$_SESSION['username'] = 'synthetic_' . $session->role;
$_SESSION['role'] = $session->role;
$_SESSION['lang'] = ($_SERVER['HTTP_X_TEST_LANG'] ?? 'en') === 'th' ? 'th' : 'en';
function t($group, $key) { $strings = require PRIVATE_PATH . '/lang/' . ($_SESSION['lang'] ?? 'en') . '/' . $group . '.php'; return $strings[$key] ?? $key; }
PHP;
    file_put_contents($sandbox . '/private/initialize.php', "<?php define('SOURCE_ROOT', " . var_export($root, true) . "); ?>\n" . $bootstrap);
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $server = proc_open([PHP_BINARY, '-d', 'error_log=' . $sandbox . '/php_error.log', '-S', $address, '-t', $sandbox . '/public'], [0 => ['pipe', 'r'], 1 => ['file', $sandbox . '/stdout.log', 'a'], 2 => ['file', $sandbox . '/stderr.log', 'a']], $pipes);
    $deadline = microtime(true) + 5;
    do { $ready = @stream_socket_client('tcp://' . $address, $errno, $error, 0.2); } while ($ready === false && microtime(true) < $deadline);
    vessel_db_assert(is_resource($ready), 'Test HTTP server did not start.');
    fclose($ready);
    $request = static function (string $path, string $role, array $post = [], ?string $xlsx = null, bool $validToken = true, string $language = 'en') use ($address): array {
        $content = '';
        $type = 'application/x-www-form-urlencoded';
        if ($post !== [] || $xlsx !== null) {
            if ($validToken) { $post['test_token'] = 'valid-test-token'; }
            if ($xlsx !== null) {
                $boundary = 'URANSTEST' . bin2hex(random_bytes(8));
                $type = 'multipart/form-data; boundary=' . $boundary;
                foreach ($post as $key => $value) { $content .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"$key\"\r\n\r\n$value\r\n"; }
                $content .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"vessel_file\"; filename=\"synthetic.xlsx\"\r\nContent-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet\r\n\r\n" . $xlsx . "\r\n--$boundary--\r\n";
            } else { $content = http_build_query($post); }
        }
        $context = stream_context_create(['http' => ['method' => $post !== [] || $xlsx !== null ? 'POST' : 'GET', 'header' => "X-Test-Role: $role\r\nX-Test-Lang: $language\r\nContent-Type: $type", 'content' => $content, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 15]]);
        $body = file_get_contents('http://' . $address . $path, false, $context);
        return ['headers' => implode("\n", $http_response_header), 'body' => $body];
    };
    if (in_array('--edit-only', $argv ?? [], true)) {
        require_once $root . '/tests/vessel_edit_validation.php';
        run_vessel_edit_validation($test, $request);
        return;
    }
    if (in_array('--vessel-attachments-only', $argv ?? [], true)) {
        $attachmentStorage = $sandbox . '/documents/attachments/vessels';
        mkdir($attachmentStorage, 0777, true);
        vessel_db_seed($test, 'vessel_licenses', [
            'vessel_id' => 1, 'license_no' => 'SYN-LIC', 'source_system' => 'MYANMAR_REGISTRY',
            'is_active' => 1, 'expiry_date' => (new DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d'),
        ]);
        vessel_db_seed($test, 'vessel_master', [
            'id' => 2, 'license_no' => 'OTHER-SYN-LIC', 'vessel_name' => 'Other synthetic vessel',
            'registry_id' => 'OTHER-SYN-REG', 'flag_country' => 'MYANMAR', 'vessel_type' => 'Carrier',
        ]);
        vessel_db_seed($test, 'vessel_licenses', [
            'vessel_id' => 2, 'license_no' => 'OTHER-SYN-LIC', 'source_system' => 'MYANMAR_REGISTRY',
            'is_active' => 1, 'expiry_date' => (new DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d'),
        ]);
        require_once $root . '/tests/vessel_attachment_validation.php';
        run_vessel_attachment_validation($test, $address, $attachmentStorage, $request);
        return;
    }
    if (in_array('--manual-status-only', $argv ?? [], true)) {
        require_once $root . '/tests/vessel_manual_status_validation.php';
        run_vessel_manual_status_validation($test, $request, $root);
        return;
    }
    foreach (['superuser', 'admin', 'liaison', 'neighboring', 'inspector', 'guest'] as $role) {
        $download = $request('/vessel/download_import_template.php', $role);
        $allowed = $role === 'liaison';
        if ($allowed) {
            vessel_db_assert(
                strpos($download['headers'], '200 OK') !== false
                && strpos($download['headers'], 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet') !== false
                && strpos($download['headers'], 'Content-Disposition: attachment; filename="vessel_import_template.xlsx"') !== false
                && hash('sha256', $download['body']) === hash_file('sha256', $root . '/storage/templates/vessel_import_template.xlsx'),
                'Annotated XLSX download failed or changed workbook bytes for ' . $role
            );
        } else {
            vessel_db_assert(strpos($download['headers'], '302') !== false && $download['body'] === '', 'Unauthorized template download returned workbook bytes.');
        }
    }
    foreach (['th', 'en'] as $language) {
        $page = $request('/vessel/import.php', 'liaison', [], null, true, $language);
        $strings = require $root . '/private/lang/en/vessel.php';
        vessel_db_assert(strpos($page['headers'], '200 OK') !== false && strpos($page['body'], $strings['accepted_format_note']) !== false, 'English import instruction was not rendered in language mode ' . $language);
    }
    echo "PASS: annotated template HTTP download and authorization; approved English instruction in TH/EN UI\n";
    $exportFingerprint = static function () use ($test): string {
        $state = [];
        foreach (['vessel_master', 'vessel_licenses', 'audit_logs', 'system_notifications', 'system_notification_reads'] as $table) {
            $state[$table] = $test->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetchAll();
        }
        return hash('sha256', serialize($state));
    };
    $beforeExport = $exportFingerprint();
    $exportCount = (int)$test->query('SELECT COUNT(*) FROM vessel_master WHERE deleted_at IS NULL')->fetchColumn();
    foreach (['superuser', 'admin', 'inspector', 'liaison', 'neighboring', 'executive', 'international', 'guest'] as $role) {
        $download = $request('/vessel/download_excel.php?start=0&length=1&search=nomatch', $role);
        if (in_array($role, ['superuser', 'admin', 'inspector', 'liaison', 'neighboring'], true)) {
            vessel_db_assert(
                strpos($download['headers'], '200 OK') !== false
                && strpos($download['headers'], 'filename="vessel_master.xlsx"') !== false,
                'Vessel Excel download failed: ' . $role . ' ' . $download['headers']
            );
            $exportXlsx = \Shuchkin\SimpleXLSX::parseData($download['body']);
            vessel_db_assert($exportXlsx !== false, 'Downloaded Vessel Excel is unreadable.');
            $exportXlsx->setDateTimeFormat(false);
            $exportRows = $exportXlsx->rows();
            vessel_db_assert(count($exportRows) === $exportCount + 1 && count($exportRows[0]) === 11 && $exportRows[0][10] === 'license_expiry_date', 'Vessel Excel export was paginated/filtered or changed headers.');
            $exportIds = array_column(array_slice($exportRows, 1), 0);
            vessel_db_assert(count(array_unique($exportIds)) === $exportCount, 'Duplicate vessels in HTTP export.');
        } else {
            vessel_db_assert(strpos($download['headers'], '302') !== false && $download['body'] === '', 'Unauthorized Vessel Excel download exposed data.');
        }
    }
    vessel_db_assert($beforeExport === $exportFingerprint(), 'Excel export changed Vessel/License data, Audit or Notifications.');
    vessel_db_assert(glob($sandbox . '/documents/exports/urans-vessels-*') === [], 'Excel export left temporary files behind.');
    echo "PASS: Vessel Excel HTTP download, existing List role guards, no pagination/filtering, 11 headers, unique Vessel rows, no DB/Audit/Notification changes and temporary-file cleanup\n";
    if (in_array('--reply-attachments-only', $argv ?? [], true)) {
        require_once $root . '/tests/data_correction_reply_attachment_validation.php';
        run_data_correction_reply_attachment_validation($test, $address, $sandbox . '/dcm_documents');
        echo "PASS: focused Reply Attachment validation only; isolated database and private storage\n";
        return;
    }
    if (in_array('--data-correction-only', $argv ?? [], true)) {
        require_once $root . '/tests/data_correction_attachment_validation.php';
        run_data_correction_attachment_validation($test, $address, $sandbox . '/dcm_documents');
        require_once $root . '/tests/data_correction_category_validation.php';
        run_data_correction_category_validation($test, $address, $sandbox . '/dcm_documents');
        require_once $root . '/tests/data_correction_recipient_validation.php';
        run_data_correction_recipient_validation($test, $address, $sandbox . '/dcm_documents');
        require_once $root . '/tests/data_correction_reply_attachment_validation.php';
        run_data_correction_reply_attachment_validation($test, $address, $sandbox . '/dcm_documents');
        echo "PASS: focused Data Correction validation only; isolated database and private storage\n";
        return;
    }
    $concurrentScript = $sandbox . '/concurrent_status.php';
    $concurrentBarrier = $sandbox . '/concurrent_status.start';
    $concurrentChildSource = <<<'PHP'
<?php
require_once '__SOURCE_ROOT__/private/database/ActiveRecord.php';
require_once '__SOURCE_ROOT__/private/models/Auditlog.php';
require_once '__SOURCE_ROOT__/private/classes/Audit.php';
require_once '__SOURCE_ROOT__/private/classes/VesselLicenseStatusService.php';
$db = new PDO('mysql:host=' . getenv('URANS_VESSEL_TEST_HOST') . ';dbname=' . getenv('URANS_VESSEL_TEST_DB') . ';charset=utf8mb4', getenv('URANS_VESSEL_TEST_USER'), getenv('URANS_VESSEL_TEST_PASS'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
ActiveRecord::set_database($db);
$_SESSION = ['user_id'=>null,'username'=>'concurrency-test','role'=>'system'];
$_SERVER = [];
$id = (int)($argv[1] ?? 0);
file_put_contents(__DIR__ . '/concurrent_status.ready.' . $id, 'ready');
$deadline = microtime(true) + 20;
while (!is_file(__DIR__ . '/concurrent_status.start') && microtime(true) < $deadline) { usleep(10000); }
if (!is_file(__DIR__ . '/concurrent_status.start')) { fwrite(STDERR, 'Start barrier timed out.'); exit(2); }
VesselLicenseStatusService::syncForVessel($db, (int)($argv[2] ?? 0), 'concurrent_test');
PHP;
    $concurrentChildSource = str_replace('__SOURCE_ROOT__', str_replace('\\', '/', $root), $concurrentChildSource);
    file_put_contents($concurrentScript, $concurrentChildSource);
    $workerCount = 6;
    $workers = [];
    for ($worker = 1; $worker <= $workerCount; $worker++) {
        $workers[$worker] = proc_open([PHP_BINARY, $concurrentScript, (string)$worker, (string)$concurrentVesselId], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $workerPipes);
        if (!is_resource($workers[$worker])) { throw new RuntimeException('Unable to start concurrent status worker.'); }
        fclose($workerPipes[0]);
        $workers[$worker] = ['process'=>$workers[$worker],'pipes'=>$workerPipes];
    }
    $readyDeadline = microtime(true) + 15;
    do {
        $readyCount = 0;
        for ($worker = 1; $worker <= $workerCount; $worker++) {
            if (is_file($sandbox . '/concurrent_status.ready.' . $worker)) { $readyCount++; }
        }
        if ($readyCount === $workerCount) { break; }
        usleep(20000);
    } while (microtime(true) < $readyDeadline);
    vessel_db_assert($readyCount === $workerCount, 'Concurrent status workers did not all reach the start barrier.');
    $auditCountBeforeConcurrent = (int)$test->query("SELECT COUNT(*) FROM audit_logs WHERE action='VESSEL_STATUS_AUTO_UPDATE' AND target_table='vessel_master' AND record_id=".$concurrentVesselId)->fetchColumn();
    file_put_contents($concurrentBarrier, 'go');
    foreach ($workers as $worker => $entry) {
        $stdout = stream_get_contents($entry['pipes'][1]); fclose($entry['pipes'][1]);
        $stderr = stream_get_contents($entry['pipes'][2]); fclose($entry['pipes'][2]);
        $exitCode = proc_close($entry['process']);
        vessel_db_assert($exitCode === 0, 'Concurrent status worker failed: ' . $worker . ' ' . $stdout . ' ' . $stderr);
    }
    $concurrentStatus = (int)$test->query('SELECT is_active FROM vessel_master WHERE id='.$concurrentVesselId)->fetchColumn();
    $auditCountAfterConcurrent = (int)$test->query("SELECT COUNT(*) FROM audit_logs WHERE action='VESSEL_STATUS_AUTO_UPDATE' AND target_table='vessel_master' AND record_id=".$concurrentVesselId)->fetchColumn();
    vessel_db_assert($concurrentStatus === 1 && $auditCountAfterConcurrent === $auditCountBeforeConcurrent + 1, 'Concurrent status reconciliation produced wrong state or duplicate Audit.');
    $multi = curl_multi_init();
    $handles = [];
    foreach (range(1, 8) as $requestNumber) {
        $path = $requestNumber % 2 === 0
            ? '/vessel/view.php?id=' . $concurrentVesselId
            : '/vessel/vessel_master.php';
        $handle = curl_init('http://' . $address . $path);
        curl_setopt_array($handle, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['X-Test-Role: liaison','X-Test-Lang: en'],CURLOPT_TIMEOUT=>20]);
        curl_multi_add_handle($multi, $handle);
        $handles[] = $handle;
    }
    do {
        $multiStatus = curl_multi_exec($multi, $active);
        if ($active) { curl_multi_select($multi, 1.0); }
    } while ($active && $multiStatus === CURLM_OK);
    foreach ($handles as $handle) {
        $responseBody = curl_multi_getcontent($handle);
        $responseCode = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        vessel_db_assert($responseCode === 200, 'Concurrent Vessel List/View HTTP request failed: HTTP ' . $responseCode . ' ' . substr(strip_tags((string)$responseBody), 0, 350) . ' | ' . (is_file($sandbox . '/php_error.log') ? file_get_contents($sandbox . '/php_error.log') : ''));
        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);
    }
    curl_multi_close($multi);
    vessel_db_assert((int)$test->query('SELECT is_active FROM vessel_master WHERE id='.$concurrentVesselId)->fetchColumn() === 1, 'Concurrent List/View changed the correct Vessel status.');
    vessel_db_assert((int)$test->query("SELECT COUNT(*) FROM audit_logs WHERE action='VESSEL_STATUS_AUTO_UPDATE' AND target_table='vessel_master' AND record_id=".$concurrentVesselId)->fetchColumn() === $auditCountAfterConcurrent, 'Concurrent List/View requests created duplicate status Audit.');
    vessel_db_assert((int)$test->query('SELECT COUNT(*) FROM vessel_licenses WHERE vessel_id='.$concurrentVesselId)->fetchColumn() === 1, 'Concurrent reconciliation changed License row count.');
    echo "PASS: six concurrent MySQL status reconciliations and eight concurrent List/View HTTP requests; one status Audit only, no License loss or duplicate Vessel\n";
    $exportPage = $request('/vessel/vessel_master.php', 'liaison');
    vessel_db_assert(strpos($exportPage['body'], '/vessel/download_excel.php') > strpos($exportPage['body'], '/vessel/batches/index.php') && strpos($exportPage['body'], 'Download Excel') !== false, 'Download Excel button is missing or not beside Import History.');
    echo "PASS: Download Excel button beside Import History in Liaison Vessel Master\n";

    $master = static function () use ($test): array { return $test->query('SELECT * FROM vessel_master WHERE id=1')->fetch(); };
    $count = static function (string $table) use ($test): int { return (int) $test->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn(); };
    $fingerprint = static function () use ($test): string {
        $state = [];
        foreach (['vessel_master','vessel_snapshot','vessel_licenses','vessel_dqf_flag','etl_import_batches','audit_logs','system_notifications','system_notification_reads'] as $table) { $state[$table] = $test->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetchAll(); }
        return hash('sha256', serialize($state));
    };
    $complianceFingerprint = static function () use ($test): string {
        $state = [];
        foreach (['vessel_compliance_records','audit_logs','system_notifications','system_notification_reads'] as $table) { $state[$table] = $test->query('SELECT * FROM `' . $table . '` ORDER BY id')->fetchAll(); }
        return hash('sha256',serialize($state));
    };
    $complianceBefore = $complianceFingerprint();
    foreach (['th','en'] as $language) {
        $test->exec("UPDATE vessel_licenses SET is_active=1 WHERE license_no='COMPLIANCE-GATE-LIC'");
        $test->exec('UPDATE vessel_master SET is_active=1 WHERE id=1');
        $languageStrings = require $root . '/private/lang/' . $language . '/compliance.php';
        foreach (['admin','superuser','inspector','liaison','executive','international','neighboring'] as $role) {
            $list = $request('/compliance_records/index.php?record_group=ABNORMAL_EVENT&verification_status=UNVERIFIED&record_status=ACTIVE',$role,[],null,true,$language);
            vessel_db_assert(strpos($list['headers'],'200 OK')!==false && strpos($list['body'],$languageStrings['module_title'])!==false && strpos($list['body'],'name="record_group"')!==false,'Compliance read/filter UI denied: '.$role.' '.$language.' | '.$list['headers'].' | '.substr(strip_tags($list['body']),0,500).' | '.(is_file($sandbox.'/php_error.log') ? file_get_contents($sandbox.'/php_error.log') : ''));
            $canCreate = in_array($role,['admin','superuser','inspector'],true);
            vessel_db_assert((strpos($list['body'],'/compliance_records/add.php')!==false)===$canCreate,'Compliance Add UI permission changed: '.$role.' '.$language);
            if ($role === 'liaison') { vessel_db_assert(strpos($list['body'],$languageStrings['read_only'])!==false,'Liaison read-only indicator missing: '.$language); }
            $data = $request('/compliance_records/data.php?draw=1&start=0&length=25&record_group=ABNORMAL_EVENT',$role,[],null,true,$language);
            $dataPayload = json_decode($data['body'],true);
            vessel_db_assert(strpos($data['headers'],'200 OK')!==false && count($dataPayload['data'] ?? [])===2,'Compliance data list read denied: '.$role.' '.$language);
            $liaisonActions = '';
            foreach ($dataPayload['data'] as $row) {
                $recordId = (int)$row['id'];
                $actions = (string)$row['actions_html'];
                vessel_db_assert(strpos($actions,'/compliance_records/view.php?id='.$recordId)!==false,'Compliance detail link missing: '.$role);
                $canManageRecord = in_array($role,['admin','superuser'],true) || ($role==='inspector' && $recordId===900002);
                $canCancelRecord = $canManageRecord || ($role==='inspector' && $recordId===900002);
                $canDeleteRecord = in_array($role,['admin','superuser'],true);
                vessel_db_assert((strpos($actions,'/compliance_records/edit.php')!==false)===$canManageRecord,'Compliance Edit UI permission changed: '.$role.' record '.$recordId);
                vessel_db_assert((strpos($actions,'/compliance_records/cancel.php')!==false)===$canCancelRecord,'Compliance Confirm/Cancel UI permission changed: '.$role.' record '.$recordId);
                vessel_db_assert((strpos($actions,'/compliance_records/delete.php')!==false)===$canDeleteRecord,'Compliance Delete UI permission changed: '.$role.' record '.$recordId);
                if ($recordId===900001) { $liaisonActions=$actions; }
            }
            $detail = $request('/compliance_records/view.php?id=900001',$role,[],null,true,$language);
            vessel_db_assert(strpos($detail['headers'],'200 OK')!==false && strpos($detail['body'],'Synthetic liaison abnormal record')!==false,'Compliance detail read denied: '.$role.' '.$language);
            if ($role==='liaison') {
                foreach (['/compliance_records/edit.php','/compliance_records/cancel.php','/compliance_records/delete.php'] as $writeUrl) {
                    vessel_db_assert(strpos($detail['body'],$writeUrl)===false,'Liaison detail UI exposed a write action: '.$writeUrl.' '.$language);
                }
            }
            if (in_array($role,['admin','superuser','inspector'],true)) {
                $add = $request('/compliance_records/add.php',$role,[],null,true,$language);
                $reference = $request('/compliance_records/reference_options.php?vessel_master_id=1',$role,[],null,true,$language);
                vessel_db_assert(strpos($add['headers'],'200 OK')!==false && strpos($reference['headers'],'200 OK')!==false,'Existing compliance write-role access changed: '.$role);
            }
        }
        $test->exec("UPDATE vessel_licenses SET is_active=0 WHERE license_no='COMPLIANCE-GATE-LIC'");
        $test->exec('UPDATE vessel_master SET is_active=0 WHERE id=1');
        foreach (['admin','superuser','inspector'] as $role) {
            $inactiveReference = $request('/compliance_records/reference_options.php?vessel_master_id=1',$role,[],null,true,$language);
            $inactiveReferencePayload = json_decode($inactiveReference['body'],true);
            vessel_db_assert(
                strpos($inactiveReference['headers'],'422')!==false
                && ($inactiveReferencePayload['ok'] ?? true) === false
                && ($inactiveReferencePayload['message'] ?? '') === $languageStrings['active_vessel_license_required'],
                'Inactive/disabled-license vessel was not rejected by the Compliance reference API: '.$role.' '.$language
            );
        }
        $inactivePost = $request('/compliance_records/add.php','admin',[
            'vessel_master_id'=>1,
            'record_group'=>'ABNORMAL_EVENT',
            'record_type_id'=>900,
            'record_date'=>'2026-01-15',
            'title'=>'Must be rejected for inactive vessel',
        ],null,true,$language);
        vessel_db_assert(
            strpos($inactivePost['headers'],'200 OK')!==false
            && strpos($inactivePost['body'],$languageStrings['active_vessel_license_required'])!==false
            && $complianceFingerprint()===$complianceBefore,
            'Direct Compliance POST did not reject inactive vessel without writing data: '.$language
        );
        require_once $root . '/private/classes/VesselLicenseStatusService.php';
        require_once $root . '/private/classes/ComplianceRecordService.php';
        $test->beginTransaction();
        try {
            ComplianceRecordService::insertRecord($test, ['vessel_master_id'=>1], 1, null);
            throw new RuntimeException('Compliance service accepted an inactive vessel.');
        } catch (DomainException $exception) {
            vessel_db_assert($exception->getMessage()==='active_vessel_license_required','Compliance service returned an unexpected inactive-vessel error.');
        } finally {
            if ($test->inTransaction()) { $test->rollBack(); }
        }
        vessel_db_assert($complianceFingerprint()===$complianceBefore,'Compliance service gate changed data while rejecting an inactive vessel.');
        if (!in_array('--skip-known-liaison-direct-write', $argv ?? [], true)) {
            foreach ([
                ['/compliance_records/add.php',['vessel_master_id'=>1,'record_group'=>'ABNORMAL_EVENT','record_type_id'=>900,'record_date'=>'2026-01-15','title'=>'Should not be created']],
                ['/compliance_records/edit.php?id=900001',['id'=>900001,'title'=>'Should not be edited']],
                ['/compliance_records/cancel.php',['id'=>900001,'cancel_reason'=>'Direct endpoint test','confirm_action'=>'1']],
                ['/compliance_records/delete.php?id=900001',['id'=>900001,'delete_reason'=>'Direct endpoint test','confirm_action'=>'1']],
            ] as [$path,$post]) {
                $response = $request($path,'liaison',$post,null,true,$language);
                vessel_db_assert(strpos($response['headers'],'302')!==false && $complianceFingerprint()===$complianceBefore,'Liaison direct write endpoint mutated/accepted request: '.$path.' '.$language);
            }
        }
        if (!in_array('--skip-known-liaison-direct-write', $argv ?? [], true)) {
            $referenceDenied = $request('/compliance_records/reference_options.php?vessel_master_id=1','liaison',[],null,true,$language);
            vessel_db_assert(strpos($referenceDenied['headers'],'403')!==false && $complianceFingerprint()===$complianceBefore,'Liaison reference-options endpoint remained available: '.$language);
        }
        $vesselDetail = $request('/vessel/view.php?id=1','liaison',[],null,true,$language);
        if (!in_array('--skip-known-liaison-cta', $argv ?? [], true)) {
            vessel_db_assert(strpos($vesselDetail['headers'],'200 OK')!==false && strpos($vesselDetail['body'],'/compliance_records/add.php')===false,'Liaison Add history CTA remained on Vessel View: '.$language);
        }
    }
    echo "PASS: Liaison Compliance TH/EN read/filter/detail and role regression"
        . (in_array('--skip-known-liaison-direct-write', $argv ?? [], true) ? " (known Liaison direct-write/reference checks skipped)" : '')
        . (in_array('--skip-known-liaison-cta', $argv ?? [], true) ? " (known Liaison detail CTA check skipped)" : '')
        . "\n";
    $before = $fingerprint();
    $response = $request('/vessel/upload_registry.php', 'liaison', ['action' => 'merge_master', 'batch_id' => 1]);
    vessel_db_assert(strpos($response['headers'], '410 Gone') !== false && $fingerprint() === $before, 'Legacy request mutated isolated database.');
    echo "PASS: legacy actual-DB no-mutation fingerprint\n";
    foreach (['superuser','admin','guest','inspector','neighboring','executive','international'] as $role) {
        $response = $request('/vessel/edit.php?id=1', $role, ['owner_name' => 'Unauthorized']);
        vessel_db_assert(strpos($response['headers'], '302 Found') !== false && $fingerprint() === $before, 'Unauthorized edit accepted.');
    }
    foreach (['add.php','delete.php'] as $route) {
        $response = $request('/vessel/' . $route, 'liaison', ['id' => 1]);
        vessel_db_assert(strpos($response['headers'], $route === 'delete.php' ? '410 Gone' : 'Location: /vessel/import.php') !== false && $fingerprint() === $before, 'Liaison Add must retain import-only creation; Delete must remain unavailable.');
    }
    $response = $request('/vessel/edit.php?id=1', 'liaison', ['owner_name' => 'No CSRF'], null, false);
    vessel_db_assert($fingerprint() === $before && strpos($response['headers'], '200 OK') !== false, 'CSRF rejection failed.');
    foreach (['0', '-1', 'invalid', '%5B%5D'] as $invalidId) {
        $response = $request('/vessel/edit.php?id=' . $invalidId, 'liaison', ['owner_name' => 'Invalid ID']);
        vessel_db_assert(strpos($response['headers'], '302 Found') !== false && $fingerprint() === $before, 'Invalid ID was accepted.');
    }
    $response = $request('/vessel/edit.php?id=1', 'liaison');
    $document = new DOMDocument();
    @$document->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
    $xpath = new DOMXPath($document);
    foreach (['vessel_name','registry_id','flag_country'] as $field) {
        vessel_db_assert($xpath->query('//input[@name="' . $field . '"][@readonly]')->length === 1, 'Protected input is editable: ' . $field);
    }
    vessel_db_assert($xpath->query('//*[@id="vessel_licenses_display"][@role="textbox"][@aria-readonly="true"]')->length === 1 && $xpath->query('//form//*[@name="license_no"]')->length === 0, 'Displayed licenses must be readonly and excluded from form submission.');
    vessel_db_assert($xpath->query('//form//*[@name="data_status" or @name="is_active" or @name="manual_deactivated"]')->length === 0, 'Edit must not contain status controls.');
    foreach (['owner_name','vessel_type','length_m','width_m','gross_tonnage_gt'] as $field) {
        vessel_db_assert($xpath->query('//input[@name="' . $field . '"][not(@readonly) and not(@disabled)]')->length === 1, 'Allowed input is not editable: ' . $field);
    }
    foreach (['is_active'=>'0', 'manual_deactivated'=>'1', 'data_status'=>'RETIRED'] as $field=>$value) {
        $response = $request('/vessel/edit.php?id=1', 'liaison', ['owner_name'=>'Must not save', $field=>$value]);
        vessel_db_assert($fingerprint() === $before && strpos($response['body'], 'alert-danger') !== false, 'Direct Edit status POST was not rejected: '.$field);
    }
    $response = $request('/vessel/edit.php?id=1', 'liaison', ['owner_name'=>'Manual owner','vessel_type'=>'Fishing','length_m'=>'35','width_m'=>'6','gross_tonnage_gt'=>'120','vessel_name'=>'Tampered','registry_id'=>'OTHER','flag_country'=>'OTHER','license_no'=>'OTHER','source_system'=>'OTHER']);
    vessel_db_assert(strpos($response['headers'], '302 Found') !== false, 'Valid manual edit failed: ' . $response['body']);
    $saved = $master();
    vessel_db_assert($saved['owner_name'] === 'Manual owner' && $saved['length_m'] === '35.00' && $saved['registry_id'] === 'SYN-REG' && $saved['vessel_name'] === 'Synthetic vessel' && $saved['license_no'] === 'SYN-LIC' && $saved['flag_country'] === 'MYANMAR' && $saved['data_status'] === 'ACTIVE' && $saved['source_system'] === 'MYANMAR_REGISTRY', 'Manual server allowlist failed.');
    $audit = $test->query("SELECT * FROM audit_logs WHERE action='VESSEL_UPDATE' ORDER BY id DESC LIMIT 1")->fetch();
    $changes = json_decode($audit['description'], true)['changes'];
    vessel_db_assert((int) $audit['user_id'] === 3 && (int) $audit['record_id'] === 1 && $changes['owner_name']['old'] === 'Original owner' && $changes['owner_name']['new'] === 'Manual owner' && $count('system_notifications') === 0, 'Manual audit/notification mismatch.');
    $before = $fingerprint();
    $request('/vessel/edit.php?id=1', 'liaison', ['owner_name'=>'','length_m'=>'35.00']);
    vessel_db_assert($fingerprint() === $before, 'Blank/no-op edit mutated data or audit.');
    foreach ([['length_m'=>'0'],['width_m'=>'100'],['gross_tonnage_gt'=>'invalid'],['vessel_type'=>str_repeat('A',51)]] as $invalid) {
        $request('/vessel/edit.php?id=1', 'liaison', $invalid);
        vessel_db_assert($fingerprint() === $before, 'Invalid manual data was saved.');
    }
    $test->exec("CREATE TRIGGER test_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic audit failure'");
    $request('/vessel/edit.php?id=1', 'liaison', ['owner_name'=>'Must roll back']);
    vessel_db_assert($fingerprint() === $before, 'Audit failure did not roll back manual update.');
    $test->exec('DROP TRIGGER test_audit_failure');
    foreach (['liaison'] as $role) {
        $response = $request('/vessel/edit.php?id=1', $role, ['owner_name' => 'Synthetic ' . $role, 'license_no' => 'FORGED-MASTER-LICENSE']);
        vessel_db_assert(strpos($response['headers'], '302 Found') !== false && $master()['owner_name'] === 'Synthetic ' . $role && $master()['license_no'] === 'SYN-LIC' && $count('system_notifications') === 0, 'Liaison edit or master-license protection regression.');
    }
    $before = $fingerprint();
    foreach (['liaison'] as $role) {
        $response = $request('/vessel/edit.php?id=1', $role);
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
        vessel_db_assert((new DOMXPath($document))->query('//input[@name="flag_country"][@readonly]')->length === 1, 'Web flag is editable for ' . $role);
        foreach (['MYANMAR1','THAILAND',''] as $submittedFlag) {
            $response = $request('/vessel/edit.php?id=1', $role, ['flag_country'=>$submittedFlag]);
            vessel_db_assert(strpos($response['headers'], '302 Found') !== false && $fingerprint() === $before, 'Direct Web flag request mutated data/events for ' . $role);
        }
    }
    echo "PASS: all Web roles have readonly flag and server-side flag tampering causes no mutation/audit/notification\n";
    echo "PASS: manual HTTP permissions/CSRF/allowlist/no-clear/no-op/schema validation, actor before-after audit and audit-failure rollback; no notifications\n";
    vessel_db_seed($test, 'vessel_licenses', ['vessel_id'=>1,'license_no'=>'SYN-LIC','source_system'=>'MYANMAR_REGISTRY','is_active'=>1]);
    $statusLicenseId = (int) $test->lastInsertId();
    vessel_db_seed($test, 'vessel_licenses', ['vessel_id'=>1,'license_no'=>'STATUS-SIBLING','source_system'=>'MYANMAR_REGISTRY','is_active'=>1]);
    $siblingLicenseId = (int) $test->lastInsertId();
    vessel_db_seed($test, 'vessel_master', ['id'=>2,'license_no'=>'STATUS-OTHER-LIC','vessel_name'=>'Synthetic status other vessel','registry_id'=>'STATUS-OTHER-REG','vessel_type'=>'Carrier','flag_country'=>'MYANMAR']);
    vessel_db_seed($test, 'vessel_licenses', ['vessel_id'=>2,'license_no'=>'STATUS-OTHER-LIC','source_system'=>'MYANMAR_REGISTRY','is_active'=>1]);
    $otherLicenseId = (int) $test->lastInsertId();
    $before = $fingerprint();
    $statusPost = ['vessel_id'=>1,'license_id'=>$statusLicenseId,'is_active'=>'0'];
    foreach (['admin','superuser','guest','inspector','neighboring','executive','international'] as $role) {
        $response = $request('/vessel/license_status.php', $role, $statusPost);
        vessel_db_assert(strpos($response['headers'], '302 Found') !== false && $fingerprint() === $before, 'Unauthorized license state mutation: ' . $role);
    }
    $response = $request('/vessel/license_status.php', 'liaison');
    vessel_db_assert(strpos($response['headers'], '405 Method Not Allowed') !== false && $fingerprint() === $before, 'GET license mutation accepted.');
    $response = $request('/vessel/license_status.php', 'liaison', $statusPost, null, false);
    vessel_db_assert(strpos($response['headers'], '403 Forbidden') !== false && $fingerprint() === $before, 'Missing license CSRF accepted.');
    $response = $request('/vessel/license_status.php', 'liaison', $statusPost + ['test_token'=>'wrong'], null, false);
    vessel_db_assert(strpos($response['headers'], '403 Forbidden') !== false && $fingerprint() === $before, 'Invalid license CSRF accepted.');
    foreach ([['vessel_id'=>1,'license_id'=>$otherLicenseId,'is_active'=>'0'], ['vessel_id'=>2,'license_id'=>$statusLicenseId,'is_active'=>'0'], ['vessel_id'=>1,'license_id'=>999999,'is_active'=>'0']] as $invalidOwner) {
        $response = $request('/vessel/license_status.php', 'liaison', $invalidOwner);
        vessel_db_assert(strpos($response['headers'], '404 Not Found') !== false && $fingerprint() === $before, 'License/vessel ownership check failed.');
    }
    foreach (['2','-1','true',''] as $invalidState) {
        $response = $request('/vessel/license_status.php', 'liaison', array_replace($statusPost, ['is_active'=>$invalidState]));
        vessel_db_assert(strpos($response['headers'], '422 Unprocessable Content') !== false || strpos($response['headers'], '422 Unknown Status Code') !== false || strpos($response['headers'], '422 Unprocessable Entity') !== false, 'Invalid license state accepted.');
        vessel_db_assert($fingerprint() === $before, 'Invalid license state mutated database.');
    }
    $masterBeforeStatus = $master();
    $siblingBefore = $test->query('SELECT * FROM vessel_licenses WHERE id=' . $siblingLicenseId)->fetch();
    $otherBefore = $test->query('SELECT * FROM vessel_licenses WHERE id=' . $otherLicenseId)->fetch();
    $notificationsBefore = $count('system_notifications');
    foreach (['liaison'=>3] as $role=>$actor) {
        foreach (['0','1'] as $targetStatus) {
            $oldCount = (int) $test->query('SELECT COUNT(*) FROM vessel_licenses WHERE is_active=1')->fetchColumn();
            $response = $request('/vessel/license_status.php', $role, array_replace($statusPost, ['is_active'=>$targetStatus]));
            vessel_db_assert(strpos($response['headers'], 'Location: /vessel/view.php?id=1') !== false, 'License status success redirect failed.');
            $licenseState = (int) $test->query('SELECT is_active FROM vessel_licenses WHERE id=' . $statusLicenseId)->fetchColumn();
            $newCount = (int) $test->query('SELECT COUNT(*) FROM vessel_licenses WHERE is_active=1')->fetchColumn();
            vessel_db_assert($licenseState === (int) $targetStatus && $newCount === $oldCount + ($targetStatus === '0' ? -1 : 1), 'Active statistics changed incorrectly.');
            $response = $request('/vessel/statistics/index.php', $role);
            $statsDocument = new DOMDocument();
            @$statsDocument->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
            $statsXpath = new DOMXPath($statsDocument);
            $activeStat = $statsXpath->query('//tr[td[1][normalize-space(.)="Active Vessel Licenses"]]/td[2]')->item(0);
            vessel_db_assert($activeStat !== null && (int) str_replace(',', '', trim($activeStat->textContent)) === $newCount, 'Statistics page displays wrong Active count.');
            $audit = $test->query("SELECT * FROM audit_logs WHERE target_table='vessel_licenses' ORDER BY id DESC LIMIT 1")->fetch();
            $details = json_decode($audit['description'], true);
            vessel_db_assert($audit['action'] === 'VESSEL_UPDATE' && (int) $audit['user_id'] === $actor && (int) $audit['record_id'] === $statusLicenseId && $details['vessel_id'] === 1 && $details['license_id'] === $statusLicenseId && $details['changes']['is_active']['new'] === (int) $targetStatus && $details['changes']['is_active']['old'] === ($targetStatus === '0' ? 1 : 0) && !empty($audit['created_at']), 'License Audit identity/old/new mismatch.');
            $beforeRetry = $fingerprint();
            $request('/vessel/license_status.php', $role, array_replace($statusPost, ['is_active'=>$targetStatus]));
            vessel_db_assert($fingerprint() === $beforeRetry, 'Duplicate status request toggled or logged again.');
        }
    }
    vessel_db_assert($master() === $masterBeforeStatus && $test->query('SELECT * FROM vessel_licenses WHERE id=' . $siblingLicenseId)->fetch() === $siblingBefore && $test->query('SELECT * FROM vessel_licenses WHERE id=' . $otherLicenseId)->fetch() === $otherBefore && $count('system_notifications') === $notificationsBefore, 'License change touched master, sibling, other vessel or notifications.');
    vessel_db_assert((int) $test->query('SELECT COUNT(*) FROM vessel_licenses WHERE vessel_id=1 AND is_active=1')->fetchColumn() === 2, 'Multiple active licenses not supported.');
    $beforeFailure = $fingerprint();
    $test->exec("CREATE TRIGGER test_license_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic license audit failure'");
    $response = $request('/vessel/license_status.php', 'liaison', $statusPost);
    vessel_db_assert(strpos($response['headers'], '500 Internal Server Error') !== false && $fingerprint() === $beforeFailure, 'License status not rolled back with audit failure.');
    $test->exec('DROP TRIGGER test_license_audit_failure');
    $test->exec('UPDATE vessel_master SET deleted_at=NOW() WHERE id=2');
    $beforeDeleted = $fingerprint();
    $response = $request('/vessel/license_status.php', 'liaison', ['vessel_id'=>2,'license_id'=>$otherLicenseId,'is_active'=>'0']);
    vessel_db_assert(strpos($response['headers'], '404 Not Found') !== false && $fingerprint() === $beforeDeleted, 'Deleted vessel license was edited.');
    $test->exec('UPDATE vessel_master SET deleted_at=NULL WHERE id=2');
    echo "PASS: license status transitions, multi-active, all-role/CSRF/method/ownership checks, retry idempotence, audit rollback, no notifications and real Statistics rendering\n";
    $import = static function (array $rows) use ($request, $test): array {
        $response = $request('/vessel/import/process.php', 'liaison', [], vessel_db_xlsx($rows));
        vessel_db_assert(strpos($response['headers'], '302 Found') !== false, 'Import HTTP failed: ' . $response['body']);
        return $test->query('SELECT * FROM vessel_snapshot ORDER BY id DESC LIMIT 1')->fetch() ?: [];
    };
    $formattingProcess = proc_open(
        ['python', '-B', $root . '/tests/vessel_import_template_formatting.py', '--fixtures', $sandbox . '/formatted_fixtures'],
        [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],
        $formattingPipes
    );
    vessel_db_assert(is_resource($formattingProcess), 'Unable to start workbook formatting fixture generation.');
    fclose($formattingPipes[0]);
    $formattingOutput = stream_get_contents($formattingPipes[1]); fclose($formattingPipes[1]);
    $formattingError = stream_get_contents($formattingPipes[2]); fclose($formattingPipes[2]);
    vessel_db_assert(proc_close($formattingProcess) === 0, 'Workbook formatting tests failed: ' . $formattingOutput . $formattingError);
    foreach (['valid', 'missing', 'invalid', 'precision_length', 'precision_width', 'precision_gt'] as $fixture) {
        $vesselCountBeforeFormattedImport = $count('vessel_master');
        $licenseCountBeforeFormattedImport = $count('vessel_licenses');
        $response = $request('/vessel/import/process.php', 'liaison', [], file_get_contents($sandbox . '/formatted_fixtures/' . $fixture . '.xlsx'));
        $snapshot = $test->query('SELECT * FROM vessel_snapshot ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        vessel_db_assert(strpos($response['headers'], '302 Found') !== false, 'Formatted XLSX HTTP import failed for ' . $fixture);
        if ($fixture === 'valid') {
            vessel_db_assert(
                $snapshot['row_status'] === 'OK' && $snapshot['license_no'] === '000123'
                && $snapshot['registry_id'] === '000456' && $snapshot['license_expiry_date'] === '2027-03-31'
                && $snapshot['length_m'] === '25.50' && $snapshot['width_m'] === '6.20'
                && $snapshot['gross_tonnage_gt'] === '150.75',
                'Annotated XLSX did not preserve identifiers, decimal values, or the Excel date cell.'
            );
            $formattedVesselId = (int)$snapshot['vessel_id'];
            $formattedMasterBefore = $test->query('SELECT * FROM vessel_master WHERE id=' . $formattedVesselId)->fetch(PDO::FETCH_ASSOC);
            $formattedLicensesBefore = $test->query('SELECT * FROM vessel_licenses WHERE vessel_id=' . $formattedVesselId . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
            $evidence = json_decode($snapshot['raw_payload_json'], true);
            vessel_db_assert(($evidence['xlsx_id'] ?? '') === '000007', 'Optional source ID text lost its leading zeros.');
        } else {
            vessel_db_assert(
                $snapshot['row_status'] === 'ERROR'
                && $count('vessel_master') === $vesselCountBeforeFormattedImport
                && $count('vessel_licenses') === $licenseCountBeforeFormattedImport
                && $test->query('SELECT * FROM vessel_master WHERE id=' . $formattedVesselId)->fetch(PDO::FETCH_ASSOC) === $formattedMasterBefore
                && $test->query('SELECT * FROM vessel_licenses WHERE vessel_id=' . $formattedVesselId . ' ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $formattedLicensesBefore,
                'Missing/invalid expiry or excess precision silently modified Vessel/License data: ' . $fixture
            );
            if (strpos($fixture, 'precision_') === 0) {
                $evidence = json_decode($snapshot['raw_payload_json'], true);
                $precisionField = ['precision_length'=>'length_m', 'precision_width'=>'width_m', 'precision_gt'=>'gross_tonnage_gt'][$fixture];
                vessel_db_assert((float)$evidence[$precisionField] === 25.501, 'Excess decimal precision was rounded in raw import evidence.');
            } else {
                $expectedError = $fixture === 'missing' ? 'LICENSE_EXPIRY_DATE_MISSING:' : 'LICENSE_EXPIRY_DATE_INVALID:';
                vessel_db_assert(strpos($snapshot['error_message'], $expectedError) === 0, 'Unexpected annotated workbook validation error.');
            }
        }
    }
    echo "PASS: XLSX with Legacy Notes imports; text identifiers preserve zeros, Excel dates parse, missing/invalid expiry and excess precision reject without changing history\n";
    $buddhistExpiry = $import([['', 'Expiry conversion test', '', 'EXPIRY-BE-LIC', '31/03/2569', 'MYANMAR', 'Carrier', 'EXPIRY-BE-REG', '30', '5', '100']]);
    vessel_db_assert($buddhistExpiry['row_status'] === 'OK' && $buddhistExpiry['license_expiry_date'] === '2026-03-31', 'Buddhist Era expiry was not converted in the import snapshot.');
    vessel_db_assert(
        $buddhistExpiry['license_no'] === 'EXPIRY-BE-LIC'
        && $buddhistExpiry['flag_country'] === 'MYANMAR'
        && $buddhistExpiry['vessel_type'] === 'Carrier'
        && $buddhistExpiry['registry_id'] === 'EXPIRY-BE-REG'
        && (float)$buddhistExpiry['length_m'] === 30.0
        && (float)$buddhistExpiry['width_m'] === 5.0
        && (float)$buddhistExpiry['gross_tonnage_gt'] === 100.0,
        'Moving expiry to Column K shifted another imported field.'
    );
    $legacyOrderResponse = $request('/vessel/import/process.php', 'liaison', [], vessel_db_xlsx([
        ['', 'Legacy header order test', '', 'EXPIRY-LEGACY-LIC', '2027-03-31', 'MYANMAR', 'Carrier', 'EXPIRY-LEGACY-REG', '31', '6', '101'],
    ], false));
    $legacyOrderSnapshot = $test->query('SELECT * FROM vessel_snapshot ORDER BY id DESC LIMIT 1')->fetch();
    vessel_db_assert(
        strpos($legacyOrderResponse['headers'], '302 Found') !== false
        && $legacyOrderSnapshot['row_status'] === 'OK'
        && $legacyOrderSnapshot['registry_id'] === 'EXPIRY-LEGACY-REG'
        && $legacyOrderSnapshot['license_expiry_date'] === '2027-03-31'
        && (float)$legacyOrderSnapshot['gross_tonnage_gt'] === 101.0,
        'Header mapping no longer accepts the former Column E expiry position.'
    );
    echo "PASS: expiry in Column K imports without shifting fields; header mapping still accepts former Column E order\n";
    $expiryLicense = $test->prepare('SELECT expiry_date FROM vessel_licenses WHERE vessel_id=? AND license_no=?');
    $expiryLicense->execute([(int) $buddhistExpiry['vessel_id'], 'EXPIRY-BE-LIC']);
    vessel_db_assert($expiryLicense->fetchColumn() === '2026-03-31', 'Converted expiry was not stored with the License.');
    $expiredImport = $import([['', 'Expired status test', '', 'EXPIRY-EXPIRED-LIC', '2025-03-31', 'MYANMAR', 'Carrier', 'EXPIRY-EXPIRED-REG', '30', '5', '100']]);
    $expiredVessel = $test->prepare('SELECT is_active FROM vessel_master WHERE id=?');
    $expiredVessel->execute([(int) $expiredImport['vessel_id']]);
    vessel_db_assert((int) $expiredVessel->fetchColumn() === 0, 'An expired License imported onto a new vessel did not deactivate it.');
    $autoStatusAudit = $test->prepare("SELECT description FROM audit_logs WHERE action='VESSEL_STATUS_AUTO_UPDATE' AND target_table='vessel_master' AND record_id=? ORDER BY id DESC LIMIT 1");
    $autoStatusAudit->execute([(int) $expiredImport['vessel_id']]);
    $autoStatusDescription = json_decode((string) $autoStatusAudit->fetchColumn(), true);
    vessel_db_assert(($autoStatusDescription['system_generated'] ?? false) === true && ($autoStatusDescription['trigger'] ?? '') === 'vessel_import' && ($autoStatusDescription['changes']['is_active']['old'] ?? null) === 1 && ($autoStatusDescription['changes']['is_active']['new'] ?? null) === 0, 'Import status transition audit did not identify the automatic change.');
    $serialExpiry = $import([['', 'Expiry serial test', '', 'EXPIRY-SERIAL-LIC', 45292, 'MYANMAR', 'Carrier', 'EXPIRY-SERIAL-REG', '30', '5', '100']]);
    vessel_db_assert($serialExpiry['row_status'] === 'OK' && $serialExpiry['license_expiry_date'] === '2024-01-01', 'Excel date serial was not converted.');
    $missingExpiry = $import([['', 'Missing expiry test', '', 'EXPIRY-MISSING-LIC', '', 'MYANMAR', 'Carrier', 'EXPIRY-MISSING-REG', '30', '5', '100']]);
    vessel_db_assert($missingExpiry['row_status'] === 'ERROR' && strpos($missingExpiry['error_message'], 'LICENSE_EXPIRY_DATE_MISSING:') === 0 && (int) $test->query("SELECT COUNT(*) FROM vessel_master WHERE registry_id='EXPIRY-MISSING-REG'")->fetchColumn() === 0, 'Missing expiry did not reject the row before merge.');
    $invalidExpiry = $import([['', 'Invalid expiry test', '', 'EXPIRY-INVALID-LIC', '31/02/2026', 'MYANMAR', 'Carrier', 'EXPIRY-INVALID-REG', '30', '5', '100']]);
    vessel_db_assert($invalidExpiry['row_status'] === 'ERROR' && strpos($invalidExpiry['error_message'], 'LICENSE_EXPIRY_DATE_INVALID:') === 0 && (int) $test->query("SELECT COUNT(*) FROM vessel_master WHERE registry_id='EXPIRY-INVALID-REG'")->fetchColumn() === 0, 'Invalid expiry did not reject the row before merge.');
    $existingMasterBeforeInvalidExpiry = $test->query('SELECT * FROM vessel_master WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    $existingLicensesBeforeInvalidExpiry = $test->query('SELECT * FROM vessel_licenses WHERE vessel_id=1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $invalidExistingExpiry = $import([['', 'Invalid expiry existing vessel', '', 'INVALID-EXISTING-LIC', '31/02/2026', 'MYANMAR', 'Carrier', 'SYN-REG', '30', '5', '100']]);
    vessel_db_assert(
        $invalidExistingExpiry['row_status'] === 'ERROR'
        && $invalidExistingExpiry['vessel_action'] === 'ERROR'
        && $test->query('SELECT * FROM vessel_master WHERE id=1')->fetch(PDO::FETCH_ASSOC) === $existingMasterBeforeInvalidExpiry
        && $test->query('SELECT * FROM vessel_licenses WHERE vessel_id=1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) === $existingLicensesBeforeInvalidExpiry,
        'Rejected expiry row partially modified an existing Vessel or License history.'
    );
    $existingVessel = $master();
    $existingExpiry = $import([['', '', '', 'SYN-LIC', '2027-05-06', '', '', $existingVessel['registry_id'], '', '', '']]);
    $expiryLicense->execute([(int) $existingVessel['id'], 'SYN-LIC']);
    vessel_db_assert($existingExpiry['license_action'] === 'EXISTING_UPDATED' && $existingExpiry['license_expiry_date'] === '2027-05-06' && $expiryLicense->fetchColumn() === '2027-05-06', 'Existing License expiry was not updated in place.');
    vessel_db_seed($test, 'vessel_master', ['license_no'=>'NULL-EXPIRY-MASTER','vessel_name'=>'Null expiry vessel','registry_id'=>'NULL-EXPIRY-REG','vessel_type'=>'Carrier','flag_country'=>'MYANMAR','is_active'=>1]);
    $nullExpiryVesselId = (int) $test->lastInsertId();
    vessel_db_seed($test, 'vessel_licenses', ['vessel_id'=>$nullExpiryVesselId,'license_no'=>'NULL-EXPIRY-LICENSE','source_system'=>'MYANMAR_REGISTRY','is_active'=>1]);
    $nullExpiryLicenseId = (int) $test->lastInsertId();
    $notificationCountBeforeNullExpiryCheck = $count('system_notifications');
    $auditCountBeforeNullExpiryCheck = (int) $test->query("SELECT COUNT(*) FROM audit_logs WHERE target_table='vessel_master' AND record_id={$nullExpiryVesselId} AND action='VESSEL_STATUS_AUTO_UPDATE'")->fetchColumn();
    $nullExpiryAccess = $request('/vessel/view.php?id=' . $nullExpiryVesselId, 'admin');
    vessel_db_assert(strpos($nullExpiryAccess['headers'], '200 OK') !== false, 'Vessel View access failed while reconciling missing expiry: ' . $nullExpiryAccess['headers'] . ' ' . (file_get_contents($sandbox . '/php_error.log') ?: ''));
    $nullExpiryMaster = $test->prepare('SELECT is_active FROM vessel_master WHERE id=?');
    $nullExpiryMaster->execute([$nullExpiryVesselId]);
    vessel_db_assert((int) $nullExpiryMaster->fetchColumn() === 0, 'A vessel with only unknown-expiry licenses was not deactivated.');
    vessel_db_assert((int) $test->query("SELECT COUNT(*) FROM vessel_dqf_flag WHERE vessel_id={$nullExpiryVesselId} AND dqf_code='DQF-007'")->fetchColumn() === 0, 'Missing License expiry must not create DQF-007.');
    $nullExpiryAudit = $test->prepare("SELECT description FROM audit_logs WHERE target_table='vessel_master' AND record_id=? AND action='VESSEL_STATUS_AUTO_UPDATE' ORDER BY id DESC LIMIT 1");
    $nullExpiryAudit->execute([$nullExpiryVesselId]);
    $nullExpiryAuditDescription = json_decode((string) $nullExpiryAudit->fetchColumn(), true);
    vessel_db_assert(($nullExpiryAuditDescription['system_generated'] ?? false) === true && ($nullExpiryAuditDescription['reason'] ?? '') === 'no_active_unexpired_license', 'Automatic status audit did not preserve system-generated reason.');
    $request('/vessel/view.php?id=' . $nullExpiryVesselId, 'admin');
    vessel_db_assert((int) $test->query("SELECT COUNT(*) FROM vessel_dqf_flag WHERE vessel_id={$nullExpiryVesselId} AND dqf_code='DQF-007'")->fetchColumn() === 0, 'Repeated access must not create DQF-007.');
    vessel_db_assert((int) $test->query("SELECT COUNT(*) FROM audit_logs WHERE target_table='vessel_master' AND record_id={$nullExpiryVesselId} AND action='VESSEL_STATUS_AUTO_UPDATE'")->fetchColumn() === $auditCountBeforeNullExpiryCheck + 1, 'Repeated access duplicated automatic status audit.');
    $test->prepare('UPDATE vessel_licenses SET expiry_date=? WHERE id=?')->execute([(new DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d'), $nullExpiryLicenseId]);
    $request('/vessel/view.php?id=' . $nullExpiryVesselId, 'admin');
    $nullExpiryMaster->execute([$nullExpiryVesselId]);
    vessel_db_assert((int) $nullExpiryMaster->fetchColumn() === 1, 'Providing a valid expiry failed to reactivate Vessel.');
    vessel_db_assert((int) $test->query("SELECT COUNT(*) FROM vessel_dqf_flag WHERE vessel_id={$nullExpiryVesselId} AND dqf_code='DQF-007'")->fetchColumn() === 0, 'Providing an expiry must not resolve or reopen DQF-007.');
    vessel_db_assert($count('system_notifications') === $notificationCountBeforeNullExpiryCheck, 'Automatic status reconciliation emitted an unconfigured notification.');
    echo "PASS: License expiry import, row validation, NULL-expiry rejection without DQF, automatic status and notification regression\n";
    foreach (['MYANMAR','MM','MMR',''] as $submittedFlag) {
        $current = $master();
        $snapshot = $import([['','Synthetic vessel',$current['owner_name'],'SYN-LIC',$submittedFlag,'Fishing','SYN-REG','35','6','120']]);
        vessel_db_assert($master() === $current && $snapshot['flag_country'] === 'MYANMAR' && json_decode($snapshot['raw_payload_json'], true)['flag_country'] === $submittedFlag, 'File flag changed existing master or destroyed raw evidence.');
        $newRegistry = 'FIXED-FLAG-REG-' . ($submittedFlag === '' ? 'EMPTY' : $submittedFlag);
        $snapshot = $import([['','Fixed flag new vessel','','FIXED-FLAG-LIC-' . $newRegistry,$submittedFlag,'Carrier',$newRegistry,'30','5','100']]);
        $statement = $test->prepare('SELECT flag_country FROM vessel_master WHERE id=?');
        $statement->execute([$snapshot['vessel_id']]);
        vessel_db_assert($snapshot['vessel_action'] === 'INSERTED' && $statement->fetchColumn() === 'MYANMAR' && $snapshot['flag_country'] === 'MYANMAR' && json_decode($snapshot['raw_payload_json'], true)['flag_country'] === $submittedFlag, 'New-file flag is not server-controlled.');
    }
    foreach (['THAILAND', 'MYANMAR1'] as $unsupportedFlag) {
        $vesselCountBefore = $count('vessel_master');
        $snapshot = $import([['', 'Rejected country ' . $unsupportedFlag, '', 'REJECT-' . $unsupportedFlag, $unsupportedFlag, 'Carrier', 'REJECT-REG-' . $unsupportedFlag, '30', '5', '100']]);
        vessel_db_assert($snapshot['row_status'] === 'ERROR' && strpos($snapshot['error_message'], 'COUNTRY_NOT_SUPPORTED:') === 0 && $count('vessel_master') === $vesselCountBefore, 'Non-Myanmar or unknown country import was not rejected.');
    }
    echo "PASS: Myanmar-only country validation and server-controlled flag with raw evidence preservation\n";
    $row = ['', '', '', 'SYN-LIC', '', '', 'SYN-REG', '', '', ''];
    $snapshot = $import([$row]);
    vessel_db_assert($snapshot['row_status'] === 'OK' && $snapshot['vessel_action'] === 'MATCHED' && $master()['gross_tonnage_gt'] === '120.00', 'Blank effective merge lost manual values.');
    $raw = json_decode($snapshot['raw_payload_json'], true);
    vessel_db_assert($raw['vessel_name'] === '' && $raw['length_m'] === '' && $snapshot['length_m'] === null, 'Raw snapshot was replaced with effective values.');
    $response = $request('/vessel/license_status.php', 'liaison', ['vessel_id'=>1,'license_id'=>$statusLicenseId,'is_active'=>'0']);
    vessel_db_assert(strpos($response['headers'], '302 Found') !== false, 'Unable to deactivate license before reimport.');
    $inactiveRepeat = $row;
    $inactiveRepeat[0] = 'inactive-license-repeat';
    $snapshot = $import([$inactiveRepeat]);
    vessel_db_assert($snapshot['license_action'] === 'EXISTING_UPDATED' && (int) $test->query("SELECT is_active FROM vessel_licenses WHERE vessel_id=1 AND license_no='SYN-LIC'")->fetchColumn() === 0, 'Import reactivated an existing inactive license.');
    $additionalLicense = $row;
    $additionalLicense[0] = 'additional-license';
    $additionalLicense[3] = 'ADDITIONAL-ACTIVE-LIC';
    $snapshot = $import([$additionalLicense]);
    vessel_db_assert($snapshot['license_action'] === 'INSERTED' && (int) $test->query("SELECT is_active FROM vessel_licenses WHERE vessel_id=1 AND license_no='ADDITIONAL-ACTIVE-LIC'")->fetchColumn() === 1 && (int) $test->query("SELECT is_active FROM vessel_licenses WHERE vessel_id=1 AND license_no='SYN-LIC'")->fetchColumn() === 0, 'New license changed another license status.');
    echo "PASS: reimport preserves inactive status; new license starts active without changing siblings\n";
    $row[2] = 'Excel owner';
    $row[9] = '150';
    $snapshot = $import([$row]);
    vessel_db_assert($snapshot['vessel_action'] === 'UPDATED' && $master()['owner_name'] === 'Excel owner' && $master()['gross_tonnage_gt'] === '150.00', 'Non-empty import did not overwrite manual edit.');
    $row[7] = '35';
    $snapshot = $import([$row]);
    vessel_db_assert($snapshot['vessel_action'] === 'MATCHED', 'Equivalent decimal caused UPDATE.');
    $row[9] = '0';
    $snapshot = $import([$row]);
    vessel_db_assert($snapshot['row_status'] === 'WARNING' && $master()['gross_tonnage_gt'] === '0.00', 'GT zero was treated as empty.');
    $saved = $master();
    $row[7] = '0';
    $snapshot = $import([$row]);
    vessel_db_assert($snapshot['row_status'] === 'ERROR' && $snapshot['error_message'] === 'DQF-003: length_m' && $master() === $saved, 'Invalid effective length changed master.');
    foreach (['invalid', '100000000', '1.234', '-1'] as $invalid) {
        $row[7] = $invalid;
        $snapshot = $import([$row]);
        vessel_db_assert($snapshot['row_status'] === 'ERROR' && $master() === $saved && json_decode($snapshot['raw_payload_json'], true)['length_m'] === $invalid, 'Invalid raw numeric value was lost or merged.');
    }
    $snapshot = $import([['', 'New incomplete', '', 'NEW-INCOMPLETE', 'MYANMAR', 'Carrier', 'NEW-REG', '', '', '']]);
    vessel_db_assert($snapshot['row_status'] === 'ERROR', 'New vessel bypassed required dimensions.');
    $snapshot = $import([['', 'New valid', '', 'NEW-VALID', 'MYANMAR', '', 'NEW-VALID-REG', '40', '8', '200']]);
    vessel_db_assert($snapshot['vessel_action'] === 'INSERTED', 'Valid new vessel failed.');
    $snapshot = $import([['', 'Synthetic vessel', 'Name match owner', 'SYN-LIC', 'MYANMAR', 'Fishing', '', '35', '6', '100']]);
    vessel_db_assert($snapshot['row_status'] === 'ERROR' && strpos($snapshot['error_message'], 'REGISTRY_ID_MISSING:') === 0 && $master()['registry_id'] === 'SYN-REG', 'Import without registry identity was matched by name.');
    $snapshot = $import([['', 'Unmatched', '', 'SYN-LIC', 'MYANMAR', 'Carrier', 'UNMATCHED', '30', '5', '100']]);
    vessel_db_assert($snapshot['conflict_type'] === 'LICENSE_MASTER_CONFLICT', 'License conflict changed.');
    vessel_db_seed($test, 'vessel_master', ['license_no'=>'DUP-REG-LIC','vessel_name'=>'Duplicate registry','registry_id'=>'SYN-REG','vessel_type'=>'Carrier','flag_country'=>'MYANMAR']);
    $snapshot = $import([['', 'Conflict', '', 'CONFLICT-LIC', 'MYANMAR', 'Carrier', 'SYN-REG', '30', '5', '100']]);
    vessel_db_assert($snapshot['conflict_type'] === 'REGISTRY_CONFLICT', 'Registry conflict changed.');
    vessel_db_seed($test, 'vessel_master', ['license_no'=>'DUP-NAME-LIC','vessel_name'=>'Synthetic vessel','registry_id'=>'DUP-NAME-REG','vessel_type'=>'Carrier','flag_country'=>'MYANMAR']);
    $snapshot = $import([['', 'Synthetic vessel', '', 'NEW-NAME-LIC', 'MYANMAR', 'Carrier', '', '30', '5', '100']]);
    vessel_db_assert($snapshot['row_status'] === 'ERROR' && strpos($snapshot['error_message'], 'REGISTRY_ID_MISSING:') === 0 && $snapshot['vessel_id'] === null, 'Name-only import was not rejected under register_id identity.');
    require_once $root . '/tests/vessel_import_whitespace_validation.php';
    run_vessel_import_whitespace_validation($test, $import, $request);

    $seedMatchingVessel = static function (string $license, string $name, string $registry, ?string $flag, string $sourceSystem) use ($test): int {
        vessel_db_seed($test, 'vessel_master', ['license_no'=>$license,'vessel_name'=>$name,'registry_id'=>$registry,'vessel_type'=>'Carrier','flag_country'=>$flag,'source_system'=>$sourceSystem,'length_m'=>'30','width_m'=>'5','gross_tonnage_gt'=>'100']);
        return (int) $test->lastInsertId();
    };
    $countryState = static function (int $vesselId) use ($test): string {
        $state = [];
        foreach (['vessel_master'=>'id', 'vessel_licenses'=>'vessel_id', 'vessel_dqf_flag'=>'vessel_id'] as $table=>$key) {
            $statement = $test->prepare('SELECT * FROM `' . $table . '` WHERE `' . $key . '`=? ORDER BY id');
            $statement->execute([$vesselId]);
            $state[$table] = $statement->fetchAll();
        }
        return hash('sha256', serialize($state));
    };
    $foreignOnly = $seedMatchingVessel('FOREIGN-ONLY-LIC', 'Foreign only', 'CROSS-REG', 'THAILAND', 'OTHER_REGISTRY');
    $foreignBefore = $countryState($foreignOnly);
    $masterCount = $count('vessel_master');
    $licenseCount = $count('vessel_licenses');
    $snapshot = $import([['', 'Foreign only', '', 'NEW-CROSS-LIC', 'MYANMAR', 'Carrier', 'CROSS-REG', '40', '8', '200']]);
    vessel_db_assert($snapshot['vessel_id'] === null && $snapshot['vessel_action'] === 'CONFLICT' && $snapshot['conflict_type'] === 'REGISTRY_CONFLICT' && $snapshot['license_action'] === 'NOT_PROCESSED' && strpos($snapshot['error_message'], 'outside MYANMAR') !== false, 'Foreign registry was not held.');
    vessel_db_assert($count('vessel_master') === $masterCount && $count('vessel_licenses') === $licenseCount && $countryState($foreignOnly) === $foreignBefore, 'Foreign-only registry caused insert/update.');
    $unknownCountry = $seedMatchingVessel('UNKNOWN-FLAG-LIC', 'Unknown country', 'UNKNOWN-FLAG-REG', null, 'OTHER_REGISTRY');
    $unknownBefore = $countryState($unknownCountry);
    $snapshot = $import([['', 'Unknown country', '', 'NEW-UNKNOWN-LIC', 'MYANMAR', 'Carrier', 'UNKNOWN-FLAG-REG', '30', '5', '100']]);
    vessel_db_assert($snapshot['conflict_type'] === 'REGISTRY_CONFLICT' && $snapshot['vessel_id'] === null && $countryState($unknownCountry) === $unknownBefore, 'Unknown flag was incorrectly treated as Myanmar.');

    $foreignDuplicate = $seedMatchingVessel('FOREIGN-DUP-LIC', 'Foreign registry duplicate', 'MIXED-REG', 'THAILAND', 'OTHER_REGISTRY');
    $myanmarMatch = $seedMatchingVessel('MM-MIXED-LIC', 'Myanmar registry match', 'MIXED-REG', 'MYANMAR', 'MYANMAR_REGISTRY');
    $foreignBefore = $countryState($foreignDuplicate);
    $myanmarBefore = $countryState($myanmarMatch);
    $snapshot = $import([['', 'Myanmar registry match', 'Updated Myanmar owner', 'MM-NEW-LIC', 'MYANMAR', 'Carrier', 'MIXED-REG', '30', '5', '110']]);
    vessel_db_assert($snapshot['vessel_id'] === null && $snapshot['vessel_action'] === 'CONFLICT' && $snapshot['conflict_type'] === 'REGISTRY_CONFLICT' && $countryState($foreignDuplicate) === $foreignBefore && $countryState($myanmarMatch) === $myanmarBefore, 'Mixed-country registry was not held as an unsupported conflict.');
    $myanmarOnly = $seedMatchingVessel('MM-ONLY-LIC', 'Myanmar only registry', 'MM-ONLY-REG', 'MYANMAR', 'MYANMAR_REGISTRY');
    $vesselCountBeforeLicenseChange = $count('vessel_master');
    $snapshot = $import([['', 'Myanmar only registry', '', 'MM-NEW-LIC', 'MYANMAR', 'Carrier', 'MM-ONLY-REG', '30', '5', '110']]);
    vessel_db_assert((int) $snapshot['vessel_id'] === $myanmarOnly && $snapshot['vessel_action'] === 'UPDATED' && $snapshot['license_action'] === 'INSERTED' && $count('vessel_master') === $vesselCountBeforeLicenseChange, 'New License for an existing registry created a duplicate vessel.');
    $snapshot = $import([['repeat-license-import', 'Myanmar only registry', '', 'MM-NEW-LIC', 'MYANMAR', 'Carrier', 'MM-ONLY-REG', '30', '5', '110']]);
    $matchingLicenseState = $test->prepare('SELECT id,vessel_id,license_no,expiry_date FROM vessel_licenses WHERE license_no=?');
    $matchingLicenseState->execute(['MM-NEW-LIC']);
    vessel_db_assert((int) $snapshot['vessel_id'] === $myanmarOnly && $snapshot['vessel_action'] === 'MATCHED' && $snapshot['license_action'] === 'EXISTING_UPDATED', 'Existing Myanmar license update changed: ' . json_encode(['vessel_id'=>$snapshot['vessel_id'],'expected_vessel_id'=>$myanmarOnly,'vessel_action'=>$snapshot['vessel_action'],'license_action'=>$snapshot['license_action'],'row_status'=>$snapshot['row_status'],'conflict_type'=>$snapshot['conflict_type'],'error_message'=>$snapshot['error_message'],'license_rows'=>$matchingLicenseState->fetchAll(PDO::FETCH_ASSOC)]));
    $seedMatchingVessel('MM-DUP2-LIC', 'Second Myanmar duplicate', 'MM-ONLY-REG', 'MYANMAR', 'MYANMAR_REGISTRY');
    $snapshot = $import([['', 'Myanmar only registry', '', 'MM-DUP-CONFLICT', 'MYANMAR', 'Carrier', 'MM-ONLY-REG', '30', '5', '110']]);
    vessel_db_assert($snapshot['vessel_id'] === null && $snapshot['conflict_type'] === 'REGISTRY_CONFLICT' && $countryState($foreignDuplicate) === $foreignBefore, 'Duplicate Myanmar registry did not conflict.');

    $foreignName = $seedMatchingVessel('FOREIGN-NAME-LIC', 'Shared country name', 'FOREIGN-NAME-REG', 'THAILAND', 'OTHER_REGISTRY');
    $myanmarName = $seedMatchingVessel('MM-NAME-LIC', 'Shared country name', 'MM-NAME-REG', 'MYANMAR', 'MYANMAR_REGISTRY');
    $foreignBefore = $countryState($foreignName);
    $snapshot = $import([['', 'Shared country name', 'Name changed owner', 'MM-NAME-NEW-LIC', 'MYANMAR', 'Carrier', '', '30', '5', '100']]);
    vessel_db_assert($snapshot['row_status'] === 'ERROR' && strpos($snapshot['error_message'], 'REGISTRY_ID_MISSING:') === 0 && $countryState($foreignName) === $foreignBefore, 'Name-only matching crossed the Myanmar registry identity boundary.');
    $snapshot = $import([['', 'Shared country name', '', 'MM-NO-FALLBACK-LIC', 'MYANMAR', 'Carrier', 'BRAND-NEW-REG', '30', '5', '100']]);
    vessel_db_assert($snapshot['vessel_action'] === 'INSERTED' && (int) $snapshot['vessel_id'] !== $myanmarName, 'Non-empty unmatched registry incorrectly fell back to name.');
    $foreignNameOnly = $seedMatchingVessel('FOREIGN-NAME-ONLY-LIC', 'Foreign name only', 'FOREIGN-NAME-ONLY-REG', 'THAILAND', 'OTHER_REGISTRY');
    $foreignBefore = $countryState($foreignNameOnly);
    $snapshot = $import([['', 'Foreign name only', '', 'MYANMAR-NAME-ONLY-LIC', 'MYANMAR', 'Carrier', '', '30', '5', '100']]);
    vessel_db_assert($snapshot['row_status'] === 'ERROR' && strpos($snapshot['error_message'], 'REGISTRY_ID_MISSING:') === 0 && $countryState($foreignNameOnly) === $foreignBefore, 'Foreign-only name was resolved as Myanmar.');

    vessel_db_seed($test, 'vessel_master', ['id'=>937,'license_no'=>'Not available14','vessel_name'=>'Synthetic Batch 33 vessel','registry_id'=>'SYN-B33-REG','owner_name'=>'Synthetic owner','vessel_type'=>'Cargo','flag_country'=>'MYANMAR','source_system'=>'MYANMAR_REGISTRY','length_m'=>'24.31','width_m'=>'7.28','gross_tonnage_gt'=>'102']);
    vessel_db_seed($test, 'vessel_licenses', ['vessel_id'=>937,'license_no'=>'Not available14','source_system'=>'MYANMAR_REGISTRY','is_active'=>1]);
    $snapshot = $import([['1','Synthetic Batch 33 vessel','Synthetic owner','SYN-B33-NEW-LIC','MYANMAR','Cargo','SYN-B33-REG','24.31','7.28','202']]);
    $batch33Master = $test->query('SELECT license_no,gross_tonnage_gt FROM vessel_master WHERE id=937')->fetch();
    $batch33OldLicenseCount = (int) $test->query("SELECT COUNT(*) FROM vessel_licenses WHERE vessel_id=937 AND license_no='Not available14'")->fetchColumn();
    vessel_db_assert((int) $snapshot['vessel_id'] === 937 && $snapshot['vessel_action'] === 'UPDATED' && $snapshot['license_action'] === 'INSERTED' && $batch33Master['license_no'] === 'SYN-B33-NEW-LIC' && $batch33OldLicenseCount === 1 && $batch33Master['gross_tonnage_gt'] === '202.00', 'New License did not update latest Master License while preserving the historical License.');
    $test->exec("UPDATE vessel_licenses SET is_active=0 WHERE vessel_id=937 AND license_no='Not available14'");
    vessel_db_seed($test, 'vessel_licenses', ['vessel_id'=>937,'license_no'=>'SECOND-ACTIVE-EDIT','source_system'=>'MYANMAR_REGISTRY','is_active'=>1]);
    $response = $request('/vessel/edit.php?id=937', 'liaison');
    $editDocument = new DOMDocument();
    @$editDocument->loadHTML('<?xml encoding="UTF-8">' . $response['body']);
    $displayedLicenses = [];
    foreach ((new DOMXPath($editDocument))->query('//*[@id="vessel_licenses_display"]/span') as $item) { $displayedLicenses[] = $item->textContent; }
    vessel_db_assert($displayedLicenses === ['SYN-B33-NEW-LIC','SECOND-ACTIVE-EDIT'], 'Edit 937 active-only display is incorrect.');
    $licenseRowsBeforeEdit = $test->query('SELECT * FROM vessel_licenses ORDER BY id')->fetchAll();
    $response = $request('/vessel/edit.php?id=937', 'liaison', ['owner_name'=>'Updated synthetic owner','license_no'=>'FORGED-LICENSE']);
    $saved937 = $test->query('SELECT owner_name,license_no FROM vessel_master WHERE id=937')->fetch();
    vessel_db_assert(strpos($response['headers'], '302 Found') !== false && $saved937['owner_name'] === 'Updated synthetic owner' && $saved937['license_no'] === 'SYN-B33-NEW-LIC' && $test->query('SELECT * FROM vessel_licenses ORDER BY id')->fetchAll() === $licenseRowsBeforeEdit, 'Saving another field changed master/child licenses.');
    echo "PASS: Edit 937 shows multiple active licenses only and saving other fields preserves master/child License data\n";
    echo "PASS: Myanmar-only registry identity, foreign/unknown/mixed-country registry HOLD, unchanged vessel fingerprints, license insert/update and synthetic Batch 33\n";

    require_once $root . '/private/helpers/vessel_data.php';
    $processSource = file_get_contents($root . '/public/vessel/import/process.php');
    $functionStart = strpos($processSource, 'function vessel_merge_batch_to_master(');
    $functionEnd = strpos($processSource, "\nif (\$_SERVER['REQUEST_METHOD'] !== 'POST')", $functionStart);
    vessel_db_assert($functionStart !== false && $functionEnd !== false, 'Unable to isolate merge function for Myanmar-only scope regression.');
    eval(substr($processSource, $functionStart, $functionEnd - $functionStart));
    foreach ([['OTHER_REGISTRY', 'VESSEL_REGISTRY'], ['MYANMAR_REGISTRY', 'SYNTHETIC_OTHER_TYPE']] as $scope) {
        $scopeVessel = $seedMatchingVessel('SCOPE-LIC-' . $scope[0], 'Scope regression ' . $scope[0], 'SCOPE-REG-' . $scope[0], 'THAILAND', $scope[0]);
        vessel_db_seed($test, 'etl_import_batches', ['source_system'=>$scope[0],'source_country_id'=>1,'data_type'=>$scope[1],'source_file_name'=>'synthetic-scope.xlsx','source_file_hash'=>hash('sha256',implode(':',$scope)),'status'=>'PENDING']);
        $scopeBatch = (int) $test->lastInsertId();
        vessel_db_seed($test, 'vessel_snapshot', ['batch_id'=>$scopeBatch,'row_no'=>1,'registry_id'=>'SCOPE-REG-' . $scope[0],'vessel_name'=>'Scope regression ' . $scope[0],'license_no'=>'SCOPE-NEW-LIC-' . $scope[0],'owner_name'=>'Scope owner','vessel_type'=>'Carrier','flag_country'=>'THAILAND','length_m'=>'30','width_m'=>'5','gross_tonnage_gt'=>'120','row_status'=>'OK']);
        $test->beginTransaction();
        $scopeResult = vessel_merge_batch_to_master($test, $scopeBatch);
        $test->commit();
        $scopeSnapshot = $test->query('SELECT vessel_id FROM vessel_snapshot WHERE batch_id=' . $scopeBatch)->fetchColumn();
        vessel_db_assert($scopeSnapshot === false || $scopeSnapshot === null, 'A non-Myanmar vessel was accepted by the import merge.');
        vessel_db_assert($scopeResult['vessel_updated'] === 0 && $scopeResult['vessel_inserted'] === 0, 'A non-Myanmar batch updated or inserted a vessel.');
    }
    echo "PASS: Myanmar-only country scope applies regardless of batch source metadata\n";
    echo "PASS: actual XLSX HTTP imports: effective validation, raw snapshots, non-empty overwrite, manual overwrite, decimal equality, zero, new vessels and existing matching/conflicts\n";
    $batchCount = $count('etl_import_batches');
    $duplicate = vessel_db_xlsx([['', 'Duplicate file', '', 'DUP-FILE', 'MYANMAR', 'Carrier', 'DUP-FILE-REG', '30', '5', '100']]);
    $request('/vessel/import/process.php', 'liaison', [], $duplicate);
    $request('/vessel/import/process.php', 'liaison', [], $duplicate);
    vessel_db_assert($count('etl_import_batches') === $batchCount + 1, 'Duplicate file created another batch.');
    $request('/vessel/import/process.php', 'liaison', [], vessel_db_xlsx([]));
    $request('/vessel/import/process.php', 'liaison', [], vessel_db_xlsx([['', 'No CSRF', '', 'NO-CSRF', 'MYANMAR', 'Carrier', 'NO-CSRF-REG', '30', '5', '100']]), false);
    $test->exec("CREATE TRIGGER test_import_failure BEFORE INSERT ON vessel_master FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic import failure'");
    $request('/vessel/import/process.php', 'liaison', [], vessel_db_xlsx([['', 'Fail import', '', 'FAIL-LIC', 'MYANMAR', 'Carrier', 'FAIL-REG', '30', '5', '100']]));
    $test->exec('DROP TRIGGER test_import_failure');
    foreach (['VESSEL_IMPORT_COMPLETED','VESSEL_IMPORT_REJECTED','VESSEL_IMPORT_FAILED'] as $eventCode) {
        $statement = $test->prepare('SELECT COUNT(*) FROM system_notifications WHERE event_code=?');
        $statement->execute([$eventCode]);
        vessel_db_assert((int) $statement->fetchColumn() > 0, 'Import event missing: ' . $eventCode);
    }
    vessel_db_assert($eventFingerprint === serialize($test->query('SELECT * FROM system_notification_events ORDER BY id')->fetchAll()) . serialize($test->query('SELECT * FROM system_notification_event_roles ORDER BY id')->fetchAll()), 'Event Matrix changed.');
    $notification = $test->query("SELECT id FROM system_notifications WHERE event_code='VESSEL_IMPORT_COMPLETED' ORDER BY id LIMIT 1")->fetchColumn();
    $recipients = $test->query('SELECT u.role FROM system_notification_reads r JOIN users u ON u.id=r.user_id WHERE r.system_notification_id=' . (int) $notification . ' ORDER BY u.role')->fetchAll(PDO::FETCH_COLUMN);
    sort($recipients, SORT_STRING);
    vessel_db_assert($recipients === ['admin','liaison','neighboring','superuser'], 'Import recipients changed.');
    echo "PASS: duplicate/no-data/CSRF/failure regression; existing completed/rejected/failed notifications and recipients; Event Matrix unchanged\n";
    if (!defined('STORAGE_PATH')) { define('STORAGE_PATH', $sandbox . '/dcm_documents'); }
    require_once $root . '/tests/data_correction_attachment_validation.php';
    run_data_correction_attachment_validation($test,$address,$sandbox . '/dcm_documents');
    require_once $root . '/tests/data_correction_category_validation.php';
    run_data_correction_category_validation($test,$address,$sandbox . '/dcm_documents');
    require_once $root . '/tests/data_correction_recipient_validation.php';
    run_data_correction_recipient_validation($test,$address,$sandbox . '/dcm_documents');
    require_once $root . '/tests/data_correction_reply_attachment_validation.php';
    run_data_correction_reply_attachment_validation($test,$address,$sandbox . '/dcm_documents');
    require_once $root . '/tests/vessel_attachment_validation.php';
    $attachmentStorage = $sandbox . '/documents/attachments/vessels';
    if (!is_dir($attachmentStorage)) { mkdir($attachmentStorage, 0777, true); }
    run_vessel_attachment_validation($test,$address,$attachmentStorage,$request);
    echo "PASS: isolated database only; synthetic fixtures; no production Import/Update\n";
} finally {
    if ($test instanceof PDO && $test->inTransaction()) { $test->rollBack(); }
    if (is_resource($server)) {
        proc_terminate($server);
        foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
        proc_close($server);
    }
    if ($created) { $admin->exec('DROP DATABASE `' . $testName . '`'); }
    foreach (['URANS_VESSEL_TEST_DB','URANS_VESSEL_TEST_HOST','URANS_VESSEL_TEST_USER','URANS_VESSEL_TEST_PASS','URANS_VESSEL_ATTACHMENTS_ENABLED','URANS_VESSEL_ATTACHMENT_ROOT','URANS_DATA_CORRECTION_ATTACHMENTS_ENABLED','URANS_DATA_CORRECTION_ATTACHMENT_ROOT'] as $key) { putenv($key); }
    if (is_dir($sandbox)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandbox, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) { $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname()); }
        rmdir($sandbox);
    }
}