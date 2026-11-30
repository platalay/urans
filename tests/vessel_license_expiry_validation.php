<?php

require_once dirname(__DIR__) . '/private/helpers/vessel_data.php';
require_once dirname(__DIR__) . '/private/classes/VesselLicenseStatusService.php';

class Audit
{
    public static array $events = [];
    public static bool $failNext = false;

    public static function log(string $action, ?string $target_table = null, $record_id = null, ?string $description = null): bool
    {
        if (self::$failNext) {
            self::$failNext = false;
            return false;
        }

        self::$events[] = [
            'action' => $action,
            'target_table' => $target_table,
            'record_id' => $record_id,
            'description' => $description,
        ];
        return true;
    }
}

function vessel_expiry_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function vessel_expiry_assert_invalid($value, int $date1904 = 0): void
{
    try {
        vessel_import_parse_license_expiry_date($value, $date1904);
    } catch (InvalidArgumentException $exception) {
        return;
    }

    throw new RuntimeException('Expected invalid expiry date: ' . var_export($value, true));
}

$dateCases = [
    [' 2026-03-31 ', 0, '2026-03-31'],
    ['31/03/2026', 0, '2026-03-31'],
    ['31-03-2569', 0, '2026-03-31'],
    [45292, 0, '2024-01-01'],
    [0, 1, '1904-01-01'],
];
foreach ($dateCases as [$input, $date1904, $expected]) {
    vessel_expiry_assert(
        vessel_import_parse_license_expiry_date($input, $date1904) === $expected,
        'Unexpected parsed expiry for ' . var_export($input, true)
    );
}
vessel_expiry_assert(vessel_import_parse_license_expiry_date(null) === null, 'Null expiry should remain null for validation.');
vessel_expiry_assert(vessel_import_parse_license_expiry_date('  ') === null, 'Blank expiry should remain null for validation.');
vessel_expiry_assert(
    vessel_import_validate_license_expiry('LIC-1', '31/03/2569')['expiry_date'] === '2026-03-31',
    'Valid expiry input should pass row validation.'
);
vessel_expiry_assert(
    vessel_import_validate_license_expiry('LIC-1', '')['error_message'] === 'LICENSE_EXPIRY_DATE_MISSING: license_expiry_date is required when license_no is supplied',
    'A missing expiry with a License must fail row validation.'
);
vessel_expiry_assert(
    vessel_import_validate_license_expiry('', '2026-03-31')['error_message'] === 'LICENSE_EXPIRY_DATE_WITHOUT_LICENSE: license_expiry_date requires license_no',
    'An expiry without a License must fail row validation.'
);
vessel_expiry_assert(
    vessel_import_validate_license_expiry('LIC-1', '31/02/2026')['error_message'] === 'LICENSE_EXPIRY_DATE_INVALID: unsupported or invalid date',
    'An invalid expiry must fail row validation.'
);
foreach (['2026-02-29', '31/02/2026', '03/31/2026', 'not-a-date'] as $invalidDate) {
    vessel_expiry_assert_invalid($invalidDate);
}
vessel_expiry_assert_invalid(60);
vessel_expiry_assert_invalid(-1);
echo "PASS: expiry date formats, Excel 1900/1904 serials, Buddhist Era conversion, blank and invalid dates\n";

$decisions = [
    [['total_count' => 1, 'active_count' => 1, 'unexpired_active_count' => 1], ['status' => 1, 'reason' => 'active_unexpired_license']],
    [['total_count' => 1, 'active_count' => 1], ['status' => 0, 'reason' => 'no_active_unexpired_license']],
    [['total_count' => 1, 'active_count' => 0], ['status' => 0, 'reason' => 'no_active_unexpired_license']],
    [['total_count' => 2, 'active_count' => 2, 'unexpired_active_count' => 1], ['status' => 1, 'reason' => 'active_unexpired_license']],
    [['total_count' => 1, 'active_count' => 1, 'unknown_active_expiry_count' => 1], ['status' => 0, 'reason' => 'no_active_unexpired_license']],
    [[], ['status' => 0, 'reason' => 'no_license_records']],
];
foreach ($decisions as [$summary, $expected]) {
    vessel_expiry_assert(VesselLicenseStatusService::resolveStatus($summary) === $expected, 'Unexpected status decision.');
}

$database = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$database->exec("CREATE TABLE vessel_master (id INTEGER PRIMARY KEY, flag_country TEXT NOT NULL DEFAULT 'MYANMAR', is_active INTEGER NOT NULL, manual_deactivated INTEGER NOT NULL DEFAULT 0, updated_at TEXT, deleted_at TEXT)");
$database->exec('CREATE TABLE vessel_licenses (id INTEGER PRIMARY KEY, vessel_id INTEGER NOT NULL, license_no TEXT NOT NULL, is_active INTEGER NOT NULL, manual_deactivated INTEGER NOT NULL DEFAULT 0, expiry_date TEXT, updated_at TEXT)');
$database->exec('CREATE TABLE vessel_dqf_flag (id INTEGER PRIMARY KEY AUTOINCREMENT, vessel_id INTEGER NOT NULL, based_on_version_id INTEGER, dqf_code TEXT NOT NULL, severity TEXT NOT NULL, score REAL, evidence_json TEXT, detected_at TEXT, detected_by TEXT, is_active INTEGER NOT NULL, resolved_at TEXT, resolved_by INTEGER, resolve_note TEXT, created_at TEXT, updated_at TEXT)');
$database->exec('CREATE INDEX idx_vessel_licenses_status_expiry ON vessel_licenses (vessel_id, is_active, expiry_date)');
$master = $database->prepare('INSERT INTO vessel_master (id, is_active) VALUES (?, ?)');
$license = $database->prepare('INSERT INTO vessel_licenses (id, vessel_id, license_no, is_active, expiry_date) VALUES (?, ?, ?, ?, ?)');
$today = date('Y-m-d');
$yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
$tomorrow = (new DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d');
foreach ([[1, 1], [2, 1], [3, 0], [4, 1], [5, 0], [6, 0], [7, 1], [8, 1], [9, 0]] as $vessel) {
    $master->execute($vessel);
}
$license->execute([1, 1, 'LIC-1', 1, $today]);
$license->execute([2, 2, 'LIC-2', 1, $yesterday]);
$license->execute([3, 3, 'LIC-3', 0, $tomorrow]);
$database->exec('UPDATE vessel_licenses SET manual_deactivated=1 WHERE id=3');
$license->execute([4, 4, 'LIC-4', 1, null]);
$license->execute([5, 5, 'LIC-5', 1, $tomorrow]);
$license->execute([6, 6, 'LIC-6', 1, $yesterday]);
$license->execute([7, 7, 'LIC-7', 1, $yesterday]);
$license->execute([8, 8, 'LIC-8', 1, $yesterday]);
$license->execute([9, 8, 'LIC-9', 1, null]);

$sync = VesselLicenseStatusService::syncAll($database, 'test_access');
vessel_expiry_assert($sync === ['updated' => 5], 'Unexpected status synchronization counts: ' . json_encode($sync));
$statuses = $database->query('SELECT id, is_active FROM vessel_master ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
vessel_expiry_assert((int) $statuses[1] === 1, 'License expiring today must remain active through end of day.');
vessel_expiry_assert((int) $statuses[2] === 0, 'License expired yesterday should deactivate its vessel.');
vessel_expiry_assert((int) $statuses[3] === 0, 'All-disabled licenses should keep the vessel inactive.');
vessel_expiry_assert((int) $statuses[4] === 0, 'Unknown expiry must not qualify a vessel as active.');
vessel_expiry_assert((int) $statuses[5] === 1, 'A future active license should activate its vessel.');
vessel_expiry_assert((int) $statuses[6] === 0, 'Expired licenses must not activate a vessel already marked inactive.');
vessel_expiry_assert((int) $statuses[8] === 0, 'No active unexpired license must deactivate the vessel.');
vessel_expiry_assert((int) $statuses[9] === 0, 'A vessel without licenses must be inactive.');
vessel_expiry_assert(count(Audit::$events) === 11, 'Only actual license and vessel status changes should be audited.');
foreach ([1 => true, 2 => false, 3 => false, 4 => false, 5 => true, 9 => false] as $vesselId => $expectedUsable) {
    vessel_expiry_assert(
        VesselLicenseStatusService::hasActiveLicenseWithValidExpiry($database, $vesselId) === $expectedUsable,
        'Active-license gate returned an unexpected result for vessel ' . $vesselId
    );
}
foreach (Audit::$events as $event) {
    vessel_expiry_assert($event['action'] === ($event['target_table'] === 'vessel_master' ? 'VESSEL_STATUS_AUTO_UPDATE' : 'VESSEL_LICENSE_STATUS_AUTO_UPDATE'), 'Automatic status audit must use its distinct action.');
    $description = json_decode($event['description'], true);
    vessel_expiry_assert(($description['system_generated'] ?? false) === true, 'Automatic audit must identify system-generated changes.');
}

$again = VesselLicenseStatusService::syncAll($database, 'test_access');
vessel_expiry_assert($again['updated'] === 0, 'Repeated synchronization must not issue duplicate status changes.');
vessel_expiry_assert(count(Audit::$events) === 11, 'Repeated synchronization must not add duplicate audit entries.');
vessel_expiry_assert((int) $database->query("SELECT COUNT(*) FROM vessel_dqf_flag WHERE dqf_code = 'DQF-007'")->fetchColumn() === 0, 'Missing expiry must not create DQF-007.');
vessel_expiry_assert(
    !VesselLicenseStatusService::hasActiveLicenseWithValidExpiry($database, 4),
    'A License with NULL expiry must not pass the active-license gate.'
);
$database->exec("UPDATE vessel_licenses SET expiry_date = '" . $tomorrow . "' WHERE id = 4");
VesselLicenseStatusService::syncForVessel($database, 4, 'test_expiry_resolved');
vessel_expiry_assert(
    VesselLicenseStatusService::hasActiveLicenseWithValidExpiry($database, 4),
    'A License with a valid future expiry must pass the active-license gate.'
);
vessel_expiry_assert((int) $database->query("SELECT COUNT(*) FROM vessel_dqf_flag WHERE dqf_code = 'DQF-007'")->fetchColumn() === 0, 'Updating an expiry must not create DQF-007.');

$riskResultSource = file_get_contents(dirname(__DIR__) . '/public/inspector/notification/risk_result.php');
vessel_expiry_assert(strpos($riskResultSource, 'FROM vessel_dqf_flag') !== false && strpos($riskResultSource, 'AND is_active = 1') !== false, 'Existing risk result must load the active DQF evidence.');
vessel_expiry_assert(strpos($riskResultSource, 'DQF-007') === false, 'Risk Result must not special-case the removed DQF-007.');

$opened = VesselLicenseStatusService::setLicenseManualDeactivation($database, 3, 3, false);
vessel_expiry_assert($opened['updated'] === 1, 'Opening a valid license should activate the vessel.');
$closed = VesselLicenseStatusService::setLicenseManualDeactivation($database, 3, 3, true);
vessel_expiry_assert($closed['updated'] === 1, 'Closing the last active license should deactivate the vessel.');
vessel_expiry_assert(count(Audit::$events) === 17, 'License-driven status transitions should each be audited once.');

$master->execute([10, 1]);
$license->execute([10, 10, 'LIC-10', 1, $yesterday]);
$database->exec("INSERT INTO vessel_master (id,flag_country,is_active) VALUES (11,'THAILAND',1)");
$license->execute([11, 11, 'LIC-11', 1, $yesterday]);
$foreignStatus = VesselLicenseStatusService::syncForVessel($database, 11, 'test_foreign_country');
vessel_expiry_assert($foreignStatus === ['updated' => 0] && (int) $database->query('SELECT is_active FROM vessel_master WHERE id=11')->fetchColumn() === 1, 'Myanmar status reconciliation modified a foreign vessel.');
vessel_expiry_assert((int) $database->query("SELECT COUNT(*) FROM vessel_dqf_flag WHERE dqf_code='DQF-007'")->fetchColumn() === 0, 'Status reconciliation must not generate DQF-007.');
Audit::$failNext = true;
try {
    VesselLicenseStatusService::syncForVessel($database, 10, 'test_audit_failure');
    throw new RuntimeException('Audit failure should abort status update.');
} catch (RuntimeException $exception) {
    vessel_expiry_assert($exception->getMessage() === 'Unable to write automatic status audit for vessel_licenses.', 'Unexpected audit failure result.');
}
$statusAfterAuditFailure = $database->query('SELECT is_active FROM vessel_master WHERE id = 10')->fetchColumn();
vessel_expiry_assert((int) $statusAfterAuditFailure === 1, 'Status update must roll back if audit recording fails.');
echo "PASS: expiry-boundary status, NULL/no-license rejection, no DQF-007 generation, automatic audit and rollback\n";

for ($vesselId = 1000; $vesselId < 1412; $vesselId++) {
    $master->execute([$vesselId, 1]);
    $license->execute([$vesselId, $vesselId, 1, $tomorrow]);
}
$planIds = implode(',', range(1, 422));
$plan = $database->query(
    'EXPLAIN QUERY PLAN
     SELECT vessel_id, COUNT(*), SUM(is_active = 1), SUM(expiry_date >= CURRENT_DATE)
     FROM vessel_licenses
     WHERE vessel_id IN (' . $planIds . ')
     GROUP BY vessel_id'
)->fetchAll(PDO::FETCH_COLUMN, 3);
vessel_expiry_assert(strpos(implode(' ', $plan), 'idx_vessel_licenses_status_expiry') !== false, 'Expiry aggregation must use the vessel/license status index.');
$beforeStarted = microtime(true);
$database->query('SELECT id, is_active FROM vessel_master WHERE deleted_at IS NULL ORDER BY id')->fetchAll();
$beforeMilliseconds = (microtime(true) - $beforeStarted) * 1000;
$afterStarted = microtime(true);
VesselLicenseStatusService::syncAll($database, 'test_performance');
$database->query('SELECT id, is_active FROM vessel_master WHERE deleted_at IS NULL ORDER BY id')->fetchAll();
$afterMilliseconds = (microtime(true) - $afterStarted) * 1000;
printf(
    "PASS: synthetic SQLite EXPLAIN uses composite index; list query %.2f ms, list plus 422-vessel reconciliation %.2f ms\n",
    $beforeMilliseconds,
    $afterMilliseconds
);

$root = dirname(__DIR__);
$process = file_get_contents($root . '/public/vessel/import/process.php');
$helper = file_get_contents($root . '/private/helpers/vessel_data.php');
vessel_expiry_assert(strpos($process, "'license_expiry_date'") !== false, 'Import expiry header validation missing.');
vessel_expiry_assert(strpos($process, 'vessel_import_validate_license_expiry') !== false, 'Import expiry parsing missing.');
vessel_expiry_assert(strpos($helper, 'LICENSE_EXPIRY_DATE_MISSING') !== false, 'Blank expiry row validation missing.');
vessel_expiry_assert(strpos($process, 'VesselLicenseStatusService::syncForVessels') !== false, 'Import status synchronization missing.');
vessel_expiry_assert(strpos($process, 'expiry_date = :expiry_date') !== false, 'Existing License expiry update missing.');
vessel_expiry_assert(strpos($process, "\$matching_scope_sql = \" AND flag_country = 'MYANMAR'\"") !== false, 'Import matching must always be scoped to Myanmar.');
vessel_expiry_assert(strpos($process, 'COUNTRY_NOT_SUPPORTED') !== false, 'Import must reject non-Myanmar country rows.');
vessel_expiry_assert(strpos($process, 'REGISTRY_ID_MISSING') !== false, 'Import must require registry_id for vessel identity.');
vessel_expiry_assert(strpos($process, 'license_expiry_date,') !== false, 'Import snapshot expiry evidence missing.');
vessel_expiry_assert(strpos($riskResultSource, "\$flag['severity'] === 'HIGH'") !== false && strpos($riskResultSource, "\$flag['severity'] === 'WARN'") !== false, 'Risk Result DQF scoring rules changed; INFO must remain non-escalating.');
$list = file_get_contents($root . '/public/vessel/vessel_master.php');
$view = file_get_contents($root . '/public/vessel/view.php');
vessel_expiry_assert(strpos($list, "syncAll(\$database, 'vessel_master_list')") !== false, 'List access synchronization missing.');
vessel_expiry_assert(strpos($view, 'expiry_date, is_active') !== false, 'Vessel View expiry query missing.');
vessel_expiry_assert(strpos($view, "t('vessel', 'license_expiry_date')") !== false, 'Vessel View expiry label missing.');
echo "PASS: import, snapshot, list, view and license-status integration contracts\n";
