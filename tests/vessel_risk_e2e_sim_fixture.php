<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskFeature.php';

// Clone-only simulated events for the Vessel Risk V2 end-to-end browser test.
// MEDIUM vessel: events older than 6 months; HIGH vessel: recent events;
// OVERRIDE vessel: detained record plus confirmed-current DETENTION_STATE evidence.
$name = 'urans_test_v2_c01d57a4e621';
if (PHP_SAPI !== 'cli' || APP_ENV !== 'development' || ($argv[1] ?? '') !== $name || $name === DB_NAME
    || !in_array(DB_HOST, ['localhost', '127.0.0.1'], true) || VesselRiskFeature::LIVE_ENABLED) {
    throw new RuntimeException('Dedicated local clone with repository V2 Live OFF required.');
}
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false]);
$db->exec("SET time_zone='+07:00'");
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Unexpected database.');
if ((int) $db->query("SELECT COUNT(*) FROM vessel_compliance_records WHERE title LIKE 'SIM-TEST:%'")->fetchColumn() !== 0) {
    throw new RuntimeException('SIM-TEST fixtures already exist; do not duplicate them.');
}
$vessels = ['medium' => 529, 'high' => 533, 'override' => 534];
foreach ($vessels as $vessel) {
    $q = $db->prepare('SELECT COUNT(*) FROM vessel_master WHERE id=? AND deleted_at IS NULL AND is_active=1');
    $q->execute([$vessel]);
    if ((int) $q->fetchColumn() !== 1) throw new RuntimeException("Vessel $vessel not eligible.");
}
$insert = $db->prepare('INSERT INTO vessel_compliance_records
    (vessel_master_id, record_type_id, record_group, record_date, source_type, title,
     case_status, verification_status, record_status, port_entry_denied_flag, vessel_detained_flag, created_by)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,1000101)');
$rows = [];
$add = static function (int $vessel, int $type, string $group, string $date, ?string $caseStatus,
    int $denied, int $detained, string $label) use ($insert, $db, &$rows): int {
    $insert->execute([$vessel, $type, $group, $date, 'MANUAL',
        'SIM-TEST: ' . $label, $caseStatus, 'VERIFIED', 'ACTIVE', $denied, $detained]);
    $id = (int) $db->lastInsertId();
    $rows[] = ['vessel' => $vessel, 'id' => $id, 'label' => $label];
    return $id;
};
// MEDIUM vessel 529: events between 6 and 12 months before 2026-12-01
$add(529, 1, 'LEGAL_VIOLATION', '2026-04-10', 'CONVICTED', 0, 0, 'medium legal violation (simulated)');
$add(529, 11, 'ADMINISTRATIVE_ACTION', '2026-04-11', null, 1, 0, 'medium port entry denial (simulated)');
$add(529, 29, 'ABNORMAL_EVENT', '2026-04-12', null, 0, 0, 'medium abnormal event (simulated)');
// HIGH vessel 533: events within 6 months
$add(533, 1, 'LEGAL_VIOLATION', '2026-10-15', 'CONVICTED', 0, 0, 'high legal violation (simulated)');
$add(533, 11, 'ADMINISTRATIVE_ACTION', '2026-10-16', null, 1, 0, 'high port entry denial (simulated)');
$add(533, 29, 'ABNORMAL_EVENT', '2026-10-17', null, 0, 0, 'high abnormal event (simulated)');
// OVERRIDE vessel 534: detained record + confirmed-current DETENTION_STATE evidence
$detainedId = $add(534, 16, 'ADMINISTRATIVE_ACTION', '2026-09-10', null, 0, 1, 'detention order (simulated)');
// Recompute the source revision exactly as VesselRiskComplianceSource does.
$record = $db->prepare('SELECT id,vessel_master_id,record_type_id,record_group,record_date,
        record_status,verification_status,case_status,case_reference_no,source_reference_no,
        port_entry_denied_flag,vessel_detained_flag,license_revoked_flag,created_at,updated_at
    FROM vessel_compliance_records FORCE INDEX (idx_vrc_vessel_pit)
    WHERE vessel_master_id=? ORDER BY id');
$record->execute([534]);
$row = null;
foreach ($record->fetchAll() as $candidate) {
    if ((int) $candidate['id'] === $detainedId) $row = $candidate;
}
if ($row === null) throw new RuntimeException('Simulated detention record missing.');
$types = $db->query('SELECT id,record_group,record_code FROM ref_compliance_record_types ORDER BY id')->fetchAll();
$type = array_column($types, null, 'id')[$row['record_type_id']] ?? null;
if ($type === null) throw new RuntimeException('Detention record type missing.');
$revision = hash('sha256', json_encode([$row, $type], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
$payload = json_encode(['verified' => true, 'status' => 'DETAINED', 'record_revision' => $revision],
    JSON_THROW_ON_ERROR);
$provenance = json_encode(['evidence_id' => 'SIM-TEST-DETENTION-' . $detainedId,
    'note' => 'Simulated clone-only detention evidence for E2E override test'], JSON_THROW_ON_ERROR);
$evidence = $db->prepare("INSERT INTO vessel_risk_evidence
    (kind, vessel_id, source_table, source_id, source_revision, event_at, valid_from, valid_to,
     known_at, captured_at, supersedes_id, payload_json, sha256, provenance_json)
    VALUES ('DETENTION_STATE', 534, 'vessel_compliance_records', ?, ?, '2026-09-10 09:00:00.000000',
     '2026-09-10 09:00:00.000000', '2027-06-01 00:00:00.000000',
     DATE_SUB(NOW(6), INTERVAL 1 HOUR), DATE_SUB(NOW(6), INTERVAL 1 HOUR), NULL, ?, ?, ?)");
$evidence->execute([(string) $detainedId, $revision, $payload, hash('sha256', $payload), $provenance]);
$rows[] = ['vessel' => 534, 'id' => (int) $db->lastInsertId(), 'label' => 'detention evidence (simulated)'];
echo json_encode(['status' => 'READY', 'database' => $name, 'detained_record' => $detainedId,
    'record_revision' => $revision, 'rows' => $rows], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
