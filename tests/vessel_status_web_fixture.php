<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/private/config/config.php';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('Local CLI only.');
}
$root = dirname(__DIR__);
$mode = $argv[1] ?? '';

if ($mode === '--check') {
    $directory = realpath($argv[2] ?? '');
    if (!$directory || !preg_match('/\Aurans_test_status_[a-f0-9]{12}\z/', basename($directory))) {
        throw new RuntimeException('Unsafe fixture directory.');
    }
    $manifest = json_decode(file_get_contents($directory . '/fixture.json'), true, 512, JSON_THROW_ON_ERROR);
    if (!preg_match('/\Aurans_test_status_[a-f0-9]{12}\z/', $manifest['database'])) {
        throw new RuntimeException('Unsafe test database.');
    }
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $manifest['database'] . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
    $db->exec("SET time_zone='+07:00'");
    if (!isset($manifest['history_attachment_id'])) {
        $documentRoot = $directory . '/storage/attachments/vessels';
        mkdir($documentRoot, 0700, true);
        $stream = "BT /F1 12 Tf 30 100 Td (Historical status fixture) Tj ET\n";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) { $pdf .= sprintf("%010d 00000 n \n", $offset); }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
        $stored = bin2hex(random_bytes(24)) . '.pdf';
        file_put_contents($documentRoot . '/' . $stored, $pdf);
        $q = $db->prepare("INSERT INTO vessel_attachments (vessel_id,license_id,document_type,original_file_name,stored_file_name,mime_type,file_size,sha256,uploaded_by,is_active) VALUES (1000009,1000009,'FISHING_LICENSE','status_history.pdf',?,'application/pdf',?,?,1000001,0)");
        $q->execute([$stored, strlen($pdf), hash('sha256', $pdf)]);
        $manifest['history_attachment_id'] = (int) $db->lastInsertId();
        $manifest['history_attachment_sha256'] = hash('sha256', $pdf);
        file_put_contents($directory . '/fixture.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
    $check = static function (bool $ok, string $message): void {
        if (!$ok) { throw new RuntimeException($message); }
    };
    $cookie = $directory . '/http-check-cookies.txt';
    $request = static function (string $path, ?array $post = null) use ($manifest, $cookie): array {
        $curl = curl_init('http://localhost:' . $manifest['port'] . '/URANS' . $path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => $cookie, CURLOPT_COOKIEJAR => $cookie, CURLOPT_TIMEOUT => 20]);
        if ($post !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
        }
        $body = curl_exec($curl);
        if ($body === false) { throw new RuntimeException(curl_error($curl)); }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return ['status' => $status, 'body' => $body];
    };
    try {
        $login = $request('/login.php');
        $dom = new DOMDocument();
        @$dom->loadHTML($login['body']);
        $xpath = new DOMXPath($dom);
        $token = $xpath->query('//input[@type="hidden"]')->item(0);
        $check($token !== null, 'Login CSRF missing.');
        $response = $request('/login.php', [
            'username' => 'status_fixture_inspector', 'password' => 'Isolated-status-fixture-only-2026!',
            $token->getAttribute('name') => $token->getAttribute('value'),
        ]);
        $check($response['status'] === 302, 'Isolated inspector login failed.');
        $history = $manifest['history_notification_id'];
        foreach (['view', 'edit'] as $action) {
            $response = $request('/inspector/notification/' . $action . '.php?id=' . $history);
            $check($response['status'] === 200 && !preg_match('/Fatal error|Uncaught PDOException|SQLSTATE/', $response['body']) && str_contains($response['body'], 'Historical status fixture'), 'Historical Notification ' . $action . ' failed.');
        }
        $response = $request('/vessel/attachments/download.php?id=' . $manifest['history_attachment_id'] . '&mode=preview');
        $check($response['status'] === 200 && hash('sha256', $response['body']) === $manifest['history_attachment_sha256'], 'Historical attachment on inactive vessel/license could not be read.');
        $response = $request('/inspector/notification/vessel_lookup.php?q=Status%20fixture');
        $lookup = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        $ids = array_column($lookup['data'], 'id');
        $check(in_array(1000002, $ids, true) && !in_array(1000005, $ids, true) && !in_array(1000009, $ids, true), 'Lookup accepted held/expired candidate or omitted valid candidate.');
        $response = $request('/inspector/notification/vessel_lookup.php?action=licenses&vessel_master_id=1000006');
        $lookup = json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR);
        $check($lookup['data']['licenses'] === ['STATUS-MULTI'], 'Lookup included unusable licenses.');
        $response = $request('/compliance_records/reference_options.php?vessel_master_id=1000009');
        $check($response['status'] === 422 && json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR)['ok'] === false, 'Compliance accepted inactive vessel.');
        $response = $request('/compliance_records/reference_options.php?vessel_master_id=1000002');
        $check($response['status'] === 200 && json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR)['ok'] === true, 'Compliance rejected usable vessel.');
        $form = $request('/inspector/notification/add.php');
        @$dom->loadHTML($form['body']);
        $token = (new DOMXPath($dom))->query('//input[@type="hidden"]')->item(0);
        $check($token !== null, 'Notification CSRF missing.');
        $csrf = [$token->getAttribute('name') => $token->getAttribute('value')];
        $count = $db->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
        $response = $request('/inspector/notification/add.php', $csrf + [
            'vessel_master_id' => 1000009, 'vessel_name' => 'Status fixture 9', 'registry_no' => 'STATUS-REG-9',
            'activity_type' => 'TRANSSHIPMENT', 'notification_date' => '2026-11-30', 'notification_time' => '12:00',
        ]);
        $check(str_contains($response['body'], 'กรุณาเลือกเรือจากรายการค้นหาใหม่') && $count === $db->query('SELECT COUNT(*) FROM notifications')->fetchColumn(), 'Notification POST bypassed eligibility.');
        $response = $request('/inspector/notification/edit.php?id=' . $history, $csrf + [
            'vessel_master_id' => 1000009, 'vessel_name' => 'Status fixture 9', 'registry_no' => 'STATUS-REG-9',
            'activity_type' => 'TRANSSHIPMENT', 'notification_date' => '2026-01-15', 'notification_time' => '10:00',
            'remark' => 'Historical status fixture',
        ]);
        $check($response['status'] === 302 && $count === $db->query('SELECT COUNT(*) FROM notifications')->fetchColumn(), 'Unchanged historical Notification cannot be saved.');
        echo "PASS: actual strict HTTP Notification View/Edit history, historical PDF bytes, unchanged historical POST, inactive new POST rejection, current Lookup and Compliance\n";
        $request('/logout.php');
        $login = $request('/login.php');
        @$dom->loadHTML($login['body']);
        $token = (new DOMXPath($dom))->query('//input[@type="hidden"]')->item(0);
        $response = $request('/login.php', [
            'username' => 'status_fixture_admin', 'password' => 'Isolated-status-fixture-only-2026!',
            $token->getAttribute('name') => $token->getAttribute('value'),
        ]);
        $check($response['status'] === 302, 'Isolated admin login failed.');
        $db->exec("INSERT INTO pps_vessel_mapping (mapping_id,source_vessel_name,source_registration_no,vessel_id) SELECT 1000001,'Status historical PPS','STATUS-HISTORICAL',1000009 WHERE NOT EXISTS (SELECT 1 FROM pps_vessel_mapping WHERE mapping_id=1000001)");
        $mapping = $db->query('SELECT * FROM pps_vessel_mapping WHERE mapping_id=1000001')->fetch();
        $form = $request('/pps_vessel_mapping/edit.php?mapping_id=1000001&vessel_search=Status&selected_vessel_id=1000008');
        $check($form['status'] === 200 && !str_contains($form['body'], 'Fatal error'), 'PPS historical mapping could not be opened.');
        @$dom->loadHTML($form['body']);
        $xpath = new DOMXPath($dom);
        $check($xpath->query('//input[@name="vessel_id" and @value="1000008"]')->length === 0, 'PPS offered inactive selection.');
        $form = $request('/pps_vessel_mapping/edit.php?mapping_id=1000001&selected_vessel_id=1000002');
        @$dom->loadHTML($form['body']);
        $xpath = new DOMXPath($dom);
        $token = $xpath->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
        $check($token !== null, 'PPS CSRF missing.');
        $csrf = [$token->getAttribute('name') => $token->getAttribute('value')];
        $response = $request('/pps_vessel_mapping/edit.php?mapping_id=1000001', $csrf + ['action' => 'change_mapping', 'vessel_id' => 1000008, 'change_reason' => 'Reject inactive candidate']);
        $check($response['status'] === 302 && $mapping === $db->query('SELECT * FROM pps_vessel_mapping WHERE mapping_id=1000001')->fetch(), 'PPS POST accepted inactive candidate.');
        $newId = (int) $mapping['vessel_id'] === 1000002 ? 1000001 : 1000002;
        $response = $request('/pps_vessel_mapping/edit.php?mapping_id=1000001', $csrf + ['action' => 'change_mapping', 'vessel_id' => $newId, 'change_reason' => 'Valid isolated candidate']);
        $updated = $db->query('SELECT * FROM pps_vessel_mapping WHERE mapping_id=1000001')->fetch();
        $check($response['status'] === 302 && (int) $updated['vessel_id'] === $newId && $updated['source_vessel_name'] === $mapping['source_vessel_name'] && $updated['source_registration_no'] === $mapping['source_registration_no'], 'PPS valid POST failed or altered source history.');
        echo "PASS: authenticated PPS page/history, inactive option exclusion, inactive POST rejection and valid mapping POST\n";
    } finally {
        if (is_file($cookie)) { unlink($cookie); }
    }
    exit(0);
}

if ($mode === '--serve') {
    $directory = realpath($argv[2] ?? '');
    if (!$directory || !preg_match('/\Aurans_test_status_[a-f0-9]{12}\z/', basename($directory))) {
        throw new RuntimeException('Unsafe fixture directory.');
    }
    $manifest = json_decode(file_get_contents($directory . '/fixture.json'), true, 512, JSON_THROW_ON_ERROR);
    $env = getenv();
    $env['DB_NAME'] = $manifest['database'];
    $env['DB_HOST'] = DB_HOST;
    $env['DB_USER'] = DB_USER;
    $env['DB_PASS'] = DB_PASS;
    $env['APP_ENV'] = 'development';
    $env['SESSION_NAME'] = 'URANS_STATUS_FIXTURE';
    $env['URANS_STATUS_SOURCE'] = $root;
    $process = proc_open([PHP_BINARY, '-S', 'localhost:' . $manifest['port'], '-t', $directory . '/public', $directory . '/router.php'], [
        0 => STDIN, 1 => STDOUT, 2 => STDERR,
    ], $pipes, null, $env);
    if (!is_resource($process)) {
        throw new RuntimeException('Fixture HTTP server could not start.');
    }
    exit(proc_close($process));
}

$name = $argv[2] ?? '';
if ($mode !== '--prepare' || !preg_match('/\Aurans_test_status_[a-f0-9]{12}\z/', $name)) {
    throw new RuntimeException('Usage: --prepare urans_test_status_<12 hex> OR --serve <fixture directory>');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$db->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $name;
if (file_exists($directory)) {
    throw new RuntimeException('Fixture directory already exists.');
}
mkdir($directory, 0700, true);
foreach (['private', 'public'] as $tree) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $tree, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $relative = substr($file->getPathname(), strlen($root) + 1);
        $target = $directory . DIRECTORY_SEPARATOR . $relative;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0700, true);
        }
        copy($file->getPathname(), $target);
    }
}
mkdir($directory . '/storage/templates', 0700, true);
copy($root . '/storage/templates/vessel_import_template.xlsx', $directory . '/storage/templates/vessel_import_template.xlsx');
$password = 'Isolated-status-fixture-only-2026!';
$countryId = (int) $db->query('SELECT MIN(id) FROM ref_countries')->fetchColumn();
if ($countryId <= 0) {
    throw new RuntimeException('Web fixture requires a restored database with reference countries.');
}
foreach (['liaison', 'inspector', 'admin'] as $index => $role) {
    $query = $db->prepare('INSERT INTO users (id,username,full_name,email,password_hash,role,country_id,is_active) VALUES (?,?,?,?,?,?,?,1)');
    $query->execute([1000001 + $index, 'status_fixture_' . $role, 'Status fixture ' . $role, $role . '@example.invalid', password_hash($password, PASSWORD_DEFAULT), $role, $countryId]);
}
$notification = $db->prepare("INSERT INTO notifications (vessel_master_id,vessel_name,registry_no,activity_type,notification_date,notification_time,remark) VALUES (1000009,'Status fixture 9','STATUS-REG-9','TRANSSHIPMENT','2026-01-15','10:00:00','Historical status fixture')");
$notification->execute();
$historyId = (int) $db->lastInsertId();
require_once $root . '/private/classes/VesselExcelExportService.php';
require_once $root . '/private/classes/VesselLicenseStatusService.php';
$today = VesselLicenseStatusService::today();
$future = (new DateTimeImmutable($today))->modify('+1 year')->format('Y-m-d');
$past = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
$rows = [];
foreach ([
    ['STATUS-WEB-VALID', 'STATUS-WEB-VALID', 'Status web valid', $future],
    ['STATUS-WEB-EXPIRED', 'STATUS-WEB-EXPIRED', 'Status web expired', $past],
    ['STATUS-LIC-5', 'STATUS-REG-5', 'Status fixture 5', $future],
] as [$license, $registry, $vessel, $expiry]) {
    $rows[] = [
        'id' => '', 'vessel_name' => $vessel, 'owner_name' => '', 'license_no' => $license,
        'flag_country' => 'MYANMAR', 'vessel_type' => 'Carrier', 'registry_id' => $registry,
        'length_m' => 30, 'width_m' => 5, 'gross_tonnage_gt' => 100, 'license_expiry_date' => $expiry,
    ];
}
$xlsx = VesselExcelExportService::createWorkbook($root . '/storage/templates/vessel_import_template.xlsx', $rows, $directory);
rename($xlsx, $directory . '/status_import.xlsx');
$router = <<<'PHP'
<?php
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$path = preg_replace('#^/URANS(?:/public)?#i', '', $path);
if ($path === '') { $path = '/index.php'; }
if (str_contains($path, '..')) { http_response_code(400); exit; }
$_SERVER['SCRIPT_NAME'] = '/URANS/public' . $path;
$_SERVER['HTTP_HOST'] = 'localhost';
if (str_ends_with($path, '.php')) {
    $file = __DIR__ . '/public' . $path;
    if (!is_file($file)) { http_response_code(404); exit; }
    require_once __DIR__ . '/private/config/config.php';
    require_once __DIR__ . '/private/database/Database.php';
    $db = Database::connect();
    $db->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
    $db->exec("SET time_zone='+07:00'");
    chdir(dirname($file));
    require $file;
    return;
}
$file = getenv('URANS_STATUS_SOURCE') . '/public' . $path;
if (!is_file($file)) { http_response_code(404); exit; }
$types = ['css'=>'text/css','js'=>'application/javascript','png'=>'image/png','svg'=>'image/svg+xml','jpg'=>'image/jpeg','woff2'=>'font/woff2','woff'=>'font/woff','ttf'=>'font/ttf','ico'=>'image/x-icon'];
header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
readfile($file);
PHP;
file_put_contents($directory . '/router.php', $router);
$manifest = [
    'database' => $name, 'directory' => $directory, 'port' => 18763,
    'history_notification_id' => $historyId, 'import_file' => $directory . '/status_import.xlsx',
    'username' => 'status_fixture_liaison',
];
file_put_contents($directory . '/fixture.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
