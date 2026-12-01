<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(1);
}
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskConfigurationService.php';

function vr_config_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function vr_config_reject(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        return;
    }
    throw new RuntimeException($message);
}

function vr_config_blocked(callable $fn, string $message): void
{
    try {
        $fn();
    } catch (PDOException $e) {
        if ($e->getCode() === '45000') {
            return;
        }
        throw $e;
    }
    throw new RuntimeException($message);
}

$options = getopt('', ['clone:', 'confirm-clone:']);
$name = $options['clone'] ?? '';
if (APP_ENV !== 'development' || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true)
    || !is_string($name) || !preg_match('/^urans_test_[a-z0-9_]{4,48}$/D', $name)
    || $name === DB_NAME || ($options['confirm-clone'] ?? null) !== $name) {
    fwrite(STDERR, "Pass --clone=urans_test_NAME --confirm-clone=urans_test_NAME for an isolated local clone\n");
    exit(1);
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
vr_config_check($db->query('SELECT DATABASE()')->fetchColumn() === $name, 'Unexpected database');
vr_config_check((int)$db->query('SELECT COUNT(*) FROM vessel_risk_config_versions')->fetchColumn() === 0, 'Clone must have no existing configuration versions');
$country = $db->query('SELECT id FROM ref_countries ORDER BY id LIMIT 1')->fetchColumn();
vr_config_check($country !== false, 'Clone requires a country');
$suffix = bin2hex(random_bytes(6));
$stmt = $db->prepare('INSERT INTO users (username,password_hash,role,country_id,is_active) VALUES (?,?,?,?,?)');
$actors = [];
foreach ([['superuser', 1], ['superuser', 0], ['inspector', 1]] as $i => $attributes) {
    $stmt->execute(['vrtest_' . $suffix . '_' . $i, 'not-a-login', $attributes[0], $country, $attributes[1]]);
    $actors[] = (int)$db->lastInsertId();
}
$largeActor = 3000000000;
$stmt = $db->prepare('INSERT INTO users (id,username,password_hash,role,country_id,is_active) VALUES (?,?,?,?,?,?)');
$stmt->execute([$largeActor, 'vrtest_' . $suffix . '_large', 'not-a-login', 'superuser', $country, 1]);
$service = new VesselRiskConfigurationService($db);
$payload = VesselRiskConfiguration::defaults();
$payload['baseline_date'] = '2020-01-01';
$reason = 'Isolated configuration validation';
vr_config_check($service->listVersions() === [], 'Service must not implicitly create a draft');
vr_config_reject(function () use ($service, $payload, $actors, $reason) { $service->createDraft($payload, $actors[1], $reason); }, 'Inactive actor accepted');
vr_config_reject(function () use ($service, $payload, $actors, $reason) { $service->createDraft($payload, $actors[2], $reason); }, 'Non-superuser accepted');
vr_config_check($service->listVersions() === [], 'Rejected action created a version');

$rollbackReason = 'vr-audit-rollback-' . $suffix;
$triggerName = 'vr_v2_test_fail_audit';
$triggerCheck = $db->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');
$triggerCheck->execute([$triggerName]);
vr_config_check((int)$triggerCheck->fetchColumn() === 0, 'Temporary audit test trigger already exists');
$counts = static function () use ($db): array {
    $result = [];
    foreach (['vessel_risk_configurations', 'vessel_risk_config_versions', 'vessel_risk_parameter_configs',
              'audit_logs', 'vessel_risk_config_audit_details'] as $table) {
        $result[$table] = (int)$db->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    }
    return $result;
};
$beforeFailure = $counts();
$db->exec("CREATE TRIGGER `$triggerName` BEFORE INSERT ON vessel_risk_config_audit_details FOR EACH ROW
    BEGIN IF NEW.change_reason = " . $db->quote($rollbackReason) . " THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='VR_TEST_AUDIT_FAILURE';
    END IF; END");
try {
    $caught = false;
    try {
        $service->createDraft($payload, $actors[0], $rollbackReason);
    } catch (PDOException $e) {
        if ($e->getCode() !== '45000' || strpos($e->getMessage(), 'VR_TEST_AUDIT_FAILURE') === false) {
            throw $e;
        }
        $caught = true;
    }
    vr_config_check($caught && $counts() === $beforeFailure, 'Audit failure did not roll back all configuration and audit writes');
} finally {
    $db->exec("DROP TRIGGER `$triggerName`");
}

$id = $service->createDraft($payload, $largeActor, $reason);
$actorAudit = $db->query("SELECT a.user_id,d.actor_id FROM vessel_risk_config_audit_details d JOIN audit_logs a ON a.id=d.audit_log_id WHERE d.config_version_id=$id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
vr_config_check($actorAudit['user_id'] === null && (string)$actorAudit['actor_id'] === (string)$largeActor, 'Large actor ID was narrowed or lost');
$version = $service->getVersion($id);
vr_config_check($version['status'] === 'DRAFT' && $version['revision'] === 1 && $version['hash'] === VesselRiskConfiguration::hash($payload), 'Draft round trip failed');
vr_config_check((int)$db->query("SELECT COUNT(*) FROM vessel_risk_parameter_configs WHERE version_id=$id AND readiness_status='BLOCKED' AND source_policy_json='{}' AND readiness_evidence_json IS NULL")->fetchColumn() === 9, 'Readiness must remain blocked');

// These isolated fixtures are rolled back; the V1 and unrelated audit checks
// ensure the new guards do not alter existing behavior.
$db->beginTransaction();
try {
    $stmt = $db->prepare('INSERT INTO vessel_risk_configurations (code,name_th,name_en,created_by,created_at) VALUES (?,?,?,?,UTC_TIMESTAMP(6))');
    $stmt->execute(['guard_' . $suffix, 'Guard', 'Guard', $actors[0]]);
    $masterId = (int)$db->lastInsertId();
    vr_config_blocked(function () use ($db, $masterId) { $db->exec("DELETE FROM vessel_risk_configurations WHERE id=$masterId"); }, 'Empty configuration master deleted');

    $assessment = $db->prepare("INSERT INTO vessel_risk_assessments (notification_id,assessment_version,assessed_at,final_level,result_json) VALUES (?,?,UTC_TIMESTAMP(),'LOW','{}')");
    $assessment->execute([-1, 'LEGACY_TEST']);
    $legacy = (int)$db->lastInsertId();
    $assessment->execute([-1, 'VESSEL_WEIGHTED_V2']);
    $v2 = (int)$db->lastInsertId();
    vr_config_check($db->exec("UPDATE vessel_risk_assessments SET final_level='HIGH' WHERE id=$legacy") === 1, 'V1 update was blocked');
    vr_config_check($db->exec("DELETE FROM vessel_risk_assessments WHERE id=$legacy") === 1, 'V1 delete was blocked');
    vr_config_blocked(function () use ($db, $v2) { $db->exec("UPDATE vessel_risk_assessments SET final_level='HIGH' WHERE id=$v2"); }, 'V2 assessment updated');
    vr_config_blocked(function () use ($db, $v2) { $db->exec("DELETE FROM vessel_risk_assessments WHERE id=$v2"); }, 'V2 assessment deleted');
    $db->exec("INSERT INTO vessel_risk_assessment_parameters (assessment_id,parameter_code,weight_bp,detail_json) VALUES ($v2,'P01',1000,'{}')");
    $detail = (int)$db->lastInsertId();
    vr_config_blocked(function () use ($db, $detail) { $db->exec("UPDATE vessel_risk_assessment_parameters SET weight_bp=1 WHERE id=$detail"); }, 'V2 assessment detail updated');
    vr_config_blocked(function () use ($db, $detail) { $db->exec("DELETE FROM vessel_risk_assessment_parameters WHERE id=$detail"); }, 'V2 assessment detail deleted');

    $audit = $db->prepare('INSERT INTO audit_logs (action) VALUES (?)');
    foreach (['VR_CONFIG_TEST', 'VESSEL_RISK_V2_ASSESSED'] as $action) {
        $audit->execute([$action]);
        $header = (int)$db->lastInsertId();
        vr_config_blocked(function () use ($db, $header) { $db->exec("UPDATE audit_logs SET description='changed' WHERE id=$header"); }, 'V2 audit header updated');
        vr_config_blocked(function () use ($db, $header) { $db->exec("DELETE FROM audit_logs WHERE id=$header"); }, 'V2 audit header deleted');
    }
    $audit->execute(['UNRELATED_TEST']);
    $unrelated = (int)$db->lastInsertId();
    vr_config_check($db->exec("UPDATE audit_logs SET description='changed' WHERE id=$unrelated") === 1, 'Unrelated audit update blocked');
    vr_config_check($db->exec("DELETE FROM audit_logs WHERE id=$unrelated") === 1, 'Unrelated audit delete blocked');

    $vessel = $db->query('SELECT id FROM vessel_master ORDER BY id LIMIT 1')->fetchColumn();
    vr_config_check($vessel !== false, 'Clone requires a vessel for evidence guard test');
    $evidence = $db->prepare("INSERT INTO vessel_risk_evidence (kind,vessel_id,source_table,source_id,source_revision,known_at,captured_at,payload_json,sha256,provenance_json) VALUES (?,?,? ,?,?,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6),'{}',?,'{}')");
    vr_config_blocked(function () use ($evidence, $vessel, $suffix) {
        $evidence->execute(['INVALID_KIND', $vessel, 'test', $suffix, '1', str_repeat('0', 64)]);
    }, 'Invalid evidence kind accepted');
} finally {
    $db->rollBack();
}

$edited = $payload;
$edited['parameters']['P01']['weight'] = '14.75';
$edited['parameters']['P02']['weight'] = '10.25';
$edited['parameters']['P07']['abs_lower'] = '30.12345678';
$edited['final_medium_start'] = '25.12345678';
$service->saveDraft($id, 1, $edited, $actors[0], $reason);
$version = $service->getVersion($id);
vr_config_check($version['revision'] === 2 && $version['hash'] === VesselRiskConfiguration::hash($edited), 'Typed decimal round trip failed');
$count = count($service->history($id));
vr_config_reject(function () use ($service, $id, $edited, $actors, $reason) { $service->saveDraft($id, 1, $edited, $actors[0], $reason); }, 'Stale revision accepted');
vr_config_check(count($service->history($id)) === $count, 'Rejected update produced audit records');
$db->exec("UPDATE vessel_risk_parameter_configs SET weight_bp=weight_bp+1 WHERE version_id=$id AND parameter_code='P01'");
vr_config_reject(function () use ($service, $id) { $service->getVersion($id); }, 'Typed row tampering was not detected');
$db->exec("UPDATE vessel_risk_parameter_configs SET weight_bp=weight_bp-1 WHERE version_id=$id AND parameter_code='P01'");
$service->getVersion($id);
$firstStart = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+3 seconds');
$secondStart = $firstStart->modify('+30 seconds');
$thirdStart = $firstStart->modify('+60 seconds');
$format = static function (DateTimeImmutable $date): string { return $date->format('Y-m-d\TH:i:s.u\Z'); };
$service->publish($id, 2, $format($firstStart), $actors[0], $reason);
vr_config_reject(function () use ($service, $id, $edited, $actors, $reason) { $service->saveDraft($id, 2, $edited, $actors[0], $reason); }, 'Published draft edited');
vr_config_reject(function () use ($db, $id) { $db->exec("UPDATE vessel_risk_parameter_configs SET weight_bp=1 WHERE version_id=$id AND parameter_code='P01'"); }, 'Database permitted published parameter edit');
vr_config_reject(function () use ($db, $id) { $db->exec("DELETE FROM vessel_risk_config_versions WHERE id=$id"); }, 'Database permitted hard delete');
$second = $service->cloneDraft($id, $actors[0], $reason);
$third = $service->cloneDraft($id, $actors[0], $reason);
$service->publish($second, 1, $format($secondStart), $actors[0], $reason);
$service->publish($third, 1, $format($thirdStart), $actors[0], $reason);
vr_config_check($service->effectiveAt($format($secondStart))['id'] === $second, 'Half-open boundary did not select successor');
$service->archive($second, $actors[0], $reason);
vr_config_check($service->effectiveAt($format($secondStart))['id'] === $id, 'Withdrawn schedule did not restore predecessor');
vr_config_check($service->effectiveAt($format($thirdStart))['id'] === $third, 'Successor lost after withdrawal');
$service->archive($third, $actors[0], $reason);
vr_config_check($service->effectiveAt($format($thirdStart))['id'] === $id, 'Final withdrawal did not restore predecessor');
$delay = max(0, $firstStart->getTimestamp() - time() + 1);
sleep($delay);
vr_config_reject(function () use ($service, $id, $actors, $reason) { $service->archive($id, $actors[0], $reason); }, 'Active version archived without successor');
$fourth = $service->cloneDraft($id, $actors[0], $reason);
$service->publish($fourth, 1, $format($thirdStart), $actors[0], $reason);
$service->archive($id, $actors[0], $reason);
vr_config_check($service->effectiveAt($format($firstStart))['id'] === $id, 'Archived historical version not retrievable');
vr_config_check($service->effectiveAt($format($thirdStart))['id'] === $fourth, 'Archived predecessor displaced successor');
vr_config_check(count($service->history($id)) > $count, 'Structured lifecycle audit missing');
echo "PASS: guarded clone, authorization, draft/hash/revision, immutability, schedule, withdrawal and audit\n";
