<?php

require_once dirname(__DIR__) . '/private/helpers/ref_port_license.php';
define('APP_ENV', 'development');
require_once dirname(__DIR__) . '/private/classes/PortAuditPortRepository.php';

function check_source_match(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

$index = ref_port_index_by_license([
    ['id' => 1, 'license_no' => 'ABC 123', 'is_active' => 1],
    ['id' => 2, 'license_no' => 'abc  123', 'is_active' => 0],
    ['id' => 3, 'license_no' => null, 'is_active' => 1],
]);
$matches = ref_port_source_references($index, "  AbC\t123 ");
check_source_match(array_column($matches, 'id') === [1, 2], 'matching includes active and inactive duplicates using existing normalization');
check_source_match(!ref_port_source_can_add('admin', 'abc 123', $matches, 53, 'using'), 'matched license cannot be added');
check_source_match(ref_port_source_references($index, '  ') === [], 'blank licenses do not match one another');
check_source_match(!ref_port_source_can_add('admin', null, [], 53, 'using'), 'missing license cannot be added');
check_source_match(!ref_port_source_can_add('admin', '  ', [], 53, 'using'), 'blank license cannot be added');
check_source_match(ref_port_source_can_add('admin', 'new license', [], 53, 'using'), 'admin can add an enabled unmatched license');
check_source_match(!ref_port_source_can_add('admin', 'new license', [], 53, 'not using'), 'disabled port cannot be added');
check_source_match(!ref_port_source_can_add('admin', 'new license', [], 53, 'expire'), 'other source status cannot be added');
check_source_match(!ref_port_source_can_add('admin', 'new license', [], 53, null), 'missing source status cannot be added');
check_source_match(!ref_port_source_can_add('admin', 'new license', [], 54, 'using'), 'outside province cannot be added');
check_source_match(!ref_port_source_can_add('superuser', 'new license', [], 53, 'using'), 'superuser cannot add from source');
check_source_match(!ref_port_source_can_add('inspector', 'new license', [], 53, 'using'), 'other roles cannot add from source');
check_source_match(ref_port_source_is_eligible(53, 'using'), 'server accepts enabled source in province 53');
check_source_match(!ref_port_source_is_eligible(53, 'not using'), 'server rejects disabled source');
check_source_match(!ref_port_source_is_eligible(53, 'expire'), 'server rejects other source status');
check_source_match(!ref_port_source_is_eligible(54, 'using'), 'server rejects source outside province 53');

$source = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$source->exec('CREATE TABLE pipo_port (id INTEGER, create_date TEXT, name TEXT, province_id INTEGER, amphur_id INTEGER, port_lat TEXT, port_lon TEXT, date_expire TEXT, license_no TEXT, pipo_center_id INTEGER, port_license_type TEXT, usedat TEXT, active INTEGER, cancelled INTEGER, aborted INTEGER)');
$source->exec('CREATE TABLE province (id INTEGER PRIMARY KEY, name TEXT)');
$source->exec('CREATE TABLE amphur (id INTEGER PRIMARY KEY, name TEXT, province_id INTEGER)');
$source->exec('CREATE TABLE pipo_center (id INTEGER PRIMARY KEY, name TEXT)');
$source->exec('CREATE TABLE port_type (id INTEGER PRIMARY KEY, type TEXT)');
$source->exec("INSERT INTO province VALUES (53, 'Ranong'), (54, 'Other')");
$source->exec("INSERT INTO amphur VALUES (1, 'District', 53), (2, 'Wrong province', 54)");
$source->exec("INSERT INTO pipo_center VALUES (1, 'PIPO center')");
$source->exec("INSERT INTO port_type VALUES (1, 'Fishing port')");
$source->exec("INSERT INTO pipo_port (id, name, license_no, province_id, amphur_id, pipo_center_id, port_license_type, usedat) VALUES
    (10, 'Source A', ' ABC 123 ', 53, 1, 1, '1', 'using'),
    (11, 'Source B', 'new license', 53, 2, 1, '1', 'not using'),
    (12, 'Source C', NULL, 53, NULL, NULL, '99', 'expire'),
    (13, 'Source D', 'abc 123', 54, 2, 1, '1', 'using')");
$repository = new PortAuditPortRepository($source);
$ports = $repository->getPage(10);
check_source_match(count($ports) === 4, 'all source rows remain separate, including duplicate source licenses');
check_source_match(count(ref_port_source_references($index, $ports[0]['license_no'])) === 2, 'source row resolves all matching reference records');
check_source_match(!ref_port_source_can_add('admin', $ports[1]['license_no'], ref_port_source_references($index, $ports[1]['license_no']), $ports[1]['province_id'], $ports[1]['usedat']), 'unmatched disabled source row is ineligible');
check_source_match(!ref_port_source_can_add('admin', $ports[2]['license_no'], [], $ports[2]['province_id'], $ports[2]['usedat']), 'source row without license is ineligible');
$master = $repository->getPortMasterRows();
check_source_match(array_column($master, 'id') === [10, 11, 12], 'master contains only province 53');
check_source_match($master[0]['province_name'] === 'Ranong' && $master[0]['port_type_name'] === 'Fishing port', 'master joins source province and port type');
check_source_match($master[2]['port_type_name'] === null, 'master retains rows with missing lookup values');
check_source_match($repository->findById('11')['name'] === 'Source B', 'selected source ID resolves the row used to prefill the form');
$prefill = $repository->findForImportById('10');
check_source_match($prefill['province_name'] === 'Ranong' && $prefill['district_name'] === 'District'
    && $prefill['pipo_center_name'] === 'PIPO center' && $prefill['port_type_name'] === 'Fishing port', 'source lookups populate related form fields');
$inconsistent = $repository->findForImportById('11');
check_source_match($inconsistent['district_name'] === null, 'district from another province is not prefilled');
$missing = $repository->findForImportById('12');
check_source_match($missing['district_name'] === null && $missing['pipo_center_name'] === null && $missing['port_type_name'] === null, 'missing lookups remain editable empty fields');
try {
    $repository->findById('11 OR 1=1');
    throw new RuntimeException('FAIL: invalid source ID accepted');
} catch (InvalidArgumentException $exception) {
    check_source_match(true, 'invalid source ID rejected');
}
