<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskFeature.php';
$name = 'urans_test_v2_c01d57a4e621';
$fixture = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !$fixture || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true) || VesselRiskFeature::LIVE_ENABLED) {
    throw new RuntimeException('Dedicated clone fixture with Live OFF required.');
}
$manifest = json_decode(file_get_contents($fixture . '\\fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? '') !== $name || ($manifest['port'] ?? 0) !== 18765) throw new RuntimeException('Unexpected fixture.');
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$notification = $db->query("SELECT n.id FROM notifications n JOIN vessel_risk_assessments a ON a.notification_id=n.id
    WHERE n.vessel_name LIKE 'TEST: PPS SOURCE %'
      AND JSON_UNQUOTE(JSON_EXTRACT(a.result_json,'$.parameters.P08.reason_code'))='DATE_PRECISION_UNCONFIRMED'
    ORDER BY n.id DESC LIMIT 1")->fetchColumn();
if (!$notification) throw new RuntimeException('No frozen PPS clone result found.');
$cookie = $fixture . '\\pps-cookie.txt';
if (file_exists($cookie)) throw new RuntimeException('Test cookie already exists.');
$request = static function (string $path, ?array $post = null) use ($cookie): array {
    $curl = curl_init('http://127.0.0.1:18765/URANS' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_COOKIEFILE => $cookie, CURLOPT_COOKIEJAR => $cookie]);
    if ($post !== null) curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($post));
    $response = curl_exec($curl);
    if ($response === false) throw new RuntimeException(curl_error($curl));
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $body = substr($response, curl_getinfo($curl, CURLINFO_HEADER_SIZE));
    curl_close($curl);
    if (preg_match('/Fatal error|Uncaught |Warning:|Notice:/', $body)) throw new RuntimeException('PHP error in response.');
    return [$status, $body];
};
try {
    [$status, $body] = $request('/login.php');
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $body);
    $token = (new DOMXPath($dom))->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
    if ($status !== 200 || !$token) throw new RuntimeException('Missing login CSRF.');
    [$status] = $request('/login.php', [CSRF_TOKEN_NAME => $token->getAttribute('value'),
        'username' => 'v2_fixture_inspector', 'password' => 'Isolated-V2-fixture-only-2026!']);
    if ($status !== 302) throw new RuntimeException('Fixture login failed.');
    foreach (['th', 'en'] as $lang) {
        $request('/change_language.php?lang=' . $lang);
        [$status, $body] = $request('/inspector/notification/view.php?id=' . (int) $notification);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $body);
        $xpath = new DOMXPath($dom);
        $panel = $xpath->query('//section[@id="vessel-risk-v2"]')->item(0);
        $strings = require dirname(__DIR__) . '\\private\\lang\\' . $lang . '\\vessel_risk_configuration.php';
        if ($status !== 200 || !$panel) throw new RuntimeException('Frozen result panel missing: ' . $lang);
        foreach (range(1, 9) as $i) {
            $code = sprintf('P%02d', $i);
            if (!str_contains($panel->textContent, $code . ' — ' . $strings[strtolower($code)])) throw new RuntimeException("Missing $lang $code");
        }
        foreach (['P07'=>'reason_completed_voyage_contract_unconfirmed', 'P08'=>'reason_date_precision_unconfirmed',
            'P09'=>'reason_date_precision_unconfirmed'] as $code=>$key) {
            $nodes = $xpath->query('.//details[starts-with(summary,"' . $code . '")]', $panel);
            $node = $nodes->item(0);
            if (!$node || !str_contains($node->textContent, $strings[$key]) || !str_contains($node->textContent, 'N/A')) {
                throw new RuntimeException("Missing $lang $code N/A reason");
            }
        }
        echo "PASS: $lang HTTP page renders all nine parameters and P07-P09 N/A reasons\n";
    }
} finally {
    if (is_file($cookie)) unlink($cookie);
}
