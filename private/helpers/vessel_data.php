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

function vessel_import_parse_license_expiry_date($value, int $date1904 = 0): ?string
{
    if ($value === null || (is_string($value) && trim($value) === '')) {
        return null;
    }
    if (!is_scalar($value)) {
        throw new InvalidArgumentException('license_expiry_date_invalid');
    }

    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }

    if (is_numeric($value)) {
        $serial = (float) $value;
        if (!is_finite($serial) || $serial < 0 || $serial > 2958465 || ($date1904 !== 1 && $serial === 0.0)) {
            throw new InvalidArgumentException('license_expiry_date_invalid');
        }

        $wholeDays = (int) floor($serial);
        if ($date1904 !== 1 && $wholeDays === 60) {
            throw new InvalidArgumentException('license_expiry_date_invalid');
        }

        $baseDate = $date1904 === 1
            ? new DateTimeImmutable('1904-01-01')
            : new DateTimeImmutable($wholeDays < 60 ? '1899-12-31' : '1899-12-30');
        $date = $baseDate->modify('+' . $wholeDays . ' days');
        if ($date === false || (int) $date->format('Y') > 9999) {
            throw new InvalidArgumentException('license_expiry_date_invalid');
        }

        return $date->format('Y-m-d');
    }

    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) === 1) {
        $year = (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];
    } elseif (preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/D', $value, $parts) === 1) {
        $day = (int) $parts[1];
        $month = (int) $parts[2];
        $year = (int) $parts[3];
    } else {
        throw new InvalidArgumentException('license_expiry_date_invalid');
    }

    if ($year >= 2400 && $year <= 3000) {
        $year -= 543;
    }
    if ($year < 1 || $year > 9999 || !checkdate($month, $day, $year)) {
        throw new InvalidArgumentException('license_expiry_date_invalid');
    }

    return sprintf('%04d-%02d-%02d', $year, $month, $day);
}

function vessel_import_validate_license_expiry(string $licenseNo, $value, int $date1904 = 0): array
{
    try {
        $expiryDate = vessel_import_parse_license_expiry_date($value, $date1904);
        if ($licenseNo !== '' && $expiryDate === null) {
            throw new InvalidArgumentException('license_expiry_date_missing');
        }
        if ($licenseNo === '' && $expiryDate !== null) {
            throw new InvalidArgumentException('license_expiry_date_without_license');
        }

        return ['expiry_date' => $expiryDate, 'error_message' => null];
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        $message = $error === 'license_expiry_date_missing'
            ? 'LICENSE_EXPIRY_DATE_MISSING: license_expiry_date is required when license_no is supplied'
            : ($error === 'license_expiry_date_without_license'
                ? 'LICENSE_EXPIRY_DATE_WITHOUT_LICENSE: license_expiry_date requires license_no'
                : 'LICENSE_EXPIRY_DATE_INVALID: unsupported or invalid date');

        return ['expiry_date' => null, 'error_message' => $message];
    }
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

function vessel_import_column_collation(PDO $database, string $table, string $field): string
{
    $columns = [
        'vessel_master' => ['vessel_name', 'registry_id', 'license_no'],
        'vessel_licenses' => ['license_no'],
    ];
    if (!isset($columns[$table]) || !in_array($field, $columns[$table], true)) {
        throw new InvalidArgumentException('Unsupported vessel import matching column.');
    }

    static $collations = [];
    $cacheKey = spl_object_hash($database) . ':' . $table . '.' . $field;
    if (!isset($collations[$cacheKey])) {
        $statement = $database->prepare(
            'SELECT COLLATION_NAME
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = :table_name
               AND COLUMN_NAME = :column_name'
        );
        $statement->execute([
            ':table_name' => $table,
            ':column_name' => $field,
        ]);
        $collation = $statement->fetchColumn();
        if (!is_string($collation) || !preg_match('/^[a-zA-Z0-9_]+$/D', $collation)) {
            throw new RuntimeException('Unable to determine vessel import matching collation.');
        }
        $collations[$cacheKey] = $collation;
    }

    return $collations[$cacheKey];
}

function vessel_import_find_normalized_matches(PDO $database, array $rows, string $table, string $field, string $value): array
{
    $normalized_value = vessel_import_normalize_whitespace($value);
    if ($normalized_value === '') {
        return [];
    }

    $collation = vessel_import_column_collation($database, $table, $field);
    $candidates = [];
    foreach ($rows as $index => $row) {
        if (isset($row[$field]) && is_scalar($row[$field])) {
            $candidate = vessel_import_normalize_whitespace((string) $row[$field]);
            if ($candidate !== '') {
                $candidates[] = [$index, $candidate];
            }
        }
    }

    $matched_indices = [];
    foreach (array_chunk($candidates, 200) as $chunk) {
        $selects = [];
        $parameters = [];
        foreach ($chunk as [$index, $candidate]) {
            $selects[] = 'SELECT ? AS candidate_index, CAST(? AS CHAR CHARACTER SET utf8mb4) AS candidate_value';
            $parameters[] = (int) $index;
            $parameters[] = $candidate;
        }
        $sql = 'SELECT candidate_index FROM (' . implode(' UNION ALL ', $selects) . ') AS candidates'
            . ' WHERE candidate_value COLLATE ' . $collation
            . ' = CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE ' . $collation;
        $parameters[] = $normalized_value;
        $statement = $database->prepare($sql);
        $statement->execute($parameters);
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $index) {
            $matched_indices[(int) $index] = true;
        }
    }

    return array_values(array_filter(
        $rows,
        static function ($index) use ($matched_indices): bool {
            return isset($matched_indices[$index]);
        },
        ARRAY_FILTER_USE_KEY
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