<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/private/config/config.php';
require_once dirname(__DIR__) . '/private/helpers/functions.php';
require_once dirname(__DIR__) . '/private/helpers/validation.php';
require_once dirname(__DIR__) . '/private/database/ActiveRecord.php';
require_once dirname(__DIR__) . '/private/models/Auditlog.php';
require_once dirname(__DIR__) . '/private/classes/Audit.php';
require_once dirname(__DIR__) . '/private/classes/VesselLicenseStatusService.php';
require_once dirname(__DIR__) . '/private/classes/PpsVesselMappingService.php';
require_once dirname(__DIR__) . '/private/helpers/audit_helper.php';

date_default_timezone_set('Asia/Bangkok');

function status_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function status_migrate(PDO $db, string $file): void
{
    foreach (explode(';', file_get_contents($file)) as $sql) {
        if (trim($sql) !== '') {
            $statement = $db->query($sql);
            if ($statement->columnCount() > 0) {
                $statement->fetchAll();
            }
            $statement->closeCursor();
        }
    }
}

function status_seed(PDO $db, string $table, array $values): void
{
    $keys = array_keys($values);
    $query = $db->prepare('INSERT INTO `' . $table . '` (`' . implode('`,`', $keys) . '`) VALUES (' . implode(',', array_fill(0, count($keys), '?')) . ')');
    $query->execute(array_values($values));
}

status_assert(PHP_SAPI === 'cli' && APP_ENV === 'development' && in_array(DB_HOST, ['localhost', '127.0.0.1'], true), 'Local CLI development only.');
$root = dirname(__DIR__);
$name = 'urans_test_status_' . bin2hex(random_bytes(6));
$admin = new PDO('mysql:host=' . DB_HOST . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$originalGlobalMode = $admin->query('SELECT @@GLOBAL.sql_mode')->fetchColumn();
$source = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . $name . ';charset=' . DB_CHARSET, DB_USER, DB_PASS, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false,
]);
$keep = in_array('--keep', $argv, true);
$backupIndex = array_search('--backup', $argv, true);
try {
    if ($backupIndex !== false) {
        $backup = $argv[$backupIndex + 1] ?? '';
        status_assert(is_file($backup), 'Backup does not exist.');
        $env = getenv();
        $env['MYSQL_PWD'] = DB_PASS;
        $process = proc_open(['C:\\xampp\\mysql\\bin\\mysql.exe', '--host=' . DB_HOST, '--user=' . DB_USER, '--binary-mode', $name], [
            0 => ['file', $backup, 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
        ], $pipes, null, $env);
        status_assert(is_resource($process), 'Restore could not start.');
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        status_assert(proc_close($process) === 0 && $stderr === '', 'Backup restore failed: ' . $stderr);
        $baselineFile = dirname($backup) . '/baseline.json';
        status_assert(is_file($baselineFile), 'Backup baseline.json is required for restoration verification.');
        $backupBaseline = json_decode(file_get_contents($baselineFile), true, 512, JSON_THROW_ON_ERROR);
        status_assert(hash_file('sha256', $backup) === $backupBaseline['backup_sha256'], 'Backup hash differs from captured baseline.');
        foreach ($backupBaseline['tables'] as $table => $baselineTable) {
            status_assert((int) $db->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() === $baselineTable['count'], 'Restored row count differs: ' . $table);
        }
        echo "PASS: full backup restored to isolated database; all table row counts match\n";
    } else {
        $db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach ($source->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $ddl = $source->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_NUM)[1];
            $ddl = str_replace('`' . DB_NAME . '`.', '`' . $name . '`.', $ddl);
            if ($table === 'vessel_licenses') {
                $ddl = preg_replace('/^  `manual_deactivated`[^\r\n]*\R/m', '', $ddl);
            }
            $db->exec($ddl);
        }
        $db->exec('SET FOREIGN_KEY_CHECKS=1');
    }
    $mode = $db->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $db->exec('SET SESSION sql_mode = ' . $db->quote($mode . ',STRICT_TRANS_TABLES'));
    $db->exec("SET time_zone = '+07:00'");
    status_assert(str_contains($db->query('SELECT @@SESSION.sql_mode')->fetchColumn(), 'STRICT_TRANS_TABLES'), 'Strict session required.');
    ActiveRecord::set_database($db);
    $_SESSION = [];
    $migration = $root . '/private/database/migrations/20261130_vessel_license_manual_deactivation.sql';
    $today = VesselLicenseStatusService::today();
    $yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
    $tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
    $boundary = ['manual_deactivated' => 0, 'expiry_date' => '2026-11-30'];
    foreach (['2026-11-30T16:59:59Z' => 1, '2026-11-30T17:00:00Z' => 0] as $instant => $expected) {
        $thaiDate = (new DateTimeImmutable($instant))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d');
        status_assert(VesselLicenseStatusService::resolveLicenseStatus($boundary, $thaiDate)['status'] === $expected, 'Thailand midnight boundary failed.');
    }
    echo "PASS: unchanged expiry across simulated Thailand midnight, including UTC date still unchanged\n";
    $base = 1000000;
    for ($i = 1; $i <= 9; $i++) {
        status_seed($db, 'vessel_master', [
            'id' => $base + $i, 'license_no' => 'STATUS-LIC-' . $i, 'vessel_name' => 'Status fixture ' . $i,
            'vessel_type' => 'Carrier', 'flag_country' => 'MYANMAR', 'registry_id' => 'STATUS-REG-' . $i,
            'length_m' => 30, 'width_m' => 5, 'gross_tonnage_gt' => 100, 'is_active' => 1,
        ]);
    }
    foreach ([1 => $yesterday, 2 => $today, 3 => $tomorrow, 4 => null, 5 => $tomorrow, 6 => $yesterday, 8 => $tomorrow, 9 => $tomorrow] as $i => $expiry) {
        status_seed($db, 'vessel_licenses', [
            'id' => $base + $i, 'vessel_id' => $base + $i, 'license_no' => 'STATUS-LIC-' . $i,
            'expiry_date' => $expiry, 'is_active' => $i === 5 ? 0 : 1,
        ]);
    }
    status_seed($db, 'vessel_licenses', [
        'id' => $base + 20, 'vessel_id' => $base + 6, 'license_no' => 'STATUS-MULTI', 'expiry_date' => $tomorrow, 'is_active' => 1,
    ]);
    status_migrate($db, $migration);
    status_assert((int) $db->query('SELECT manual_deactivated FROM vessel_licenses WHERE id=1000005')->fetchColumn() === 1, 'Legacy disabled license hold lost.');
    $auditStart = (int) $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    $start = hrtime(true);
    VesselLicenseStatusService::syncAll($db, 'strict_status_test');
    $firstMs = (hrtime(true) - $start) / 1e6;
    $state = static function (string $table, int $i) use ($db, $base): array {
        $query = $db->prepare('SELECT * FROM `' . $table . '` WHERE id=?');
        $query->execute([$base + $i]);
        return $query->fetch();
    };
    foreach ([1 => 0, 2 => 1, 3 => 1, 4 => 0, 5 => 0, 6 => 1, 7 => 0] as $i => $expected) {
        status_assert((int) $state('vessel_master', $i)['is_active'] === $expected, 'Vessel boundary/multi/no-license case ' . $i);
        if ($i !== 7 && $i !== 6) {
            status_assert((int) $state('vessel_licenses', $i)['is_active'] === $expected, 'License boundary case ' . $i);
        }
    }
    echo "PASS: yesterday/today/future/NULL, mixed licenses, no usable license, legacy holds\n";
    $beforeRepeat = $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    $repeatMs = [];
    for ($i = 0; $i < 5; $i++) {
        $start = hrtime(true);
        status_assert(VesselLicenseStatusService::syncAll($db, 'repeated_list') === ['updated' => 0], 'Repeat changed vessel status.');
        $repeatMs[] = (hrtime(true) - $start) / 1e6;
    }
    status_assert($beforeRepeat === $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn(), 'Duplicate Audit on unchanged state.');
    status_migrate($db, $migration);
    status_assert((int) $state('vessel_licenses', 1)['manual_deactivated'] === 0 && (int) $state('vessel_licenses', 5)['manual_deactivated'] === 1, 'Migration rerun confused expiry and suspension.');
    echo "PASS: repeated reconciliation and migration rerun are idempotent\n";
    VesselLicenseStatusService::setLicenseManualDeactivation($db, $base + 3, $base + 3, true);
    status_assert((int) $state('vessel_licenses', 3)['is_active'] === 0 && (int) $state('vessel_master', 3)['is_active'] === 0, 'Manual license hold failed.');
    VesselLicenseStatusService::setLicenseManualDeactivation($db, $base + 3, $base + 3, false);
    status_assert((int) $state('vessel_licenses', 3)['is_active'] === 1 && (int) $state('vessel_master', 3)['is_active'] === 1, 'License release failed.');
    VesselLicenseStatusService::setLicenseManualDeactivation($db, $base + 1, $base + 1, true);
    VesselLicenseStatusService::setLicenseManualDeactivation($db, $base + 1, $base + 1, false);
    status_assert((int) $state('vessel_licenses', 1)['is_active'] === 0, 'Release activated expired license.');
    VesselLicenseStatusService::setLicenseManualDeactivation($db, $base + 4, $base + 4, true);
    VesselLicenseStatusService::setLicenseManualDeactivation($db, $base + 4, $base + 4, false);
    status_assert((int) $state('vessel_licenses', 4)['is_active'] === 0, 'Release activated NULL expiry.');
    $licenseBefore = $state('vessel_licenses', 3);
    VesselLicenseStatusService::setManualDeactivation($db, true, $base + 3);
    VesselLicenseStatusService::syncForVessel($db, $base + 3, 'held_vessel');
    status_assert((int) $state('vessel_master', 3)['is_active'] === 0 && $licenseBefore === $state('vessel_licenses', 3), 'Vessel hold altered license or reopened vessel.');
    VesselLicenseStatusService::setManualDeactivation($db, false, $base + 3);
    status_assert((int) $state('vessel_master', 3)['is_active'] === 1, 'Vessel release failed.');
    $db->exec("UPDATE vessel_licenses SET expiry_date=" . $db->quote($tomorrow) . ' WHERE id IN (1000001,1000005)');
    VesselLicenseStatusService::syncForVessels($db, [$base + 1, $base + 5], 'renewal');
    status_assert((int) $state('vessel_licenses', 1)['is_active'] === 1 && (int) $state('vessel_master', 1)['is_active'] === 1, 'Renewal did not reactivate.');
    status_assert((int) $state('vessel_licenses', 5)['is_active'] === 0 && (int) $state('vessel_master', 5)['is_active'] === 0, 'Renewal erased manual hold.');
    $db->exec('UPDATE vessel_licenses SET expiry_date=' . $db->quote($yesterday) . ' WHERE id=1000008');
    status_assert(!VesselLicenseStatusService::hasActiveLicenseWithValidExpiry($db, $base + 8), 'Expiry without import accepted.');
    status_assert((int) $state('vessel_licenses', 8)['is_active'] === 0 && (int) $state('vessel_master', 8)['is_active'] === 0, 'Non-import gate did not reconcile both states.');
    echo "PASS: manual license/vessel holds and releases, renewal, held renewal and expiry without import\n";
    $db->exec('UPDATE vessel_licenses SET expiry_date=' . $db->quote($yesterday) . ' WHERE id=1000009');
    $beforeFailure = [$state('vessel_licenses', 9), $state('vessel_master', 9), $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()];
    $db->exec("CREATE TRIGGER status_test_audit_failure BEFORE INSERT ON audit_logs FOR EACH ROW BEGIN IF NEW.action='VESSEL_STATUS_AUTO_UPDATE' AND NEW.record_id=1000009 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic status audit failure'; END IF; END");
    try {
        VesselLicenseStatusService::syncForVessel($db, $base + 9, 'rollback_test');
        throw new LogicException('Expected Audit failure.');
    } catch (PDOException $exception) {
        status_assert(str_contains($exception->getMessage(), 'Synthetic status audit failure'), 'Unexpected rollback exception.');
    } finally {
        $db->exec('DROP TRIGGER status_test_audit_failure');
    }
    status_assert($beforeFailure === [$state('vessel_licenses', 9), $state('vessel_master', 9), $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()], 'License/vessel/Audit transaction did not roll back together.');
    $db->beginTransaction();
    VesselLicenseStatusService::syncForVessel($db, $base + 9, 'outer_transaction');
    status_assert($db->inTransaction(), 'Service committed caller transaction.');
    $db->rollBack();
    status_assert($beforeFailure === [$state('vessel_licenses', 9), $state('vessel_master', 9), $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn()], 'Caller rollback failed.');
    VesselLicenseStatusService::syncForVessel($db, $base + 9, 'finish_fixture');
    $audits = $db->query("SELECT action,target_table,record_id,description FROM audit_logs WHERE action IN ('VESSEL_STATUS_AUTO_UPDATE','VESSEL_LICENSE_STATUS_AUTO_UPDATE') ORDER BY id")->fetchAll();
    foreach ($audits as $audit) {
        $payload = json_decode($audit['description'], true, 512, JSON_THROW_ON_ERROR);
        status_assert($payload['system_generated'] === true && $payload['changes']['is_active']['old'] !== $payload['changes']['is_active']['new'] && (int) $audit['record_id'] > 0, 'Automatic Audit reference/old/new is incorrect.');
    }
    echo "PASS: real MySQL Audit trigger failure rolls back license, vessel and Audit; caller transaction ownership preserved\n";
    status_seed($db, 'pps_vessel_mapping', [
        'mapping_id' => $base + 1, 'source_vessel_name' => 'Status historical PPS',
        'source_registration_no' => 'STATUS-HISTORICAL', 'vessel_id' => $base + 9,
    ]);
    $mappingBefore = $db->query('SELECT * FROM pps_vessel_mapping WHERE mapping_id=1000001')->fetch();
    try {
        PpsVesselMappingService::changeMapping($db, $base + 1, $base + 8, 1, 'Inactive candidate must fail');
        throw new LogicException('PPS accepted inactive vessel.');
    } catch (DomainException $exception) {
        status_assert($exception->getMessage() === 'vessel_not_found', 'Unexpected PPS eligibility failure.');
    }
    status_assert($mappingBefore === $db->query('SELECT * FROM pps_vessel_mapping WHERE mapping_id=1000001')->fetch(), 'Rejected PPS change altered history.');
    PpsVesselMappingService::changeMapping($db, $base + 1, $base + 1, 1, 'Valid isolated status test');
    $mappingAfter = $db->query('SELECT * FROM pps_vessel_mapping WHERE mapping_id=1000001')->fetch();
    status_assert((int) $mappingAfter['vessel_id'] === $base + 1 && $mappingBefore['source_vessel_name'] === $mappingAfter['source_vessel_name'] && $mappingBefore['source_registration_no'] === $mappingAfter['source_registration_no'], 'PPS valid change lost original source identity.');
    echo "PASS: PPS rejects inactive candidates atomically, accepts active candidates and preserves source history\n";
    $currentCount = (int) $db->query("SELECT COUNT(*) FROM vessel_master WHERE deleted_at IS NULL AND flag_country='MYANMAR'")->fetchColumn();
    $db->beginTransaction();
    for ($i = $currentCount; $i < 1000; $i++) {
        $id = 2000000 + $i;
        status_seed($db, 'vessel_master', [
            'id' => $id, 'license_no' => 'STATUS-SCALE-' . $id, 'vessel_name' => 'Status scale ' . $id,
            'vessel_type' => 'Carrier', 'flag_country' => 'MYANMAR', 'registry_id' => 'STATUS-SCALE-' . $id,
        ]);
        status_seed($db, 'vessel_licenses', ['vessel_id' => $id, 'license_no' => 'STATUS-SCALE-' . $id, 'expiry_date' => $tomorrow]);
    }
    $db->commit();
    VesselLicenseStatusService::syncAll($db, 'scale_prepare');
    $scaleStart = hrtime(true);
    VesselLicenseStatusService::syncAll($db, 'scale_1000');
    $scaleMs = (hrtime(true) - $scaleStart) / 1e6;
    status_assert($scaleMs < 1000, 'Unchanged reconciliation of 1,000 vessels exceeded one second.');
    printf("PASS: 1,000-vessel unchanged reconciliation %.2f ms (threshold 1,000 ms)\n", $scaleMs);
    status_assert($originalGlobalMode === $admin->query('SELECT @@GLOBAL.sql_mode')->fetchColumn(), 'Global SQL mode changed.');
    printf("PASS: strict session only; first sync %.2f ms; unchanged sync min/mean/max %.2f/%.2f/%.2f ms\n", $firstMs, min($repeatMs), array_sum($repeatMs) / count($repeatMs), max($repeatMs));
    echo 'TEST_DATABASE ' . $name . PHP_EOL;
    echo 'AUDIT_ROWS_ADDED ' . ((int) $db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn() - $auditStart) . PHP_EOL;
    if ($keep) {
        echo "Retained isolated database for actual browser/HTTP validation; remove only this exact database after validation.\n";
    }
} finally {
    ActiveRecord::set_database($source);
    if (!$keep) {
        status_assert((bool) preg_match('/\Aurans_test_status_[a-f0-9]{12}\z/', $name), 'Unsafe cleanup target.');
        $admin->exec('DROP DATABASE `' . $name . '`');
    }
}
