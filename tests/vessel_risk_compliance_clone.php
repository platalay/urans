<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentV2Service.php';

function h($value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function t(string $group, string $key): string { return $GLOBALS['complianceStrings'][$key] ?? $key; }

$name = 'urans_test_v2_c01d57a4e621';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true) || VesselRiskFeature::LIVE_ENABLED) {
    throw new RuntimeException('Dedicated local clone with V2 Live OFF required.');
}
$connect = static function () use ($name): PDO {
    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false]);
    $db->exec("SET time_zone='+07:00'");
    if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Unexpected database.');
    return $db;
};
$db = $connect();
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
};
$original = (new VesselRiskConfigurationService($db))->getVersion(8);
$fixtureName = 'TEST: COLD PIT ' . bin2hex(random_bytes(5));
$db->prepare('INSERT INTO vessel_master(license_no,vessel_name) VALUES (?,?)')->execute([$fixtureName, $fixtureName]);
$vessel = (int) $db->lastInsertId();
$configurations = new VesselRiskConfigurationService($db);
$id = $configurations->cloneDraft(8, 1000101, $fixtureName);
$draft = $configurations->getVersion($id);
$payload = $draft['payload'];
$payload['baseline_date'] = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->modify('-30 days')->format('Y-m-d');
$configurations->saveDraft($id, $draft['revision'], $payload, 1000101, $fixtureName);
$draft = $configurations->getVersion($id);
$now = new DateTimeImmutable((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn(), new DateTimeZone('UTC'));
$effective = $now->modify('+3 seconds');
$configurations->publish($id, $draft['revision'], $effective->format('Y-m-d\TH:i:s.u\Z'), 1000101, $fixtureName);
sleep(4);
$check((new VesselRiskConfigurationService($db))->effectiveAt(gmdate('Y-m-d\TH:i:s\Z'))['id'] === $id
    && $configurations->getVersion(8)['hash'] === $original['hash'], 'Clone-only baseline version effective; original configuration hash unchanged');
$run = static function () use ($db, $vessel, $fixtureName): array {
    $token = bin2hex(random_bytes(16));
    $q = $db->prepare("INSERT INTO notifications(vessel_master_id,vessel_name,activity_type,notification_date,notification_time,
        remark,vessel_risk_revision,vessel_risk_reference_at)
        VALUES (?,?,'TRANSSHIPMENT',CURRENT_DATE(),'12:00:00',?,?,NOW(6))");
    $q->execute([$vessel, $fixtureName, $fixtureName, $token]);
    $id = (int) $db->lastInsertId();
    (new VesselRiskAssessmentV2Service($db))->startAfterCommit($id, 1000101);
    $q = $db->prepare('SELECT s.assessment_status,s.failure_code,s.request_snapshot_json,a.result_json
        FROM vessel_risk_status s LEFT JOIN vessel_risk_assessments a ON a.id=s.assessment_id WHERE s.notification_id=?');
    $q->execute([$id]);
    $row = $q->fetch();
    if (!$row || $row['assessment_status'] !== 'READY') throw new RuntimeException('Freeze/assessment failed: ' . ($row['failure_code'] ?? 'missing'));
    return [$id, json_decode($row['result_json'], true, 512, JSON_THROW_ON_ERROR), $row];
};
[$firstId, $first, $firstRow] = $run();
foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
    $check($first['parameters'][$code]['level'] === 'LOW'
        && $first['parameters'][$code]['reason_code'] === 'NO_RECORDED_HISTORY', "$code empty source is LOW through freeze");
}
$check($first['final_level'] === 'LOW' && $first['weighted_coverage'] == 80, 'Cold start does not require twelve months');
foreach (['th', 'en'] as $lang) {
    $GLOBALS['complianceStrings'] = require dirname(__DIR__) . '\\private\\lang\\' . $lang . '\\vessel_risk_configuration.php';
    $vessel_risk = $first;
    ob_start();
    require dirname(__DIR__) . '\\private\\shared\\vessel_risk_v2_panel.php';
    $html = ob_get_clean();
    foreach (VesselRiskConfiguration::CODES as $code) {
        $check(str_contains($html, $code . ' — ' . $GLOBALS['complianceStrings'][strtolower($code)]),
            "$lang frozen clone result displays $code");
    }
    $check(str_contains($html, $GLOBALS['complianceStrings']['reason_no_recorded_history'])
        && str_contains($html, $GLOBALS['complianceStrings']['low_warning'])
        && str_contains($html, $payload['baseline_date']), "$lang frozen clone result displays baseline and explanations");
}
$types = [];
foreach ($db->query('SELECT id,record_code FROM ref_compliance_record_types') as $row) $types[$row['record_code']] = (int) $row['id'];
$insert = static function (string $group, string $type, string $date, string $verification, ?string $case, array $flags = []) use ($db, $vessel, $types, $fixtureName): int {
    $q = $db->prepare('INSERT INTO vessel_compliance_records(vessel_master_id,record_type_id,record_group,record_date,
        record_status,verification_status,case_status,port_entry_denied_flag,vessel_detained_flag,license_revoked_flag,title,created_by)
        VALUES (?,?,?,?,"ACTIVE",?,?,?,?,?,?,1000101)');
    $q->execute([$vessel, $types[$type], $group, $date, $verification, $case,
        $flags['port'] ?? 0, $flags['detained'] ?? 0, $flags['revoked'] ?? 0, $fixtureName]);
    return (int) $db->lastInsertId();
};
$today = new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok'));
$insert('LEGAL_VIOLATION', 'ILLEGAL_FISHING', $today->modify('-8 months')->format('Y-m-d'), 'VERIFIED', 'CONVICTED');
$insert('ADMINISTRATIVE_ACTION', 'PORT_ENTRY_DENIED', $today->modify('-1 month')->format('Y-m-d'), 'VERIFIED', null, ['port' => 1]);
$insert('ABNORMAL_EVENT', 'DOCUMENT_DISCREPANCY', $today->modify('-14 months')->format('Y-m-d'), 'VERIFIED', null);
[, $second] = $run();
$check($second['parameters']['P01']['level'] === 'MEDIUM' && $second['parameters']['P03']['level'] === 'HIGH'
    && $second['parameters']['P02']['level'] === 'LOW' && $second['parameters']['P06']['level'] === 'LOW',
    'Real clone rows use recency and exclude denial from P02');
$q = $db->prepare('SELECT result_json FROM vessel_risk_assessments WHERE notification_id=?');
$q->execute([$firstId]);
$check($q->fetchColumn() === $firstRow['result_json'], 'New clone source rows do not alter the previous assessment');
$uncertainLegalId = $insert('LEGAL_VIOLATION', 'ILLEGAL_FISHING', $today->modify('-1 month')->format('Y-m-d'), 'VERIFIED', 'REPORTED');
[, $uncertainLegal] = $run();
$check($uncertainLegal['parameters']['P01']['level'] === null, 'Verified record with unconfirmed legal outcome is N/A');
$db->prepare("UPDATE vessel_compliance_records SET record_status='CANCELLED' WHERE id=? AND vessel_master_id=?")
    ->execute([$uncertainLegalId, $vessel]);
$insert('LEGAL_VIOLATION', 'ILLEGAL_FISHING', $today->modify('-1 month')->format('Y-m-d'), 'UNVERIFIED', 'REPORTED');
[, $third] = $run();
$check($third['parameters']['P01']['level'] === null && $third['parameters']['P01']['reason_code'] === 'EVENT_ADMISSIBILITY_UNCONFIRMED',
    'Unverified eligible history is N/A instead of LOW');
$insert('ADMINISTRATIVE_ACTION', 'OFFICIAL_WARNING', $today->modify('-2 months')->format('Y-m-d'), 'VERIFIED', null);
[, $fourth] = $run();
$check($fourth['parameters']['P02']['level'] === null, 'Potential cross-record administrative overlap stays N/A');
$detentionId = $insert('ADMINISTRATIVE_ACTION', 'VESSEL_DETAINED', $today->modify('-14 months')->format('Y-m-d'),
    'VERIFIED', null, ['detained' => 1]);
[, $noState] = $run();
$check($noState['parameters']['P04']['level'] === null, 'Detention history without current state is N/A');
$capture = new VesselRiskComplianceSource($db);
$db->beginTransaction();
try {
    $capture->capture($vessel);
    $time = VesselRiskEvaluatorV2::time((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn() . 'Z');
    $parameters = $capture->parameters($vessel, $time);
    $revision = $parameters['P04']['events'][0]['source_revision'];
} finally {
    $db->rollBack();
}
$statePayload = json_encode(['verified' => true, 'status' => 'DETAINED', 'record_revision' => $revision], JSON_THROW_ON_ERROR);
$q = $db->prepare("INSERT INTO vessel_risk_evidence(kind,vessel_id,source_table,source_id,source_revision,valid_from,valid_to,
    known_at,captured_at,payload_json,sha256,provenance_json)
    VALUES ('DETENTION_STATE',?,'vessel_compliance_records',?,?,?,DATE_ADD(NOW(6),INTERVAL 1 YEAR),NOW(6),NOW(6),?,?,?)");
$q->execute([$vessel, (string) $detentionId, 'TEST:detention', $today->modify('-13 months')->format('Y-m-d H:i:s'),
    $statePayload, hash('sha256', $statePayload), '{"evidence_id":"TEST:detention"}']);
$detentionEvidence = (int) $db->lastInsertId();
[, $detained] = $run();
$check($detained['parameters']['P04']['level'] === 'HIGH'
    && $detained['parameters']['P04']['reason_code'] === 'CONFIRMED_CURRENT_STATE',
    'Verified current detention forces HIGH despite an old event');
$unverifiedDetentionId = $insert('ADMINISTRATIVE_ACTION', 'VESSEL_DETAINED', $today->modify('-1 month')->format('Y-m-d'),
    'UNVERIFIED', null, ['detained' => 1]);
[$mixedId, $mixed, $mixedRow] = $run();
$check($mixed['parameters']['P04']['level'] === 'HIGH'
    && $mixed['parameters']['P04']['reason_code'] === 'CONFIRMED_CURRENT_STATE',
    'Verified mandatory override survives an unrelated unverified record');
$db->prepare("UPDATE vessel_compliance_records SET record_status='CANCELLED' WHERE id=? AND vessel_master_id=?")
   ->execute([$unverifiedDetentionId, $vessel]);
$statePayload = json_encode(['verified' => true, 'status' => 'RELEASED', 'record_revision' => $revision], JSON_THROW_ON_ERROR);
$q = $db->prepare("INSERT INTO vessel_risk_evidence(kind,vessel_id,source_table,source_id,source_revision,valid_from,valid_to,
   known_at,captured_at,supersedes_id,payload_json,sha256,provenance_json)
   VALUES ('DETENTION_STATE',?,'vessel_compliance_records',?,?,?,DATE_ADD(NOW(6),INTERVAL 1 YEAR),NOW(6),NOW(6),?,?,?,?)");
$q->execute([$vessel, (string) $detentionId, 'TEST:release', $today->modify('-1 day')->format('Y-m-d H:i:s'),
   $detentionEvidence, $statePayload, hash('sha256', $statePayload), '{"evidence_id":"TEST:release"}']);
[, $released] = $run();
$check($released['parameters']['P04']['level'] === 'LOW', 'Superseding release ends current detention override');
$q = $db->prepare("INSERT INTO vessel_risk_evidence(kind,vessel_id,source_table,source_id,source_revision,valid_from,valid_to,
    known_at,captured_at,payload_json,sha256,provenance_json)
    VALUES ('DETENTION_STATE',?,'vessel_compliance_records',?,'TEST:future',?,DATE_ADD(NOW(6),INTERVAL 1 YEAR),
        DATE_ADD(NOW(6),INTERVAL 1 DAY),DATE_ADD(NOW(6),INTERVAL 1 DAY),'{}',?, '{}')");
$q->execute([$vessel, (string) $detentionId, $today->modify('-1 day')->format('Y-m-d H:i:s'), hash('sha256', '{}')]);
[, $futureEvidence] = $run();
$check($futureEvidence['parameters']['P04']['level'] === 'LOW', 'Evidence known after T does not change current state');
$q = $db->prepare('SELECT result_json FROM vessel_risk_assessments WHERE notification_id=?');
$q->execute([$mixedId]);
$check($q->fetchColumn() === $mixedRow['result_json'], 'Release and cancellation do not rewrite the frozen override');
$revocationId = $insert('ADMINISTRATIVE_ACTION', 'LICENSE_REVOKED', $today->modify('-14 months')->format('Y-m-d'),
   'VERIFIED', null, ['revoked' => 1]);
$capture = new VesselRiskComplianceSource($db);
$db->beginTransaction();
try {
   $capture->capture($vessel);
   $time = VesselRiskEvaluatorV2::time((string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn() . 'Z');
   $parameters = $capture->parameters($vessel, $time);
   $revision = $parameters['P05']['events'][0]['source_revision'];
} finally {
   $db->rollBack();
}
$statePayload = json_encode(['verified' => true, 'status' => 'REVOKED_NO_VALID_REPLACEMENT',
   'replacement_checked' => true, 'record_revision' => $revision], JSON_THROW_ON_ERROR);
$q = $db->prepare("INSERT INTO vessel_risk_evidence(kind,vessel_id,source_table,source_id,source_revision,valid_from,valid_to,
   known_at,captured_at,payload_json,sha256,provenance_json)
   VALUES ('LICENSE_STATE',?,'vessel_compliance_records',?,?,?,DATE_ADD(NOW(6),INTERVAL 1 YEAR),NOW(6),NOW(6),?,?,?)");
$q->execute([$vessel, (string) $revocationId, 'TEST:revocation', $today->modify('-13 months')->format('Y-m-d H:i:s'),
   $statePayload, hash('sha256', $statePayload), '{"evidence_id":"TEST:revocation"}']);
$revocationEvidence = (int) $db->lastInsertId();
[, $revoked] = $run();
$check($revoked['parameters']['P05']['level'] === 'HIGH'
   && $revoked['parameters']['P05']['reason_code'] === 'CONFIRMED_CURRENT_STATE', 'Revocation without replacement forces HIGH');
$unverifiedRevocationId = $insert('ADMINISTRATIVE_ACTION', 'LICENSE_REVOKED',
   $today->modify('-1 month')->format('Y-m-d'), 'UNVERIFIED', null, ['revoked' => 1]);
[, $mixedRevocation] = $run();
$check($mixedRevocation['parameters']['P05']['level'] === 'HIGH', 'P05 override survives unrelated unverified history');
$db->prepare("UPDATE vessel_compliance_records SET record_status='CANCELLED' WHERE id=? AND vessel_master_id=?")
   ->execute([$unverifiedRevocationId, $vessel]);
$q = $db->prepare('INSERT INTO vessel_licenses(vessel_id,license_no,is_active,manual_deactivated,expiry_date) VALUES (?,?,1,0,?)');
$q->execute([$vessel, $fixtureName, $today->modify('+1 year')->format('Y-m-d')]);
$licenseId = (int) $db->lastInsertId();
$statePayload = json_encode(['verified' => true, 'status' => 'VALID_REPLACEMENT',
   'replacement_license_id' => $licenseId, 'record_revision' => $revision], JSON_THROW_ON_ERROR);
$q = $db->prepare("INSERT INTO vessel_risk_evidence(kind,vessel_id,source_table,source_id,source_revision,valid_from,valid_to,
   known_at,captured_at,supersedes_id,payload_json,sha256,provenance_json)
   VALUES ('LICENSE_STATE',?,'vessel_compliance_records',?,?,?,DATE_ADD(NOW(6),INTERVAL 1 YEAR),NOW(6),NOW(6),?,?,?,?)");
$q->execute([$vessel, (string) $revocationId, 'TEST:replacement', $today->modify('-1 day')->format('Y-m-d H:i:s'),
   $revocationEvidence, $statePayload, hash('sha256', $statePayload), '{"evidence_id":"TEST:replacement"}']);
[, $replacement] = $run();
$check($replacement['parameters']['P05']['level'] === 'LOW', 'Superseding verified replacement ends revocation override');
$insert('ADMINISTRATIVE_ACTION', 'PORT_ENTRY_DENIED', $today->modify('+1 day')->format('Y-m-d'),
    'VERIFIED', null, ['port' => 0]);
[, $future] = $run();
$check($future['parameters']['P03']['level'] === 'HIGH', 'A future event and its type/flag conflict do not affect T');
$conflictId = $insert('ADMINISTRATIVE_ACTION', 'PORT_ENTRY_DENIED', $today->modify('-2 months')->format('Y-m-d'),
    'VERIFIED', null, ['port' => 0]);
[, $conflict] = $run();
$check($conflict['parameters']['P03']['level'] === null, 'Current type/flag conflict is N/A');
$db->prepare("UPDATE vessel_compliance_records SET record_status='CANCELLED' WHERE id=? AND vessel_master_id=?")
    ->execute([$conflictId, $vessel]);
$reverseConflictId = $insert('ADMINISTRATIVE_ACTION', 'OFFICIAL_WARNING', $today->modify('-2 months')->format('Y-m-d'),
    'VERIFIED', null, ['port' => 1]);
[, $reverseConflict] = $run();
$check($reverseConflict['parameters']['P03']['level'] === null, 'Current flag/type conflict is N/A in both directions');
$db->prepare("UPDATE vessel_compliance_records SET record_status='CANCELLED' WHERE id=? AND vessel_master_id=?")
    ->execute([$reverseConflictId, $vessel]);
$writer = $connect();
$writer->exec('SET SESSION innodb_lock_wait_timeout=1');
$db->beginTransaction();
try {
    $adapter = new VesselRiskSourceAdapter($db);
    $adapter->prepareCurrent($vessel);
    $utc = (string) $db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
    $time = VesselRiskEvaluatorV2::time($utc . 'Z')->format('Y-m-d H:i:s.u');
    $q = $writer->prepare('INSERT INTO vessel_compliance_records(vessel_master_id,record_type_id,record_group,record_date,
        title,created_by,record_status,verification_status) VALUES (?,?,"ABNORMAL_EVENT",?,"TEST: blocked writer",1000101,"ACTIVE","VERIFIED")');
    try {
        $q->execute([$vessel, $types['DOCUMENT_DISCREPANCY'], $today->modify('-1 month')->format('Y-m-d')]);
        throw new RuntimeException('Concurrent insert was not blocked by capture.');
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) !== 1205) throw $e;
    }
    foreach ([
        ['UPDATE vessel_compliance_records SET title=? WHERE id=?', ['TEST: blocked update', $detentionId]],
        ['UPDATE ref_compliance_record_types SET record_code=record_code WHERE id=?', [$types['VESSEL_DETAINED']]],
        ["INSERT INTO vessel_licenses(vessel_id,license_no) VALUES (?,?)", [$vessel, 'TEST: blocked license']],
        ["INSERT INTO vessel_risk_evidence(kind,vessel_id,source_table,source_id,source_revision,known_at,captured_at,payload_json,sha256,provenance_json) VALUES ('DETENTION_STATE',?,'vessel_compliance_records',?,'TEST:blocked',NOW(6),NOW(6),'{}',?,'{}')",
            [$vessel, (string) $detentionId, hash('sha256', '{}')]],
    ] as [$sql, $args]) {
        try {
            $writer->prepare($sql)->execute($args);
            throw new RuntimeException('Concurrent mutation was not blocked: ' . $sql);
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) !== 1205) throw $e;
        }
    }
    $locked = $adapter->preparedBundle($vessel, $time);
    $check($locked['parameters']['P06']['events'][0]['event_at'] === $today->modify('-14 months')->format('Y-m-d') . ' 00:00:00',
        'Concurrent insert cannot enter the frozen source after T');
} finally {
    if ($db->inTransaction()) $db->rollBack();
}
$q->execute([$vessel, $types['DOCUMENT_DISCREPANCY'], $today->modify('-1 month')->format('Y-m-d')]);
$lateRecordId = (int) $writer->lastInsertId();
[, $afterCommit] = $run();
$check($afterCommit['parameters']['P06']['level'] === 'HIGH',
    'A later committed insert is picked up by a new assessment, not the previous capture');
$mode = (string) $db->query('SELECT @@SESSION.sql_mode')->fetchColumn();
try {
    $db->exec("SET SESSION sql_mode=''");
    $db->prepare("UPDATE vessel_compliance_records SET updated_at='0000-00-00 00:00:00' WHERE id=? AND vessel_master_id=?")
        ->execute([$lateRecordId, $vessel]);
} finally {
    $db->exec('SET SESSION sql_mode=' . $db->quote($mode));
}
[, $invalidTime] = $run();
$check($invalidTime['parameters']['P06']['level'] === null, 'Invalid source timestamp gives N/A rather than failing the assessment');
$q = $db->prepare("INSERT INTO vessel_risk_evidence(kind,vessel_id,source_table,source_id,source_revision,valid_from,valid_to,
    known_at,captured_at,payload_json,sha256,provenance_json)
    VALUES ('LICENSE_STATE',?,'vessel_compliance_records',?,'TEST:tampered',?,DATE_ADD(NOW(6),INTERVAL 1 YEAR),
        NOW(6),NOW(6),? ,?,?)");
$q->execute([$vessel, (string) $revocationId, $today->modify('-1 day')->format('Y-m-d H:i:s'), $statePayload,
    str_repeat('0', 64), '{"evidence_id":"TEST:tampered"}']);
[, $tampered] = $run();
$check($tampered['parameters']['P05']['level'] === null, 'Tampered current lifecycle evidence fails closed');
echo "PASS: fixture and clone-only configuration remain in $name; V2 Live remains OFF\n";
