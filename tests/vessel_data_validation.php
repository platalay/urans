<?php

require_once dirname(__DIR__) . '/private/helpers/vessel_data.php';

function vessel_data_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

$current = ['id' => 10, 'vessel_name' => 'Synthetic vessel', 'registry_id' => 'TEST-REG', 'license_no' => 'TEST-LIC', 'owner_name' => 'Owner', 'vessel_type' => 'Carrier', 'flag_country' => 'MYANMAR', 'length_m' => '30.00', 'width_m' => '5.00', 'gross_tonnage_gt' => '100.00', 'data_status' => 'ACTIVE'];
$input = ['id' => 20, 'vessel_name' => 'Tampered', 'registry_id' => 'OTHER', 'license_no' => 'OTHER', 'flag_country' => 'OTHER', 'data_status' => 'RETIRED', 'owner_name' => 'Changed', 'length_m' => '35'];
$effective = vessel_data_manual_values($current, $input, 'liaison');
foreach (['id', 'vessel_name', 'registry_id', 'license_no', 'flag_country', 'data_status'] as $field) {
    vessel_data_assert($effective[$field] === $current[$field], 'Liaison changed protected field: ' . $field);
}
vessel_data_assert($effective['owner_name'] === 'Changed' && $effective['length_m'] === '35', 'Allowed edit failed.');
foreach (['admin', 'superuser', 'liaison'] as $role) {
    $protected = vessel_data_manual_values($current, ['flag_country' => 'MYANMAR1', 'owner_name' => 'Allowed owner'], $role);
    vessel_data_assert($protected['flag_country'] === 'MYANMAR' && $protected['owner_name'] === 'Allowed owner', 'Web role can change flag: ' . $role);
}
vessel_data_assert(vessel_data_effective($current, ['owner_name' => ' ', 'gross_tonnage_gt' => null]) === $current, 'Empty input cleared current data.');
vessel_data_assert(vessel_data_effective($current, ['gross_tonnage_gt' => '0'])['gross_tonnage_gt'] === '0', 'Zero treated as empty.');
vessel_data_assert(vessel_data_changes($current, vessel_data_effective($current, ['length_m' => '30'])) === [], 'Equivalent decimal caused update.');
vessel_data_assert(vessel_data_validation($current) === [], 'Valid values rejected.');
foreach ([['length_m' => '0'], ['length_m' => '-1'], ['length_m' => 'abc'], ['length_m' => '100000000'], ['length_m' => '1.234'], ['width_m' => '40'], ['vessel_type' => str_repeat('A', 51)]] as $invalid) {
    vessel_data_assert(vessel_data_validation(array_replace($current, $invalid)) !== [], 'Invalid input accepted: ' . json_encode($invalid));
}
vessel_data_assert(vessel_data_validation(array_replace($current, ['gross_tonnage_gt' => '0'])) === [], 'GT warning value incorrectly rejected.');
vessel_data_assert(vessel_data_validation(array_replace($current, ['length_m' => null])) !== [], 'New vessel missing dimensions accepted.');
vessel_data_assert(vessel_data_snapshot_decimal('abc') === null && vessel_data_snapshot_decimal('0') === '0', 'Snapshot storage must preserve zero and defer invalid raw numeric validation.');
foreach ([
    "  SEA\t \tSTAR  " => 'SEA STAR',
    "\u{00A0}SEA\u{2003}\u{2003}STAR\u{3000}" => 'SEA STAR',
    "000\u{202F}123" => '000 123',
    "SEA\u{0085}STAR" => 'SEA STAR',
] as $inputValue => $expectedValue) {
    vessel_data_assert(vessel_import_normalize_whitespace($inputValue) === $expectedValue, 'Whitespace normalization failed.');
}
vessel_data_assert(vessel_import_normalize_whitespace('00 012') === '00 012', 'Normalization changed leading zeroes.');
vessel_data_assert(vessel_import_normalize_whitespace('Sea Star') === 'Sea Star', 'Normalization changed source letter case.');
vessel_data_assert(
    vessel_import_normalize_fields(['vessel_name' => 'SEA  STAR', 'registry_id' => "REG\t 123", 'license_no' => 'LIC   009']) === [
        'vessel_name' => 'SEA STAR',
        'registry_id' => 'REG 123',
        'license_no' => 'LIC 009',
    ],
    'Import identifier fields were not normalized consistently.'
);
vessel_data_assert(
    vessel_data_changes(
        ['vessel_name' => 'SEA  STAR', 'registry_id' => 'REG  123', 'license_no' => 'LIC  009'],
        ['vessel_name' => 'SEA STAR', 'registry_id' => 'REG 123', 'license_no' => 'LIC 009']
    ) === [
        'vessel_name' => ['old' => 'SEA  STAR', 'new' => 'SEA STAR'],
        'registry_id' => ['old' => 'REG  123', 'new' => 'REG 123'],
        'license_no' => ['old' => 'LIC  009', 'new' => 'LIC 009'],
    ],
    'Legacy formatting changes were not detected for canonical updates.'
);
vessel_data_assert(
    count(vessel_import_find_normalized_matches([
        ['id' => 1, 'registry_id' => 'REG  123'],
        ['id' => 2, 'registry_id' => "REG\t123"],
    ], 'registry_id', 'REG 123')) === 2,
    'Normalized duplicate candidates were not retained for conflict handling.'
);
vessel_data_assert(
    count(vessel_import_find_normalized_matches([
        ['id' => 1, 'vessel_name' => 'Sea Star'],
    ], 'vessel_name', 'SEA  STAR')) === 1,
    'Matching no longer follows the existing case-insensitive database collation.'
);
echo "PASS: server allowlist, validation, decimal equality and import whitespace normalization\n";