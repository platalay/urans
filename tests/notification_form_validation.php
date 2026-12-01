<?php
declare(strict_types=1);

require dirname(__DIR__) . '/private/classes/NotificationFormValidation.php';

function t(string $section, string $key): string
{
    return $key;
}

function form_check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
    echo 'PASS: ' . $message . PHP_EOL;
}

foreach (['0', '9999999999.99', '1e3', '.01', '1.2300'] as $value) {
    form_check(NotificationFormValidation::validWeight($value), 'representable weight ' . $value);
}
foreach (['', 'NULL', '-1', '10000000000', '9999999999.999', '0.001', '1e999', '1e-999', '1kg'] as $value) {
    form_check(!NotificationFormValidation::validWeight($value), 'reject invalid/unrepresentable weight ' . $value);
}
form_check(NotificationFormValidation::weightErrors('2026-12-01', '200', '.01', '') === ['calculated_weight_out_of_range'],
    'reject derived percent overflow without changing formula');
form_check(NotificationFormValidation::weightErrors('2026-12-01', '100', '0', '') === [],
    'preserve zero-estimate formula branch and negative excess');
form_check(NotificationFormValidation::weightErrors('2026-12-01', '9999999999.99', '9999999999.99', str_repeat('a', 65535)) === [],
    'accept exact numeric and TEXT boundaries');
form_check(in_array('remark_too_long', NotificationFormValidation::weightErrors('2026-12-01', '1', '2', str_repeat("\xe0\xb8\x81", 21846)), true),
    'enforce UTF-8 bytes rather than character count');

$row = ['arrival_date' => '2026-12-01', 'arrival_time' => '12:00', 'unloading_date' => '2026-12-01', 'unloading_time' => '12:00:00', 'remark' => ''];
form_check(NotificationFormValidation::portErrors($row, 1) === [], 'compare mixed minute/second precision correctly');
foreach ([
    ['arrival_date', '2026-02-31', 'arrival_date_invalid'],
    ['arrival_date', '0999-12-31', 'arrival_date_invalid'],
    ['arrival_date', 'NULL', 'arrival_date_invalid'],
    ['arrival_date', '', 'arrival_time_requires_date'],
    ['arrival_time', '25:61', 'arrival_time_invalid'],
    ['unloading_time', '11:59:59', 'unloading_before_arrival_datetime'],
    ['unloading_date', '2026-11-30', 'unloading_before_arrival_datetime'],
    ['remark', str_repeat('a', 65536), 'remark_too_long'],
] as [$key, $value, $expected]) {
    $invalid = array_replace($row, [$key => $value]);
    form_check(in_array($expected, NotificationFormValidation::portErrors($invalid, 1), true), 'port validation ' . $expected);
}
form_check(NotificationFormValidation::portErrors(array_fill_keys(array_keys($row), ''), 1) === [], 'allow optional blank date/time fields');
foreach (['0', '-1', '1.5', '2147483648', '1abc'] as $value) {
    form_check(!NotificationFormValidation::positiveInteger($value, 2147483647), 'reject invalid port order ' . $value);
}
$errors = [];
form_check(NotificationFormValidation::ids(['12', '13oops'], $errors, 'preliminary_weight', 'invalid_importer_selection') === [12]
    && $errors === ['invalid_importer_selection'], 'never silently cast a malformed selected ID');
$errors = [];
NotificationFormValidation::text(['unexpected'], $errors, 'preliminary_weight');
form_check($errors === ['invalid_input'], 'reject array-valued scalar input without PHP warnings');
$errors = [];
form_check(NotificationFormValidation::text(null, $errors, 'notification_port') === '' && $errors === [],
    'normalize optional null to empty before nullable binding');
