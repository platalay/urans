<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/database/ActiveRecord.php';
require_once dirname(__DIR__) . '/private/models/Auditlog.php';
require_once dirname(__DIR__) . '/private/classes/Audit.php';
require_once dirname(__DIR__) . '/private/classes/VesselRiskAssessmentService.php';

function vr_check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function vr_seed(PDO $db, string $table, array $values): void
{
    $query = $db->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', array_keys($values)) . '`) VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')');
    $query->execute(array_values($values));
}

foreach ([0 => 'LOW', 49 => 'LOW', 50 => 'MEDIUM', 74 => 'MEDIUM', 75 => 'HIGH', 100 => 'HIGH'] as $score => $level) {
    vr_check(VesselRiskAssessmentService::level($score) === $level, 'Boundary level failed.');
}
vr_check(VesselRiskAssessmentService::level(49.9999) === 'LOW' && VesselRiskAssessmentService::level(74.9999) === 'MEDIUM', 'Unrounded boundary failed.');
vr_check(VesselRiskAssessmentService::percentile(0, [0, 0, 1, 2]) === 25.0, 'Tie midrank failed.');
vr_check(VesselRiskAssessmentService::percentile(2, [0, 0, 1, 2]) === 87.5, 'High midrank failed.');
vr_check(VesselRiskAssessmentService::percentile(0, [0]) === 50.0 && VesselRiskAssessmentService::level(50.0) === 'MEDIUM', 'Single-vessel midrank failed.');
$contract = ['features' => ['legal_violation_count_12m', 'administrative_action_count_12m', 'vessel_detained_count_24m', 'license_revoked_count_24m', 'abnormal_event_count_6m']];
$notification = ['id' => 1, 'vessel_master_id' => 1, 'notification_date' => '2026-03-31', 'notification_time' => '10:00:00'];
$none = VesselRiskAssessmentService::calculate($notification, [1, 2], [], [], $contract);
vr_check($none['overall_score'] === null && $none['final_level'] === 'INSUFFICIENT_DATA', 'Missing data became a score.');
$unlinked = $notification;
$unlinked['vessel_master_id'] = null;
vr_check(VesselRiskAssessmentService::calculate($unlinked, [1, 2], [], [], [])['final_level'] === 'MEDIUM', 'RB-001 failed without percentile data.');
foreach (['WARN' => 'MEDIUM', 'HIGH' => 'HIGH'] as $severity => $level) {
    $flags = [['id' => 1, 'vessel_id' => 1, 'is_active' => 1, 'dqf_code' => 'DQF-003', 'severity' => $severity]];
    vr_check(VesselRiskAssessmentService::calculate($notification, [1, 2], [], $flags, [])['final_level'] === $level, 'Vessel DQF override failed.');
    $flags[0]['dqf_code'] = 'TRANSSHIPMENT-WEIGHT';
    vr_check(VesselRiskAssessmentService::calculate($notification, [1, 2], [], $flags, [])['final_level'] === 'INSUFFICIENT_DATA', 'Unrelated DQF affected Vessel Risk.');
}
$records = [];
foreach ([1 => '2025-03-31', 2 => '2025-03-30'] as $id => $date) {
    $records[] = ['id' => $id, 'vessel_master_id' => $id, 'record_status' => 'ACTIVE', 'record_date' => $date, 'record_group' => 'LEGAL_VIOLATION', 'vessel_detained_flag' => 0, 'license_revoked_flag' => 0];
}
$score = VesselRiskAssessmentService::calculate($notification, [1, 2], $records, [], $contract);
vr_check($score['parameters'][3]['value'] === 1 && $score['parameters'][3]['score'] === 75.0, 'Published month lookback boundary failed.');
vr_check(abs($score['overall_score'] - array_sum(array_column(array_filter($score['parameters'], static fn(array $p): bool => $p['score'] !== null), 'score')) / 5) < 1e-10, 'Equal-weight mean failed.');
$notification['notification_date'] = '2024-03-31';
$records[0]['record_date'] = '2024-02-29';
$records[1]['record_date'] = '2024-03-31';
$month = VesselRiskAssessmentService::calculate($notification, [1, 2], $records, [], $contract);
vr_check(count($month['parameters'][3]['reference_values']) === 1, 'Same-day future outcome leaked.');
echo "PASS: exact score boundaries, midrank ties, equal weighting, N/A, independence of rule overrides, vessel-only DQF and lookback cutoff\n";

vr_check(PHP_SAPI === 'cli' && APP_ENV === 'development' && in_array(DB_HOST, ['localhost', '127.0.0.1'], true), 'Local CLI only.');
$name = 'urans_test_status_' . bin2hex(random_bytes(6));
$options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
$admin = new PDO('mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, $options);
$global = $admin->query('SELECT @@GLOBAL.sql_mode')->fetchColumn();
$source = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, $options);
$artifactHashes = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/storage/ml', FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->isFile()) {
        $artifactHashes[$file->getPathname()] = hash_file('sha256', $file->getPathname());
    }
}
$admin->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, $options);
try {
    foreach ($source->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $db->exec('CREATE TABLE `' . $table . '` LIKE `' . DB_NAME . '`.`' . $table . '`');
        $db->exec('INSERT INTO `' . $table . '` SELECT * FROM `' . DB_NAME . '`.`' . $table . '`');
    }
    foreach (['20261130_vessel_risk_assessments.sql', '20261130_vessel_risk_status.sql'] as $file) {
        $migration = file_get_contents(dirname(__DIR__) . '/private/database/migrations/' . $file);
        $db->exec($migration);
        $db->exec($migration);
    }
    $db->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
    $db->exec("SET time_zone='+07:00'");
    foreach (['2026-03-31', '2024-08-31', '2026-08-31', '2025-08-31'] as $date) {
        $cutoff = $db->query('SELECT DATE_SUB(' . $db->quote($date) . ', INTERVAL 6 MONTH)')->fetchColumn();
        $row = ['id' => 1, 'vessel_master_id' => 1, 'record_status' => 'ACTIVE', 'record_date' => $cutoff, 'record_group' => 'ABNORMAL_EVENT', 'vessel_detained_flag' => 0, 'license_revoked_flag' => 0];
        $old = $row;
        $old['record_date'] = (new DateTimeImmutable($cutoff))->modify('-1 day')->format('Y-m-d');
        $atBoundary = VesselRiskAssessmentService::calculate(['id' => 1, 'vessel_master_id' => 1, 'notification_date' => $date], [1], [$row, $old], [], $contract);
        vr_check($atBoundary['parameters'][8]['value'] === 1, 'MySQL month-end/leap-year lookback differs.');
    }
    ActiveRecord::set_database($db);
    $_SESSION = [];
    $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
    for ($i = 1; $i <= 9; $i++) {
        vr_seed($db, 'vessel_master', ['id' => 1000000 + $i, 'vessel_name' => 'Status fixture ' . $i, 'registry_id' => 'STATUS-REG-' . $i, 'license_no' => 'STATUS-LIC-' . $i, 'vessel_type' => 'Carrier', 'flag_country' => 'MYANMAR', 'is_active' => 1]);
        vr_seed($db, 'vessel_licenses', ['id' => 1000000 + $i, 'vessel_id' => 1000000 + $i, 'license_no' => 'STATUS-LIC-' . $i, 'is_active' => 1, 'expiry_date' => '2030-12-31']);
    }
    vr_seed($db, 'notifications', ['id' => 1000001, 'vessel_master_id' => 1000001, 'vessel_name' => 'Status fixture 1', 'notification_date' => $today, 'notification_time' => '10:00:00', 'activity_type' => 'TRANSSHIPMENT', 'risk_status' => 'LOW', 'risk_assessed_at' => '2026-01-01 10:00:00']);
    vr_seed($db, 'vessel_compliance_records', ['vessel_master_id' => 1000001, 'record_type_id' => 1, 'record_group' => 'LEGAL_VIOLATION', 'record_date' => (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d'), 'title' => 'Isolated Vessel Risk history', 'created_by' => 1]);
    $before = $db->query('SELECT * FROM notifications WHERE id=1000001')->fetch();
    $service = new VesselRiskAssessmentService($db);
    $pending = static function () use ($db, $service): string {
        $db->beginTransaction();
        $db->query('SELECT id FROM notifications WHERE id=1000001 FOR UPDATE')->fetchColumn();
        $token = $service->markPending(1000001);
        $db->commit();
        return $token;
    };
    $start = hrtime(true);
    $first = $service->assessAndStore(1000001, null, $pending());
    $ms = (hrtime(true) - $start) / 1e6;
    vr_check($first['available_parameters'] === 5 && $first['parameters'][0]['score'] === null, 'Real published feature contract or missing-data policy failed.');
    $after = $db->query('SELECT * FROM notifications WHERE id=1000001')->fetch();
    unset($before['vessel_risk_revision'], $after['vessel_risk_revision']);
    vr_check($before === $after, 'Vessel Risk overwrote existing Notification/Transshipment Risk.');
    $stored = $service->current(1000001)['result'];
    vr_check(abs($stored['overall_score'] - $first['overall_score']) < 1e-10, 'Persisted result differs.');
    $db->exec("UPDATE notifications SET risk_status='HIGH',risk_assessed_at=NOW() WHERE id=1000001");
    $db->exec("INSERT INTO notification_port(notification_id,port_order,port_id) VALUES(1000001,1,1)");
    $db->exec("INSERT INTO notification_preliminary_weight(notification_id,assessment_date,excess_percent) VALUES(1000001,CURDATE(),999)");
    $db->exec("INSERT INTO notification_species(notification_id,species_id) VALUES(1000001,1)");
    $db->exec("INSERT INTO notification_importer(notification_id,importer_order,person_id) VALUES(1000001,1,1)");
    $second = $service->assessAndStore(1000001, null, $pending());
    foreach (['parameters', 'overall_score', 'percentile_level', 'rule_level', 'final_level'] as $key) {
        vr_check($first[$key] === $second[$key], 'Transshipment data changed Vessel Risk: ' . $key);
    }
    vr_check($stored['parameters'] === $service->current(1000001)['result']['parameters'], 'New data rewrote old Vessel Risk evidence.');
    $count = (int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn();
    $token = $pending();
    $db->exec("CREATE TRIGGER vr_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Isolated Vessel Risk audit failure'");
    try {
        $service->attempt(1000001, null, $token);
    } finally {
        $db->exec('DROP TRIGGER vr_audit_failure');
    }
    vr_check($count === (int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn(), 'Audit failure did not roll back assessment.');
    vr_check($service->current(1000001) === ['status' => 'FAILED', 'result' => null], 'Failed assessment exposed an old result.');
    $oldToken = $pending();
    $newToken = $pending();
    vr_check($service->assessAndStore(1000001, null, $oldToken) === null, 'Superseded assessment was not skipped.');
    vr_check($service->current(1000001)['status'] === 'PENDING', 'Superseded request changed current status.');
    $service->attempt(1000001, null, $newToken);
    vr_check($service->current(1000001)['status'] === 'READY', 'Current request did not complete.');
    vr_check($service->assessAndStore(1000001, null, $newToken) === null, 'Completed request was assessed twice.');
    $db->beginTransaction();
    try {
        $service->attempt(1000001, null, $newToken);
        throw new RuntimeException('Assessment accepted caller transaction.');
    } catch (LogicException $exception) {
        vr_check($db->inTransaction(), 'Caller transaction was changed.');
    }
    $db->rollBack();
    vr_check($count + 1 === (int) $db->query('SELECT COUNT(*) FROM vessel_risk_assessments')->fetchColumn(), 'Separate transaction guard failed.');
    vr_check($admin->query('SELECT @@GLOBAL.sql_mode')->fetchColumn() === $global, 'Global SQL mode changed.');
    foreach ($artifactHashes as $file => $hash) {
        vr_check(hash_file('sha256', $file) === $hash, 'Original ML artifact changed: ' . basename($file));
    }
    echo "PASS: isolated strict MySQL, repeatable migrations, separate snapshots, independent inputs, audit failure, stale-token guard and separate transaction enforcement\n";
    echo 'PASS: MySQL month-end/leap-year date boundaries and unchanged ', count($artifactHashes), " ML artifact file hashes\n";
    echo 'ASSESSMENT_MS ', number_format($ms, 2), "\nTEST_DATABASE ", $name, "\n";
} finally {
    if (!in_array('--keep', $argv, true)) {
        $admin->exec('DROP DATABASE `' . $name . '`');
    }
}
