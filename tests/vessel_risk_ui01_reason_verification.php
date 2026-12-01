<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskConfigurationService.php';
$fixture = realpath($argv[1] ?? '');
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || !$fixture || !is_file($fixture . '\\fixture.json')) {
    throw new RuntimeException('Isolated clone fixture required.');
}
$manifest = json_decode(file_get_contents($fixture . '\\fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? '') !== 'urans_test_v2_5d060dc98446' || DB_NAME === $manifest['database']
    || ($manifest['port'] ?? 0) !== 18764 || !in_array(DB_HOST, ['localhost','127.0.0.1'], true)) {
    throw new RuntimeException('Unexpected fixture.');
}
$cookie = $fixture . '\\ui01-reason-cookie.txt';
if (file_exists($cookie)) throw new RuntimeException('Test cookie exists.');
$request = static function (string $path, ?array $post = null) use ($cookie): array {
    $curl = curl_init('http://127.0.0.1:18764/URANS' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>30,
        CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie]);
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
    $login = $request('/login.php');
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $login[1]);
    $token = (new DOMXPath($dom))->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
    if (!$token) throw new RuntimeException('Missing login CSRF.');
    $logged = $request('/login.php', [CSRF_TOKEN_NAME=>$token->getAttribute('value'),
        'username'=>'v2_fixture_inspector','password'=>'Isolated-V2-fixture-only-2026!']);
    if ($logged[0] !== 302) throw new RuntimeException('Inspector login failed.');
    foreach (['th','en'] as $lang) {
        $request('/change_language.php?lang=' . $lang);
        $page = $request('/inspector/notification/view.php?id=11638');
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $page[1]);
        $xpath = new DOMXPath($dom);
        $panel = $xpath->query('//section[@id="vessel-risk-v2"]')->item(0);
        if ($page[0] !== 200 || !$panel) throw new RuntimeException('V2 result unavailable: ' . $lang);
        $strings = require dirname(__DIR__) . '\\private\\lang\\' . $lang . '\\vessel_risk_configuration.php';
        foreach (['P01','P02','P03','P04','P05','P06','P07','P08','P09'] as $code) {
            if (!str_contains($panel->textContent, $code . ' — ' . $strings[strtolower($code)])) {
                throw new RuntimeException("UI-01 missing parameter label: $lang / $code");
            }
        }
        foreach (['EVENT_ADMISSIBILITY_UNCONFIRMED','DETENTION_LIFECYCLE_UNCONFIRMED',
            'LICENSE_LIFECYCLE_UNCONFIRMED','COMPLETED_VOYAGE_CONTRACT_UNCONFIRMED',
            'ARRIVAL_COVERAGE_FRESHNESS_UNCONFIRMED','INTERVAL_BOUNDARY_AND_ARRIVAL_CONTRACT_UNCONFIRMED'] as $code) {
            $key = 'reason_' . strtolower($code);
            if (!isset($strings[$key]) || !str_contains($panel->textContent, $strings[$key])
                || str_contains($panel->textContent, $code)) {
                throw new RuntimeException("UI-01 missing localized result reason: $lang / $code");
            }
        }
        if (!str_contains($panel->textContent, $strings['low_warning'])) {
            throw new RuntimeException('LOW warning missing: ' . $lang);
        }
        if (!str_contains($panel->textContent, $strings['insufficient_data'])
            || !str_contains($panel->textContent, $strings['level_insufficient_data'])
            || str_contains($panel->textContent, 'INSUFFICIENT_DATA')
            || str_contains($panel->textContent, $strings['provisional'])) {
            throw new RuntimeException('Insufficient result or provisional warning is incorrect: ' . $lang);
        }
        if (!str_contains($panel->textContent, $strings['recency_high_months'])
            || str_contains($panel->textContent, '"recency_high_months"')) {
            throw new RuntimeException('Result thresholds contain untranslated field keys: ' . $lang);
        }
        $provisional = $request('/inspector/notification/view.php?id=11588');
        if ($provisional[0] !== 200 || !str_contains($provisional[1], $strings['provisional'])) {
            throw new RuntimeException('Provisional warning missing: ' . $lang);
        }
        echo "PASS: $lang result reasons and LOW warning rendered\n";
    }
    $request('/logout.php');
    $login = $request('/login.php');
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $login[1]);
    $token = (new DOMXPath($dom))->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
    if (!$token) throw new RuntimeException('Missing superuser login CSRF.');
    $logged = $request('/login.php', [CSRF_TOKEN_NAME=>$token->getAttribute('value'),
        'username'=>'v2_fixture_superuser','password'=>'Isolated-V2-fixture-only-2026!']);
    if ($logged[0] !== 302) throw new RuntimeException('Superuser login failed.');
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $manifest['database'] . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $draft = (new VesselRiskConfigurationService($db))->getVersion((int) $manifest['default_draft_id']);
    $payload = $draft['payload'];
    unset($payload['engine_version'], $payload['final_override_policy']);
    $payload['parameters']['P01']['weight'] = '-1';
    foreach (['th','en'] as $lang) {
        $request('/change_language.php?lang=' . $lang);
        $strings = require dirname(__DIR__) . '\\private\\lang\\' . $lang . '\\vessel_risk_configuration.php';
        $page = $request('/superuser/vessel_risk/index.php?id=' . $draft['id']);
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $page[1]);
        $token = (new DOMXPath($dom))->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
        if (!$token) throw new RuntimeException('Missing configuration CSRF.');
        $invalid = $request('/superuser/vessel_risk/index.php?id=' . $draft['id'], [
            CSRF_TOKEN_NAME=>$token->getAttribute('value'),'id'=>$draft['id'],'revision'=>$draft['revision'],
            'action'=>'validate','payload'=>$payload,
        ]);
        if ($invalid[0] !== 422 || !str_contains($invalid[1], $strings['validation_invalid_field'])
            || str_contains($invalid[1], 'P01:INVALID_WEIGHT')) {
            throw new RuntimeException('Configuration validation is not localized: ' . $lang);
        }
        $past = $request('/superuser/vessel_risk/index.php?id=' . $draft['id'], [
            CSRF_TOKEN_NAME=>$token->getAttribute('value'),'id'=>$draft['id'],'revision'=>$draft['revision'],
            'action'=>'publish','confirm'=>'1','effective_from'=>'2020-01-01T00:00:00Z',
            'reason'=>'TEST: UI-01 rejected backdated publication',
        ]);
        if ($past[0] !== 422 || !str_contains($past[1], $strings['error_backdated'])
            || ($lang === 'th' && str_contains($past[1], 'Publication cannot be backdated'))) {
            throw new RuntimeException('Publication error is not localized: ' . $lang);
        }
        foreach ([19=>'no_eligible_thresholds', 21=>'preview_failed'] as $run=>$key) {
            $preview = $request('/superuser/vessel_risk/index.php?id=12&run=' . $run);
            if ($preview[0] !== 200 || !str_contains($preview[1], $strings[$key])) {
                throw new RuntimeException("Preview state is not localized: $lang / $run");
            }
            if ($run === 19 && !str_contains($preview[1], $strings['reason_source_contract_unconfirmed'])) {
                throw new RuntimeException('Preview exclusions are not localized: ' . $lang);
            }
        }
        echo "PASS: $lang validation, publication error, empty and failed preview reasons rendered\n";
    }
} finally {
    if (is_file($cookie)) unlink($cookie);
}
