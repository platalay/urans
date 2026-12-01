<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskConfigurationService.php';

$fixture = realpath($argv[1] ?? '');
$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !$fixture || !is_file($fixture . '\\fixture.json')
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost','127.0.0.1'], true)) {
    throw new RuntimeException('Explicit isolated clone web fixture required.');
}
$manifest = json_decode((string)file_get_contents($fixture . '\\fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? '') !== $name || ($manifest['port'] ?? 0) !== 18764) {
    throw new RuntimeException('Unexpected fixture.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$service = new VesselRiskConfigurationService($db);
$cookie = $fixture . '\\cold-start-cookie.txt';
if (is_file($cookie)) throw new RuntimeException('Test cookie already exists.');
$request = static function (string $path, ?array $post=null) use ($cookie): array {
    $curl = curl_init('http://127.0.0.1:18764/URANS' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>30,
        CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie]);
    if ($post !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    $response = curl_exec($curl);
    if ($response === false) throw new RuntimeException(curl_error($curl));
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $body = substr($response, curl_getinfo($curl, CURLINFO_HEADER_SIZE));
    curl_close($curl);
    if (preg_match('/Fatal error|Uncaught |Warning:|Notice:/', $body)) throw new RuntimeException('PHP error in clone response.');
    return [$status,$body];
};
$dom = static function (string $html): DOMXPath {
    $document = new DOMDocument();
    @$document->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($document);
};
$token = static function (string $html) use ($dom): string {
    $element = $dom($html)->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
    if (!$element) throw new RuntimeException('CSRF token missing.');
    return $element->getAttribute('value');
};
try {
    $login = $request('/login.php');
    $logged = $request('/login.php', [CSRF_TOKEN_NAME=>$token($login[1]),
        'username'=>'v2_fixture_superuser','password'=>'Isolated-V2-fixture-only-2026!']);
    if ($logged[0] !== 302) throw new RuntimeException('Superuser login failed.');
    $id = $service->cloneDraft(8, 1000101, 'TEST: cold start HTTP draft ' . bin2hex(random_bytes(5)));
    $draft = $service->getVersion($id);
    $payload = $draft['payload'];
    unset($payload['engine_version'], $payload['final_override_policy']);
    $now = new DateTimeImmutable((string)$db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), new DateTimeZone('UTC'));
    $effective = $now->modify('+10 minutes');
    $bangkok = $effective->setTimezone(new DateTimeZone('Asia/Bangkok'));
    $date = $bangkok->modify('-30 days')->format('Y-m-d');
    foreach (['th','en'] as $lang) {
        $request('/change_language.php?lang=' . $lang);
        $strings = require dirname(__DIR__) . '\\private\\lang\\' . $lang . '\\vessel_risk_configuration.php';
        $page = $request('/superuser/vessel_risk/index.php?id=' . $id);
        $input = $dom($page[1])->query('//input[@name="payload[baseline_date]"]')->item(0);
        if ($page[0] !== 200 || !$input || $input->getAttribute('type') !== 'date'
            || !str_contains($page[1], $strings['baseline_date']) || !str_contains($page[1], $strings['baseline_note'])) {
            throw new RuntimeException("$lang baseline field or explanation missing.");
        }
        $payload['baseline_date'] = '2026-02-29';
        $invalid = $request('/superuser/vessel_risk/index.php?id=' . $id, [
            CSRF_TOKEN_NAME=>$token($page[1]),'id'=>$id,'revision'=>$draft['revision'],
            'action'=>'validate','payload'=>$payload]);
        if ($invalid[0] !== 422 || !str_contains($invalid[1], $strings['validation_invalid_baseline_date'])) {
            throw new RuntimeException("$lang invalid date was not localized.");
        }
        echo "PASS: $lang baseline date input and invalid-date message\n";
    }
    $page = $request('/superuser/vessel_risk/index.php?id=' . $id);
    $payload['baseline_date'] = $date;
    $saved = $request('/superuser/vessel_risk/index.php?id=' . $id, [
        CSRF_TOKEN_NAME=>$token($page[1]),'id'=>$id,'revision'=>$draft['revision'],
        'action'=>'save','reason'=>'TEST: cold start HTTP baseline','payload'=>$payload]);
    $draft = $service->getVersion($id);
    if ($saved[0] !== 302 || $draft['payload']['baseline_date'] !== $date) {
        throw new RuntimeException('Backdated baseline was not saved through HTTP.');
    }
    $found = false;
    foreach ($service->history($id) as $row) {
        if ($row['field_path'] === 'payload.baseline_date' && json_decode($row['new_json'], true) === $date
            && (int)$row['actor_id'] === 1000101) $found = true;
    }
    if (!$found) throw new RuntimeException('HTTP baseline audit missing.');
    echo "PASS: backdated baseline saved and audited through superuser HTTP\n";
    $page = $request('/superuser/vessel_risk/index.php?id=' . $id);
    $payload['baseline_date'] = $bangkok->modify('+1 day')->format('Y-m-d');
    $saved = $request('/superuser/vessel_risk/index.php?id=' . $id, [
        CSRF_TOKEN_NAME=>$token($page[1]),'id'=>$id,'revision'=>$draft['revision'],
        'action'=>'save','reason'=>'TEST: future baseline draft','payload'=>$payload]);
    if ($saved[0] !== 302) throw new RuntimeException('Future baseline draft was not saved.');
    $draft = $service->getVersion($id);
    $page = $request('/superuser/vessel_risk/index.php?id=' . $id);
    $publish = $request('/superuser/vessel_risk/index.php?id=' . $id, [
        CSRF_TOKEN_NAME=>$token($page[1]),'id'=>$id,'revision'=>$draft['revision'],
        'action'=>'publish','confirm'=>'1','effective_from'=>$effective->format('Y-m-d\TH:i:s\Z'),
        'reason'=>'TEST: rejected future baseline']);
    $strings = require dirname(__DIR__) . '\\private\\lang\\en\\vessel_risk_configuration.php';
    if ($publish[0] !== 422 || !str_contains($publish[1], $strings['error_baseline_after_effective'])
        || $service->getVersion($id)['status'] !== 'DRAFT') {
        throw new RuntimeException('Future baseline publication was not rejected.');
    }
    echo "PASS: HTTP rejects baseline after effective date without publishing\n";
    echo json_encode(['clone'=>$name,'draft_id'=>$id,'published'=>false], JSON_THROW_ON_ERROR), "\n";
} finally {
    if (is_file($cookie)) unlink($cookie);
}
