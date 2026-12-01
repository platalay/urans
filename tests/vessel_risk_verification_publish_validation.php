<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskConfigurationService.php';

$name = 'urans_test_v2_5d060dc98446';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name
    || $name === DB_NAME || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)) {
    throw new RuntimeException('The explicitly authorized V2 clone is required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES=>false,
]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$service = new VesselRiskConfigurationService($db);
$draft = $service->getVersion(7);
if ($draft['status'] !== 'DRAFT') {
    throw new RuntimeException('Existing clone draft 7 is required.');
}
$db->exec('CREATE TEMPORARY TABLE sv_weight_version AS SELECT * FROM vessel_risk_config_versions WHERE id=7');
$db->exec('CREATE TEMPORARY TABLE sv_weight_parameters AS SELECT * FROM vessel_risk_parameter_configs WHERE version_id=7');
try {
    $db->exec('CREATE TEMPORARY TABLE vessel_risk_config_versions AS SELECT * FROM sv_weight_version');
    $db->exec('CREATE TEMPORARY TABLE vessel_risk_parameter_configs AS SELECT * FROM sv_weight_parameters');
    try {
        $baseline = json_decode((string) $db->query('SELECT canonical_json FROM sv_weight_version')->fetchColumn(),
            true, 512, JSON_THROW_ON_ERROR);
        $weight = (float) $baseline['parameters']['P01']['weight'];
        $cases = [
            ['W-03 negative weight','weight',-1],
            ['W-03 total 99.99','weight',$weight - 0.01],
            ['W-03 total 100.01','weight',$weight + 0.01],
            ['W-04 score -1','score_low',-1],
            ['W-04 score 101','score_high',101],
            ['W-04 equal scores','score_medium',$baseline['parameters']['P01']['score_low']],
            ['W-04 descending scores','score_low',(float) $baseline['parameters']['P01']['score_medium'] + 1],
        ];
        $start = (new DateTimeImmutable('+10 minutes', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
        foreach ($cases as [$label, $field, $value]) {
            $db->exec('DELETE FROM vessel_risk_config_versions');
            $db->exec('INSERT INTO vessel_risk_config_versions SELECT * FROM sv_weight_version');
            $db->exec('DELETE FROM vessel_risk_parameter_configs');
            $db->exec('INSERT INTO vessel_risk_parameter_configs SELECT * FROM sv_weight_parameters');
            $payload = $baseline;
            $payload['parameters']['P01'][$field] = $value;
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $update = $db->prepare('UPDATE vessel_risk_config_versions SET canonical_json=?,canonical_sha256=? WHERE id=7');
            $update->execute([$json, hash('sha256', $json)]);
            $column = $field === 'weight' ? 'weight_bp' : $field;
            $update = $db->prepare("UPDATE vessel_risk_parameter_configs SET $column=? WHERE version_id=7 AND parameter_code='P01'");
            $update->execute([$field === 'weight' ? (int) round($value * 100) : $value]);
            try {
                $service->publish(7, $draft['revision'], $start, 1000101, 'TEST: invalid publish');
            } catch (InvalidArgumentException $e) {
                if (!str_starts_with($e->getMessage(), 'Invalid configuration:')) {
                    throw $e;
                }
                echo "PASS: $label cannot be published\n";
                continue;
            }
            throw new LogicException("$label was published.");
        }
    } finally {
        $db->exec('DROP TEMPORARY TABLE vessel_risk_parameter_configs');
        $db->exec('DROP TEMPORARY TABLE vessel_risk_config_versions');
    }
} finally {
    $db->exec('DROP TEMPORARY TABLE sv_weight_parameters');
    $db->exec('DROP TEMPORARY TABLE sv_weight_version');
}
if ($service->getVersion(7)['hash'] !== $draft['hash']) {
    throw new RuntimeException('Clone draft changed during temporary-table tests.');
}
echo "PASS: real clone draft remains unchanged\n";
