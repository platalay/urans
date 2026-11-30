<?php
declare(strict_types=1);

if (($argv[1] ?? '') === '--worker') {
    define('APP_ENV', 'development');
    require_once dirname(__DIR__) . '/private/helpers/ref_port_license.php';

    class ImportFixtureDatabase extends PDO
    {
        public function __construct(string $path)
        {
            parent::__construct('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        }

        public function exec(string $statement): int|false
        {
            if ($statement === 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') {
                return 0;
            }
            return parent::exec($statement);
        }

        public function prepare(string $query, array $options = []): PDOStatement|false
        {
            $query = preg_replace('/\s+FOR UPDATE\s*$/', '', $query);
            return parent::prepare(str_replace('NOW()', 'CURRENT_TIMESTAMP', $query), $options);
        }
    }

    class Database
    {
        public static PDO $connection;
        public static function connect(): PDO { return self::$connection; }
    }

    class PortAuditPortRepository
    {
        public const PORT_MASTER_PROVINCE_ID = 53;
        public static function connect(): self { return new self(); }
        public function findById(int|string $id): ?array
        {
            if ((string) $id !== '9001') {
                return null;
            }
            $case = $GLOBALS['case'];
            return [
                'id' => '9001', 'name' => 'Source port', 'license_no' => 'fixture-license',
                'province_id' => $case === 'outside' ? 54 : 53,
                'usedat' => $case === 'disabled' ? 'not using' : 'using',
            ];
        }
        public function findForImportById(int|string $id): ?array
        {
            $source = $this->findById($id);
            return $source === null ? null : $source + [
                'province_name' => 'Ranong', 'district_name' => 'Source district',
                'pipo_center_name' => 'Source center', 'port_type_name' => 'Source type',
            ];
        }
        public function getPortMasterRows(): array
        {
            return [$this->findForImportById('9001')];
        }
    }

    class ElicensePortRepository
    {
        public static function connect(): self
        {
            if (in_array($GLOBALS['case'], ['prefill_unavailable', 'save_unavailable'], true)) {
                throw new RuntimeException('Simulated e-License failure');
            }
            return new self();
        }

        public function findForImportByLicenseNo(string $license): array
        {
            if ($license !== 'fixture-license') {
                throw new RuntimeException('Unexpected source license');
            }
            $case = $GLOBALS['case'];
            if (in_array($case, ['prefill_missing', 'save_missing'], true)) {
                return [];
            }
            $row = [
                'license_no' => $license,
                'province_name' => $case === 'prefill_conflict' ? 'Other province' : 'Ranong',
                'district_name' => $case === 'prefill_conflict' ? 'Other district' : 'Source district',
                'subdistrict_name' => $case === 'prefill_incomplete' ? null : 'e-License subdistrict',
                'port_moo' => '5',
                'port_zip' => '85000',
            ];
            return in_array($case, ['prefill_duplicate', 'save_duplicate'], true) ? [$row, $row] : [$row];
        }
    }

    class Audit
    {
        public static function log($action, $table, $id, $description): bool
        {
            if ($GLOBALS['case'] === 'audit_failure') {
                throw new RuntimeException('Simulated audit failure');
            }
            $stmt = Database::connect()->prepare('INSERT INTO audit_fixture (record_id) VALUES (?)');
            return $stmt->execute([$id]);
        }
    }

    class NotificationService
    {
        public static function dispatch($event, $context): void
        {
            if ($GLOBALS['case'] === 'notification_failure') {
                throw new RuntimeException('Simulated notification failure');
            }
        }
    }

    function t($group, $key): string
    {
        static $translations = null;
        if ($translations === null) {
            $translations = require dirname(__DIR__) . '/private/lang/en/ref_port.php';
        }
        return $group === 'ref_port' ? ($translations[$key] ?? $key) : $key;
    }
    function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
    function is_post_request(): bool { return true; }
    function csrf_verify(): bool { return true; }

    $case = $argv[2];
    Database::$connection = new ImportFixtureDatabase($argv[3]);
    $session = new class {
        public string $role = 'admin';
        public function is_logged_in(): bool { return true; }
        public function get_user_id(): int { return 7; }
    };
    $session->role = $argv[4] ?? 'admin';
    if ($case === 'superuser') {
        $session->role = 'superuser';
    }
    $_POST = [
        'action' => strpos($case, 'prefill') === 0 ? 'fetch_source' : 'create_from_source',
        'source_id' => '9001',
        'port_name_th' => $case === 'missing_name' ? '' : 'Edited port name',
        'license_no' => $case === 'changed_license' ? 'different-license' : 'fixture-license',
        'province' => 'Edited province',
        'district' => 'Edited district',
        'pipo_center' => 'Edited center',
        'port_activity_type' => 'Edited type',
        'operator_name' => 'Test operator',
        'id' => 1,
    ];
    if (isset($argv[5]) && $argv[5] !== '') {
        $_POST['action'] = $argv[5];
    }
    if ($case === 'table' || $case === 'table_filtered') {
        $_POST = ['draw' => 1, 'length' => 10, 'search' => ['value' => $case === 'table_filtered' ? 'no matching port' : '']];
        $path = dirname(__DIR__) . '/public/ref_port/datatables.php';
        $marker = 'function ref_port_datatable_respond(';
    } else {
        $path = dirname(__DIR__) . '/public/ref_port/process.php';
        $marker = 'function ref_port_respond(';
    }
    $code = file_get_contents($path);
    $start = strpos($code, $marker);
    if ($start === false) {
        throw new RuntimeException('Unable to locate endpoint implementation.');
    }
    eval(substr($code, $start));
    exit;
}

function import_test_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

function import_test_request(string $case, string $path, string $role = 'admin', string $action = ''): array
{
    $pipes = [];
    $process = proc_open([PHP_BINARY, __FILE__, '--worker', $case, $path, $role, $action], [
        0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
    ], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start endpoint fixture.');
    }
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) {
        throw new RuntimeException('Endpoint fixture failed: ' . $errors);
    }
    return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
}

require_once dirname(__DIR__) . '/private/helpers/ref_port_license.php';
$summary = ref_port_match_summary(
    [['license_no' => ' MATCH '], ['license_no' => 'match'], ['license_no' => 'pipo-only'], ['license_no' => '']],
    [['license_no' => 'match', 'is_active' => 0], ['license_no' => 'urans-only', 'is_active' => 1], ['license_no' => null]]
);
import_test_check($summary === [
    'pipo_total' => 4, 'urans_total' => 3, 'pipo_unmatched' => 1, 'urans_unmatched' => 1,
    'pipo_no_license' => 1, 'urans_no_license' => 1,
], 'summary counts rows across statuses, matches normalized licenses, and separates missing licenses');

$path = tempnam(sys_get_temp_dir(), 'urans_port_fixture_');
if ($path === false) {
    throw new RuntimeException('Unable to create fixture database.');
}
try {
    $db = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('CREATE TABLE ref_port (
        id INTEGER PRIMARY KEY AUTOINCREMENT, port_name_th TEXT NOT NULL, port_name_en TEXT,
        license_no TEXT, pipo_center TEXT, operator_name TEXT, phone_number TEXT, address_no TEXT,
        village_no TEXT, subdistrict TEXT, district TEXT, province TEXT, postal_code TEXT,
        port_activity_type TEXT, is_active INTEGER NOT NULL, created_at TEXT, updated_at TEXT
    )');
    $db->exec('CREATE TABLE audit_fixture (record_id INTEGER)');

    foreach (['superuser', 'inspector', 'liaison', 'neighboring', 'international', 'executive'] as $role) {
        $table_result = import_test_request('table', $path, $role);
        import_test_check(($table_result['error'] ?? '') === 'unauthorized' && $table_result['data'] === [],
            $role . ' cannot access comparison data');
        foreach (['fetch', 'fetch_source', 'create_from_source', 'update', 'deactivate', 'reactivate'] as $action) {
            $result = import_test_request('role_check', $path, $role, $action);
            import_test_check(!$result['success'] && $result['message'] === 'unauthorized',
                $role . ' cannot call ' . $action . ' directly');
        }
    }
    import_test_check((int) $db->query('SELECT COUNT(*) FROM ref_port')->fetchColumn() === 0,
        'denied role requests do not create port records');

    $prefill = import_test_request('prefill', $path);
    import_test_check($prefill['success'] && $prefill['data']['port_name_th'] === 'Source port'
        && $prefill['data']['province'] === 'Ranong' && $prefill['data']['district'] === 'Source district'
        && $prefill['data']['subdistrict'] === 'e-License subdistrict'
        && $prefill['data']['village_no'] === '5' && $prefill['data']['postal_code'] === '85000'
        && !array_key_exists('address_no', $prefill['data']) && $prefill['warnings'] === []
        && $prefill['data']['pipo_center'] === 'Source center' && $prefill['data']['port_activity_type'] === 'Source type',
        'PIPO and e-License fields are returned without guessing the house number');
    $conflict = import_test_request('prefill_conflict', $path);
    import_test_check($conflict['success'] && $conflict['data']['province'] === 'Other province'
        && $conflict['data']['district'] === 'Other district' && count($conflict['warnings']) === 1,
        'location conflict uses e-License and warns the administrator');
    $incomplete = import_test_request('prefill_incomplete', $path);
    import_test_check($incomplete['success'] && $incomplete['data']['subdistrict'] === null
        && count($incomplete['warnings']) === 1, 'incomplete geographic data is not guessed and is reported');
    foreach (['prefill_missing', 'prefill_duplicate', 'prefill_unavailable'] as $case) {
        $result = import_test_request($case, $path);
        import_test_check(!$result['success'] && !empty($result['message']), $case . ' blocks the form with an error');
    }
    $table = import_test_request('table', $path);
    $filtered_table = import_test_request('table_filtered', $path);
    import_test_check($table['summary']['pipo_total'] === 1 && $table['summary']['urans_total'] === 0
        && $table['summary']['pipo_unmatched'] === 1 && $filtered_table['recordsFiltered'] === 0
        && $filtered_table['summary'] === $table['summary'], 'summary is included and independent of table filters');
    $before = $table['data'][0];
    import_test_check($before['presence'] === 'Not present' && strpos($before['actions'], 'js-add-source-port') !== false, 'unmatched source displays add button');
    foreach (['superuser', 'outside', 'disabled', 'changed_license', 'missing_name', 'save_missing', 'save_duplicate', 'save_unavailable', 'audit_failure', 'notification_failure'] as $case) {
        $result = import_test_request($case, $path);
        import_test_check(!$result['success']
            && (int) $db->query('SELECT COUNT(*) FROM ref_port')->fetchColumn() === 0
            && (int) $db->query('SELECT COUNT(*) FROM audit_fixture')->fetchColumn() === 0,
            $case . ' leaves no port or audit record');
    }
    $created = import_test_request('create', $path);
    $row = $db->query('SELECT * FROM ref_port')->fetch(PDO::FETCH_ASSOC);
    import_test_check($created['success'] && (int) $created['id'] === (int) $row['id']
        && (int) $row['id'] !== 9001 && $row['license_no'] === 'fixture-license', 'insert uses the reference auto-increment ID');
    import_test_check($row['port_name_th'] === 'Edited port name' && $row['province'] === 'Edited province'
        && $row['district'] === 'Edited district' && $row['pipo_center'] === 'Edited center'
        && $row['port_activity_type'] === 'Edited type' && $row['operator_name'] === 'Test operator', 'edited form values are saved');
    import_test_check((int) $db->query('SELECT record_id FROM audit_fixture')->fetchColumn() === (int) $row['id'], 'audit uses the reference ID');
    $table = import_test_request('table', $path);
    import_test_check($table['summary']['urans_total'] === 1 && $table['summary']['pipo_unmatched'] === 0
        && $table['summary']['urans_unmatched'] === 0, 'summary refreshes after a matching port is added');
    $after = $table['data'][0];
    import_test_check($after['presence'] === 'Present' && strpos($after['actions'], 'js-add-source-port') === false, 'table reflects the new record and hides add button');
    import_test_check(trim(strip_tags($after['actions'])) === ''
        && strpos($after['actions'], 'data-id="' . $created['id'] . '"') !== false
        && strpos($after['actions'], 'js-open-view-port-modal') !== false
        && strpos($after['actions'], 'js-toggle-port-status') !== false,
        'action icons hide the reference ID while retaining their target');
    $duplicate = import_test_request('create', $path);
    import_test_check(!$duplicate['success'] && (int) $db->query('SELECT COUNT(*) FROM ref_port')->fetchColumn() === 1, 'duplicate save is rejected');
    $deactivate = import_test_request('role_check', $path, 'admin', 'deactivate');
    import_test_check($deactivate['success'] && (int) $db->query('SELECT is_active FROM ref_port')->fetchColumn() === 0,
        'admin can deactivate a reference port');
    $inactive_duplicate = import_test_request('create', $path);
    import_test_check(!$inactive_duplicate['success'] && (int) $db->query('SELECT COUNT(*) FROM ref_port')->fetchColumn() === 1,
        'inactive reference still prevents a duplicate import');
    $reactivate = import_test_request('role_check', $path, 'admin', 'reactivate');
    import_test_check($reactivate['success'] && (int) $db->query('SELECT is_active FROM ref_port')->fetchColumn() === 1,
        'admin can reactivate a reference port');
} finally {
    $db = null;
    if (!unlink($path)) {
        throw new RuntimeException('Unable to remove fixture database.');
    }
}
