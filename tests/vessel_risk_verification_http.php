<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskConfigurationService.php';

$fixture = realpath($argv[1] ?? '');
$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || !$fixture || !is_file($fixture . DIRECTORY_SEPARATOR . 'fixture.json') || $name === DB_NAME) {
    throw new RuntimeException('An explicitly authorized clone HTTP fixture is required.');
}
$manifest = json_decode(file_get_contents($fixture . DIRECTORY_SEPARATOR . 'fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? null) !== $name || ($manifest['port'] ?? null) !== 18764) {
    throw new RuntimeException('Unexpected fixture database or port.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$service = new VesselRiskConfigurationService($db);
$draft = $service->getVersion((int) $manifest['default_draft_id']);
if ($draft['status'] !== 'DRAFT') {
    throw new RuntimeException('Fixture draft required.');
}
$payload = $draft['payload'];
unset($payload['engine_version'], $payload['final_override_policy']);
$cookie = $fixture . DIRECTORY_SEPARATOR . 'weighted-http-test-cookie.txt';
if (file_exists($cookie)) {
    throw new RuntimeException('HTTP test cookie already exists.');
}
$request = static function (string $path, ?array $post = null) use ($cookie): array {
    $curl = curl_init('http://127.0.0.1:18764/URANS' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_TIMEOUT=>30,
        CURLOPT_COOKIEFILE=>$cookie, CURLOPT_COOKIEJAR=>$cookie]);
    if ($post !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    }
    $response = curl_exec($curl);
    if ($response === false) {
        throw new RuntimeException(curl_error($curl));
    }
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $size = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    $body = substr($response, $size);
    if (preg_match('/Fatal error|Uncaught |Warning:|Notice:/', $body)) {
        throw new RuntimeException('PHP error in clone HTTP response.');
    }
    return [$status, $body];
};
$csrf = static function (string $html): array {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $node = (new DOMXPath($dom))->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
    if (!$node) {
        throw new RuntimeException('CSRF token missing.');
    }
    return [CSRF_TOKEN_NAME=>$node->getAttribute('value')];
};
try {
    $login = $request('/login.php');
    $response = $request('/login.php', $csrf($login[1]) + [
        'username'=>'v2_fixture_superuser', 'password'=>'Isolated-V2-fixture-only-2026!',
    ]);
    if ($response[0] !== 302) {
        throw new RuntimeException('Fixture superuser login failed.');
    }
    $path = '/superuser/vessel_risk/index.php?id=' . $draft['id'];
    $page = $request($path);
    if ($page[0] !== 200) {
        throw new RuntimeException('Fixture configuration page unavailable.');
    }
    if (!in_array($argv[2] ?? '', ['--w08-only', '--w08-approved'], true)) {
    $weight = (float) $payload['parameters']['P01']['weight'];
    $cases = [
        ['W-03 negative weight','weight',-1],
        ['W-03 total 99.99','weight',$weight - 0.01],
        ['W-03 total 100.01','weight',$weight + 0.01],
        ['W-04 score -1','score_low',-1],
        ['W-04 score 101','score_high',101],
        ['W-04 equal scores','score_medium',$payload['parameters']['P01']['score_low']],
        ['W-04 descending scores','score_low',(float) $payload['parameters']['P01']['score_medium'] + 1],
    ];
    foreach ($cases as [$label, $field, $value]) {
        $invalid = $payload;
        $invalid['parameters']['P01'][$field] = $value;
        $response = $request($path, $csrf($page[1]) + ['id'=>$draft['id'], 'revision'=>$draft['revision'],
            'action'=>'save', 'reason'=>'TEST: invalid weighted configuration', 'payload'=>$invalid]);
        if ($response[0] !== 422) {
            throw new RuntimeException("$label expected HTTP 422, received {$response[0]}.");
        }
        echo "PASS: $label rejected HTTP 422\n";
    }
    $after = $service->getVersion($draft['id']);
    if ($after['revision'] !== $draft['revision'] || $after['hash'] !== $draft['hash']) {
        throw new RuntimeException('Invalid HTTP saves changed the clone draft.');
    }
    echo "PASS: all rejected HTTP saves leave draft revision and hash unchanged\n";
    }
    $query = $db->prepare('SELECT id FROM notifications WHERE remark=?');
    $approved = ($argv[2] ?? '') === '--w08-approved';
    $query->execute([$approved ? 'TEST: W-08 approved vector reason 20261201' : 'TEST: W-08 synthetic precision snapshot']);
    $ids = $query->fetchAll(PDO::FETCH_COLUMN);
    if (count($ids) !== 1) {
        throw new RuntimeException('Exactly one W-08 synthetic notification is required.');
    }
    $request('/logout.php');
    $login = $request('/login.php');
    $response = $request('/login.php', $csrf($login[1]) + [
        'username'=>'v2_fixture_inspector', 'password'=>'Isolated-V2-fixture-only-2026!',
    ]);
    if ($response[0] !== 302) {
        throw new RuntimeException('Fixture inspector login failed.');
    }
    $view = $request('/inspector/notification/view.php?id=' . (int) $ids[0]);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $view[1]);
    $xpath = new DOMXPath($dom);
    $score = $xpath->query('//section[@id="vessel-risk-v2"]/div[contains(@class,"card-body")]/dl[1]/dd[3]')->item(0);
    $level = $xpath->query('//section[@id="vessel-risk-v2"]/div[contains(@class,"card-body")]/dl[1]/dd[2]')->item(0);
    $finalLevel = $xpath->query('//section[@id="vessel-risk-v2"]/div[contains(@class,"card-body")]/dl[1]/dd[1]')->item(0);
    if ($view[0] !== 200 || !$score || !$level || !$finalLevel
        || !str_contains($score->textContent, $approved ? '50.00' : '75.00')
        || !str_contains($score->textContent, $approved ? '49.999999' : '74.999999')
        || trim($level->textContent) !== 'MEDIUM' || trim($finalLevel->textContent) !== 'MEDIUM') {
        throw new RuntimeException('W-08 HTTP result mismatch: status=' . $view[0]
            . ', score=' . ($score ? trim($score->textContent) : '[missing]')
            . ', level=' . ($level ? trim($level->textContent) : '[missing]')
            . ', final=' . ($finalLevel ? trim($finalLevel->textContent) : '[missing]'));
    }
    echo $approved ? "PASS: W-08 HTTP result shows 50.00, raw 49.999999 and MEDIUM\n"
        : "PASS: W-08 HTTP result shows 75.00, raw 74.999999 and MEDIUM\n";
} finally {
    if (is_file($cookie)) {
        unlink($cookie);
    }
}
