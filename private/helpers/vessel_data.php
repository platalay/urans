<?php

function vessel_data_fields(): array
{
    return ['vessel_name', 'owner_name', 'vessel_type', 'flag_country', 'registry_id', 'length_m', 'width_m', 'gross_tonnage_gt'];
}

function vessel_import_normalize_whitespace(string $value): string
{
    $normalized = preg_replace('/[\p{Z}\x{0009}-\x{000D}\x{0085}]+/u', ' ', $value);
    if ($normalized === null) {
        throw new UnexpectedValueException('Unable to normalize invalid UTF-8 vessel import value.');
    }

    return trim($normalized, ' ');
}

function vessel_import_normalize_fields(array $values): array
{
    foreach (['vessel_name', 'registry_id', 'license_no'] as $field) {
        if (array_key_exists($field, $values) && is_scalar($values[$field])) {
            $values[$field] = vessel_import_normalize_whitespace((string) $values[$field]);
        }
    }

    return $values;
}

function vessel_import_normalized_key(string $value): string
{
    return mb_strtolower(vessel_import_normalize_whitespace($value), 'UTF-8');
}

function vessel_import_find_normalized_matches(array $rows, string $field, string $value): array
{
    $value_key = vessel_import_normalized_key($value);
    if ($value_key === '') {
        return [];
    }

    return array_values(array_filter(
        $rows,
        static function (array $row) use ($field, $value_key): bool {
            if (!isset($row[$field]) || !is_scalar($row[$field])) {
                return false;
            }

            return vessel_import_normalized_key((string) $row[$field]) === $value_key;
        }
    ));
}

function vessel_data_snapshot_decimal($value)
{
    if ($value === null || $value === '' || !is_scalar($value) || !preg_match('/^[+-]?(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/D', (string) $value) || abs((float) $value) > 99999999.99) {
        return null;
    }
    return $value;
}

function vessel_data_effective(array $current, array $incoming): array
{
    $effective = $current;
    foreach (vessel_data_fields() as $field) {
        if (isset($incoming[$field]) && is_scalar($incoming[$field]) && trim((string) $incoming[$field]) !== '') {
            $effective[$field] = trim((string) $incoming[$field]);
        }
    }
    return $effective;
}

function vessel_data_manual_values(array $current, array $input, string $role): array
{
    $allowed = $role === 'liaison'
        ? ['owner_name', 'vessel_type', 'length_m', 'width_m', 'gross_tonnage_gt']
        : array_merge(array_values(array_diff(vessel_data_fields(), ['flag_country'])), ['data_status']);
    $values = vessel_data_effective($current, array_intersect_key($input, array_flip($allowed)));
    if ($role !== 'liaison' && isset($input['data_status']) && is_string($input['data_status']) && trim($input['data_status']) !== '') {
        $values['data_status'] = trim($input['data_status']);
    }
    return $values;
}

function vessel_data_validation(array $values, bool $requireDimensions = true): array
{
    $errors = [];
    foreach (['vessel_name' => 255, 'owner_name' => 255, 'vessel_type' => 50, 'flag_country' => 50, 'registry_id' => 100] as $field => $limit) {
        $value = $values[$field] ?? '';
        if (!is_scalar($value) && $value !== null) {
            $errors[$field] = 'invalid_field_value';
            continue;
        }
        if (mb_strlen((string) $value, 'UTF-8') > $limit) {
            $errors[$field] = 'invalid_field_value';
        }
    }
    if (trim((string) ($values['vessel_name'] ?? '')) === '') {
        $errors['vessel_name'] = 'dqf_002_message';
    }
    if (trim((string) ($values['vessel_type'] ?? '')) === '') {
        $errors['vessel_type'] = 'invalid_field_value';
    }
    foreach (['length_m', 'width_m', 'gross_tonnage_gt'] as $field) {
        $value = $values[$field] ?? '';
        if ($value === null || $value === '') {
            if ($requireDimensions && $field !== 'gross_tonnage_gt') {
                $errors[$field] = $field === 'length_m' ? 'dqf_003_message' : 'dqf_004_message';
            }
            continue;
        }
        if (!is_scalar($value) || !preg_match('/^[+-]?(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/D', (string) $value) || abs((float) $value) > 99999999.99) {
            $errors[$field] = 'invalid_field_value';
        } elseif ($field !== 'gross_tonnage_gt' && (float) $value <= 0) {
            $errors[$field] = $field === 'length_m' ? 'dqf_003_message' : 'dqf_004_message';
        }
    }
    if (!isset($errors['length_m']) && !isset($errors['width_m']) && is_numeric($values['length_m'] ?? null) && is_numeric($values['width_m'] ?? null) && (float) $values['length_m'] < (float) $values['width_m']) {
        $errors['length_m'] = 'dqf_006_message';
    }
    if (isset($values['data_status']) && !in_array($values['data_status'], ['ACTIVE', 'RETIRED', 'NOT_IN_LATEST_FILE'], true)) {
        $errors['data_status'] = 'invalid_field_value';
    }
    return $errors;
}

function vessel_data_changes(array $current, array $effective): array
{
    $changes = [];
    foreach (array_merge(vessel_data_fields(), ['license_no', 'data_status']) as $field) {
        if (!array_key_exists($field, $effective)) {
            continue;
        }
        $old = $current[$field] ?? null;
        $new = $effective[$field];
        if (in_array($field, ['length_m', 'width_m', 'gross_tonnage_gt'], true) && is_numeric($old) && is_numeric($new)) {
            $same = number_format((float) $old, 2, '.', '') === number_format((float) $new, 2, '.', '');
        } elseif (in_array($field, ['vessel_name', 'registry_id', 'license_no'], true)) {
            $same = (string) $old === vessel_import_normalize_whitespace((string) $new);
        } else {
            $same = trim((string) $old) === trim((string) $new);
        }
        if (!$same) {
            $changes[$field] = ['old' => $old, 'new' => $new];
        }
    }
    return $changes;
}