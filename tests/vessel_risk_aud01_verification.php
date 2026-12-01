<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskPreviewService.php';

$name = 'urans_test_v2_5d060dc98446';
$root = realpath($argv[2] ?? '');
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost','127.0.0.1'], true) || !$root || !is_file($root . '\\fixture.json')) {
    throw new RuntimeException('The explicitly authorized clone HTTP fixture is required.');
}
$manifest = json_decode(file_get_contents($root . '\\fixture.json'), true, 512, JSON_THROW_ON_ERROR);
if (($manifest['database'] ?? '') !== $name) {
    throw new RuntimeException('Unexpected fixture database.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) {
    throw new RuntimeException('Unexpected database.');
}
$sourceReason = 'TEST: PRE-03 and SIM-03 synthetic verification';
$q = $db->prepare("SELECT record_id FROM audit_logs WHERE action='VR_CONFIG_CREATED' AND description=?");
$q->execute([$sourceReason]);
$previewDraft = (int) $q->fetchColumn();
$q = $db->prepare("SELECT r.id FROM vessel_risk_preview_runs r JOIN audit_logs a ON a.record_id=r.id
    WHERE r.draft_version_id=? AND a.action='VR_PREVIEW_CREATED' AND a.description=?");
$q->execute([$previewDraft,$sourceReason . ' varied']);
$runId = (int) $q->fetchColumn();
if (!$previewDraft || !$runId) {
    throw new RuntimeException('Varied synthetic preview fixture required.');
}
foreach (['vessel_risk_configurations','vessel_risk_config_versions','vessel_risk_parameter_configs',
    'vessel_risk_config_audit_details','vessel_risk_preview_runs','audit_logs'] as $i => $table) {
    $staging = 'sv_aud01_' . $i;
    $db->exec("CREATE TEMPORARY TABLE `$staging` LIKE `$table`");
    $db->exec("INSERT INTO `$staging` SELECT * FROM `$table`");
    $db->exec("CREATE TEMPORARY TABLE `$table` LIKE `$staging`");
    $db->exec("INSERT INTO `$table` SELECT * FROM `$staging`");
}
$actor = (int) $manifest['users']['superuser'];
$service = new VesselRiskConfigurationService($db);
$preview = new VesselRiskPreviewService($db, null, dirname($root) . '\\v2_preview_inputs');
$reason = 'TEST: AUD-01 temporary lifecycle';
$baseline = $service->effectiveAt(gmdate('Y-m-d\TH:i:s\Z'));
$previewVersion = $service->getVersion($previewDraft);
$sourceRun = $preview->getRun($runId);
if ($previewVersion['hash'] !== $sourceRun['draft_hash']) {
    $service->saveDraft($previewDraft,$previewVersion['revision'],
        $sourceRun['input_manifest']['configuration_snapshots']['draft']['payload'],$actor,$reason . ' restore test fixture');
    $previewVersion = $service->getVersion($previewDraft);
    if ($previewVersion['hash'] !== $sourceRun['draft_hash']) {
        throw new RuntimeException('Unable to restore the synthetic preview configuration in temporary tables.');
    }
    $q = $db->prepare('UPDATE vessel_risk_preview_runs SET draft_revision=? WHERE id=?');
    $q->execute([$previewVersion['revision'],$runId]);
}
$preview->applyThresholds($runId,$previewDraft,$previewVersion['revision'],$actor,$reason . ' apply');
$applied = $service->getVersion($previewDraft);
if ((float) $applied['payload']['parameters']['P07']['abs_lower'] <= 100
    || (float) $applied['payload']['parameters']['P07']['abs_upper'] <= (float) $applied['payload']['parameters']['P07']['abs_lower']) {
    throw new RuntimeException('PRE-03 thresholds above 100 were capped or not applied.');
}
echo "PASS: PRE-03 distinct synthetic thresholds above 100 apply to test draft without capping\n";
$payload = VesselRiskConfiguration::defaults();
$payload['baseline_date'] = '2020-01-01';
$draft = $service->createDraft($payload,$actor,$reason . ' create');
$version = $service->getVersion($draft);
$payload = $version['payload'];
$payload['parameters']['P01']['score_low'] = 1;
$service->saveDraft($draft,$version['revision'],$payload,$actor,$reason . ' update');
$version = $service->getVersion($draft);
$future = (new DateTimeImmutable('+1 hour', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z');
$service->publish($draft,$version['revision'],$future,$actor,$reason . ' publish');
$service->archive($baseline['id'],$actor,$reason . ' archive');
$service->archive($draft,$actor,$reason . ' withdraw');
$expect = [
    'VR_CONFIG_CREATED'=>[$draft,' create'],
    'VR_DRAFT_UPDATED'=>[$draft,' update'],
    'VR_THRESHOLDS_APPLIED_TO_DRAFT'=>[$previewDraft,' apply'],
    'VR_CONFIG_PUBLISHED'=>[$draft,' publish'],
    'VR_CONFIG_ARCHIVED'=>[$baseline['id'],' archive'],
    'VR_SCHEDULE_WITHDRAWN'=>[$draft,' withdraw'],
];
$query = $db->prepare('SELECT a.id,a.user_id,a.username,a.role,a.action,a.target_table,a.record_id,a.description,a.created_at,
    d.config_version_id,d.actor_id,d.parameter_code,d.field_path,d.old_json,d.new_json,d.change_reason,d.before_hash,d.after_hash
    FROM audit_logs a JOIN vessel_risk_config_audit_details d ON d.audit_log_id=a.id WHERE a.action=? AND d.config_version_id=?
    AND d.change_reason LIKE ?');
foreach ($expect as $action => [$versionId,$suffix]) {
    $query->execute([$action,$versionId,$reason . $suffix . '%']);
    $rows = $query->fetchAll();
    if (!$rows) {
        throw new RuntimeException("AUD-01 missing $action structured audit.");
    }
    foreach ($rows as $row) {
        if ((int) $row['actor_id'] !== $actor || (int) $row['user_id'] !== $actor || !$row['username']
            || $row['role'] !== 'superuser' || (int) $row['record_id'] !== $versionId
            || $row['target_table'] !== 'vessel_risk_config_versions' || !$row['created_at']
            || $row['field_path'] === '' || $row['old_json'] === null || $row['new_json'] === null
            || !str_starts_with($row['change_reason'], $reason . $suffix)) {
            throw new RuntimeException("AUD-01 incomplete $action structured audit.");
        }
    }
    if (in_array($action, ['VR_DRAFT_UPDATED','VR_THRESHOLDS_APPLIED_TO_DRAFT'], true)
        && !array_filter($rows, static fn(array $r): bool => $r['parameter_code'] !== null)) {
        throw new RuntimeException("AUD-01 missing parameter-level $action detail.");
    }
    if ($action === 'VR_DRAFT_UPDATED' || $action === 'VR_THRESHOLDS_APPLIED_TO_DRAFT') {
        $field = $action === 'VR_DRAFT_UPDATED' ? 'payload.parameters.P01.score_low' : 'payload.parameters.P07.abs_lower';
        $matches = array_values(array_filter($rows, static fn(array $r): bool => $r['field_path'] === $field));
        if (count($matches) !== 1 || !$matches[0]['before_hash'] || !$matches[0]['after_hash']
            || $matches[0]['before_hash'] === $matches[0]['after_hash']
            || (float) json_decode($matches[0]['old_json'],true,512,JSON_THROW_ON_ERROR)
                === (float) json_decode($matches[0]['new_json'],true,512,JSON_THROW_ON_ERROR)) {
            throw new RuntimeException("AUD-01 incorrect $action field values or hashes.");
        }
    }
    echo "PASS: AUD-01 $action actor, version, fields, old/new, reason and timestamp\n";
}
echo "PASS: AUD-01 lifecycle ran only in temporary clone tables\n";
