<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskConfigurationService.php';

$fixture = realpath($argv[1] ?? '');
$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost','127.0.0.1'], true) || !$fixture || !is_file($fixture . '\\fixture.json')) {
    throw new RuntimeException('An explicitly authorized clone HTTP fixture is required.');
}
$manifest = json_decode(file_get_contents($fixture . '\\fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? '') !== $name || ($manifest['port'] ?? 0) !== 18764) {
    throw new RuntimeException('Unexpected fixture.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$cookie = $fixture . '\\preview-edge-http-cookie.txt';
if (file_exists($cookie)) {
    throw new RuntimeException('Existing test cookie must not be overwritten.');
}
$request = static function (string $path, ?array $post = null) use ($cookie): array {
    $curl = curl_init('http://127.0.0.1:18764/URANS' . $path);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>30,
        CURLOPT_COOKIEFILE=>$cookie,CURLOPT_COOKIEJAR=>$cookie]);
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
    return ['status'=>$status,'headers'=>substr($response,0,$size),'body'=>$body];
};
$xpath = static function (string $html): DOMXPath {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($dom);
};
$csrf = static function (string $html) use ($xpath): array {
    $node = $xpath($html)->query('//input[@name="' . CSRF_TOKEN_NAME . '"]')->item(0);
    if (!$node) {
        throw new RuntimeException('CSRF token missing.');
    }
    return [CSRF_TOKEN_NAME=>$node->getAttribute('value')];
};
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};
try {
    $page = $request('/login.php');
    $login = $request('/login.php', $csrf($page['body']) + [
        'username'=>'v2_fixture_superuser', 'password'=>'Isolated-V2-fixture-only-2026!',
    ]);
    $check($login['status'] === 302, 'Clone superuser login');
    if (($argv[2] ?? '') === '--pre') {
        $reason = 'TEST: PRE-03 and SIM-03 synthetic verification';
        $q = $db->prepare("SELECT record_id FROM audit_logs WHERE action='VR_CONFIG_CREATED' AND description=?");
        $q->execute([$reason]);
        $id = (int) $q->fetchColumn();
        if ($id < 1) {
            throw new RuntimeException('PRE-03 test draft required.');
        }
        foreach (['collapsed','empty','varied','failure'] as $scenario) {
            $q = $db->prepare("SELECT r.id,r.draft_revision FROM vessel_risk_preview_runs r JOIN audit_logs a ON a.record_id=r.id
                WHERE r.draft_version_id=? AND a.action IN ('VR_PREVIEW_CREATED','VR_PREVIEW_FAILED') AND a.description=?");
            $q->execute([$id, $reason . ($scenario === 'failure' ? ' failed simulation' : ' ' . $scenario)]);
            $runRow = $q->fetch();
            $runId = (int) ($runRow['id'] ?? 0);
            if ($runId < 1) {
                throw new RuntimeException("Missing preview run $scenario.");
            }
            $response = $request('/superuser/vessel_risk/index.php?id=' . $id . '&run=' . $runId);
            $x = $xpath($response['body']);
            $forms = $x->query('//form[input[@name="action" and @value="apply"]]');
            $warning = $x->query('//*[@id="preview-threshold-warning"]');
            $currentDraft = (new VesselRiskConfigurationService($db))->getVersion($id);
            $validApply = $scenario === 'varied' && $currentDraft['revision'] === (int) $runRow['draft_revision'];
            $check($response['status'] === 200 && $forms->length === ($validApply ? 1 : 0)
                && (!in_array($scenario, ['collapsed','empty'], true) || $warning->length > 0),
                "PRE/SIM: $scenario HTTP warning and apply availability");
            if ($scenario === 'collapsed') {
                $lower = $x->query('//tr[th[starts-with(normalize-space(.), "P07")]]/td[7]')->item(0);
                $upper = $x->query('//tr[th[starts-with(normalize-space(.), "P07")]]/td[8]')->item(0);
                $check($lower && $upper && (float) trim($lower->textContent) === 200.0
                    && (float) trim($upper->textContent) === 200.0, 'PRE-03 value above 100 appears without capping');
            }
            if ($scenario === 'failure') {
                $check(str_contains($response['body'], 'FAILED'), 'SIM-03 failed run remains visible');
            }
        }
    } elseif (($argv[2] ?? '') === '--apply') {
        $reason = 'TEST: PRE-03 and SIM-03 synthetic verification';
        $q = $db->prepare("SELECT record_id FROM audit_logs WHERE action='VR_CONFIG_CREATED' AND description=?");
        $q->execute([$reason]);
        $id = (int) $q->fetchColumn();
        $q = $db->prepare("SELECT r.id,r.draft_revision FROM vessel_risk_preview_runs r JOIN audit_logs a ON a.record_id=r.id
            WHERE r.draft_version_id=? AND a.action='VR_PREVIEW_CREATED' AND a.description=?");
        $q->execute([$id,$reason . ' varied']);
        $run = $q->fetch();
        $service = new VesselRiskConfigurationService($db);
        $draft = $service->getVersion($id);
        $published = $service->effectiveAt(gmdate('Y-m-d\TH:i:s\Z'));
        if (!$run || $draft['revision'] !== (int) $run['draft_revision']) {
            throw new RuntimeException('Applicable synthetic preview required; do not duplicate apply.');
        }
        $page = $request('/superuser/vessel_risk/index.php?id=' . $id . '&run=' . (int) $run['id']);
        $applied = $request('/superuser/vessel_risk/index.php', $csrf($page['body']) + [
            'action'=>'apply','id'=>$id,'revision'=>$draft['revision'],'run_id'=>$run['id'],
            'confirm'=>'1','reason'=>'TEST: PRE-03 HTTP apply',
        ]);
        $after = $service->getVersion($id);
        $current = $service->effectiveAt(gmdate('Y-m-d\TH:i:s\Z'));
        $audit = $db->prepare("SELECT COUNT(*) FROM audit_logs a JOIN vessel_risk_config_audit_details d ON d.audit_log_id=a.id
            WHERE a.action='VR_THRESHOLDS_APPLIED_TO_DRAFT' AND d.config_version_id=? AND d.parameter_code='P07'
            AND d.change_reason LIKE 'TEST: PRE-03 HTTP apply%'");
        $audit->execute([$id]);
        $check($applied['status'] === 302 && $after['revision'] === $draft['revision'] + 1
            && (float) $after['payload']['parameters']['P07']['abs_lower'] > 100 && (int) $audit->fetchColumn() > 0
            && $current['id'] === $published['id'] && $current['hash'] === $published['hash'],
            'PRE-03/AUD-01: HTTP apply updates only test draft above 100 and records distinct action');
    } elseif (($argv[2] ?? '') === '--perm') {
            $service = new VesselRiskConfigurationService($db);
            $draft = $service->getVersion((int) $manifest['default_draft_id']);
            $before = $draft['hash'];
            $count = (int) $db->query('SELECT COUNT(*) FROM vessel_risk_config_versions')->fetchColumn();
            $page = $request('/superuser/vessel_risk/index.php?id=' . $draft['id'] . '&action=create');
            $check($page['status'] === 200
                && (int) $db->query('SELECT COUNT(*) FROM vessel_risk_config_versions')->fetchColumn() === $count,
                'PERM-03: GET action does not mutate configuration');
            $denied = $request('/superuser/vessel_risk/index.php', ['action'=>'create','reason'=>'TEST: missing CSRF']);
            $check($denied['status'] === 400
                && (int) $db->query('SELECT COUNT(*) FROM vessel_risk_config_versions')->fetchColumn() === $count,
                'PERM-03: missing CSRF rejects mutation');
            $denied = $request('/superuser/vessel_risk/index.php', [
                CSRF_TOKEN_NAME=>'TEST: invalid token','action'=>'create','reason'=>'TEST: invalid CSRF',
            ]);
            $check($denied['status'] === 400
                && (int) $db->query('SELECT COUNT(*) FROM vessel_risk_config_versions')->fetchColumn() === $count,
                'PERM-03: invalid CSRF rejects mutation');
            $payload = $draft['payload'];
            unset($payload['engine_version'], $payload['final_override_policy']);
            $payload['parameters']['P01']["weight`=0 WHERE 1=1 -- "] = '0';
            $denied = $request('/superuser/vessel_risk/index.php?id=' . $draft['id'], $csrf($page['body']) + [
                'action'=>'save','id'=>$draft['id'],'revision'=>$draft['revision'],
                'reason'=>'TEST: invalid SQL field','payload'=>$payload,
            ]);
            $check($denied['status'] === 422 && $service->getVersion($draft['id'])['hash'] === $before,
                'PERM-03: SQL-like field name is rejected by allowlist');
            $xss = '<script>alert("TEST_VR_XSS")</script>';
            $q = $db->prepare("SELECT record_id FROM audit_logs WHERE action='VR_CONFIG_CREATED' AND description=?");
            $q->execute([$xss]);
            $ids = $q->fetchAll(PDO::FETCH_COLUMN);
            if (count($ids) > 1) {
                throw new RuntimeException('Multiple XSS fixtures already exist.');
            }
            if (!$ids) {
                $created = $request('/superuser/vessel_risk/index.php', $csrf($page['body']) + ['action'=>'create','reason'=>$xss]);
                if ($created['status'] !== 302 || !preg_match('/Location:\s*([^\r\n]+)/i', $created['headers'], $match)) {
                    throw new RuntimeException('PERM-03 XSS draft creation failed.');
                }
                $path = preg_replace('#^/URANS#', '', trim($match[1]));
                $count++;
            } else {
                $path = '/superuser/vessel_risk/index.php?id=' . (int) $ids[0];
            }
            $history = $request($path);
            $check($history['status'] === 200 && !str_contains($history['body'], $xss)
                && str_contains($history['body'], '&lt;script&gt;'),
                'PERM-03: XSS reason is escaped in configuration history');
            foreach (['admin','inspector'] as $role) {
                $request('/logout.php');
                $loginPage = $request('/login.php');
                $login = $request('/login.php', $csrf($loginPage['body']) + [
                    'username'=>'v2_fixture_' . $role,'password'=>'Isolated-V2-fixture-only-2026!',
                ]);
                $check($login['status'] === 302, "PERM-03: $role fixture login");
                $get = $request('/superuser/vessel_risk/index.php?id=' . $draft['id']);
                $post = $request('/superuser/vessel_risk/index.php', ['action'=>'create','reason'=>'TEST: unauthorized']);
                $check($get['status'] === 302 && $post['status'] === 302
                    && (int) $db->query('SELECT COUNT(*) FROM vessel_risk_config_versions')->fetchColumn() === $count,
                    "PERM-03: $role direct GET and POST denied without mutation");
            }
    }
} finally {
    if (is_file($cookie)) {
        unlink($cookie);
    }
}
