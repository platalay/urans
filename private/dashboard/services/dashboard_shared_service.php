<?php

if (!function_exists('dashboard_db')) {
    function dashboard_db()
    {
        static $db = null;

        if ($db === null) {
            $db = Database::connect();
        }

        return $db;
    }
}

if (!function_exists('dashboard_scalar')) {
    function dashboard_scalar($sql, array $params = [], $default = 0)
    {
        try {
            $stmt = dashboard_db()->prepare($sql);
            $stmt->execute($params);
            $value = $stmt->fetchColumn();

            if ($value === false || $value === null) {
                return $default;
            }

            return $value;
        } catch (Throwable $exception) {
            error_log('[DASHBOARD_SCALAR] ' . $exception->getMessage());

            return $default;
        }
    }
}

if (!function_exists('dashboard_rows')) {
    function dashboard_rows($sql, array $params = [])
    {
        try {
            $stmt = dashboard_db()->prepare($sql);
            $stmt->execute($params);

            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $exception) {
            error_log('[DASHBOARD_ROWS] ' . $exception->getMessage());

            return [];
        }
    }
}

if (!function_exists('dashboard_role')) {
    function dashboard_role()
    {
        global $session;

        return (string) ($session->role ?? '');
    }
}

if (!function_exists('dashboard_user_id')) {
    function dashboard_user_id()
    {
        global $session;

        return (int) ($session->get_user_id() ?? 0);
    }
}

if (!function_exists('dashboard_activity_label')) {
    function dashboard_activity_label($activityType)
    {
        $activityType = strtoupper((string) $activityType);

        if ($activityType === 'TRANSSHIPMENT') {
            return t('notification', 'transshipment');
        }

        if ($activityType === 'ICE_SUPPLY') {
            return t('notification', 'ice_supply');
        }

        if ($activityType === 'OTHER') {
            return t('notification', 'other');
        }

        return $activityType;
    }
}

if (!function_exists('dashboard_safe_percent')) {
    function dashboard_safe_percent($numerator, $denominator)
    {
        $denominator = (float) $denominator;

        if ($denominator <= 0) {
            return 0.0;
        }

        return ((float) $numerator / $denominator) * 100;
    }
}

if (!function_exists('dashboard_notification_data_as_of')) {
    function dashboard_notification_data_as_of()
    {
        static $asOf = null;

        if ($asOf !== null) {
            return $asOf;
        }

        $value = (string) dashboard_scalar('SELECT MAX(notification_date) FROM notifications', [], '');
        $asOf = trim($value);

        return $asOf;
    }
}

if (!function_exists('dashboard_iso_datetime_as_of')) {
    function dashboard_iso_datetime_as_of($table, $column = 'updated_at')
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
        $column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);

        if ($table === '' || $column === '') {
            return '';
        }

        return (string) dashboard_scalar("SELECT MAX({$column}) FROM {$table}", [], '');
    }
}

if (!function_exists('dashboard_format_as_of_date')) {
    function dashboard_format_as_of_date($date)
    {
        $date = trim((string) $date);

        if ($date === '') {
            return '';
        }

        $timestamp = strtotime($date);

        if ($timestamp === false) {
            return $date;
        }

        return date('d/m/Y', $timestamp);
    }
}

if (!function_exists('dashboard_window_start_from_as_of')) {
    function dashboard_window_start_from_as_of($days)
    {
        $days = max(1, (int) $days);
        $asOf = dashboard_notification_data_as_of();

        if ($asOf === '') {
            return '';
        }

        $timestamp = strtotime($asOf . ' -' . ($days - 1) . ' day');

        if ($timestamp === false) {
            return '';
        }

        return date('Y-m-d', $timestamp);
    }
}

if (!function_exists('dashboard_notification_window_sql')) {
    function dashboard_notification_window_sql($dateColumn, $days)
    {
        $dateColumn = trim((string) $dateColumn);
        $startDate = dashboard_window_start_from_as_of($days);

        if ($dateColumn === '' || $startDate === '') {
            return [
                'sql' => '1=0',
                'params' => [],
            ];
        }

        return [
            'sql' => "{$dateColumn} BETWEEN :window_start_date AND :window_end_date",
            'params' => [
                ':window_start_date' => $startDate,
                ':window_end_date' => dashboard_notification_data_as_of(),
            ],
        ];
    }
}

if (!function_exists('dashboard_country_scope_sql')) {
    function dashboard_country_scope_sql($countryColumn, $paramName = ':country_id')
    {
        global $session;

        $countryId = (int) ($session->country_id ?? 0);

        if ($countryId <= 0) {
            return [
                'sql' => '1=0',
                'params' => [],
            ];
        }

        return [
            'sql' => "{$countryColumn} = {$paramName}",
            'params' => [
                $paramName => $countryId,
            ],
        ];
    }
}

if (!function_exists('dashboard_neighboring_scope_context')) {
    function dashboard_neighboring_scope_context($vesselAlias = 'vm')
    {
        global $session;

        $alias = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $vesselAlias);
        if ($alias === '') {
            $alias = 'vm';
        }

        $countryId = (int) ($session->country_id ?? 0);
        if ($countryId <= 0) {
            return [
                'valid' => false,
                'sql' => '1=0',
                'params' => [],
                'warning' => t('dashboard', 'neighboring_scope_warning_missing_country_id'),
                'country_id' => 0,
                'country' => [],
                'country_name' => '',
            ];
        }

        $countryRows = dashboard_rows(
            'SELECT id, country_code, country_code_alpha2, country_name_en, country_name_th
             FROM ref_countries
             WHERE id = :country_id
             LIMIT 1',
            [':country_id' => $countryId]
        );

        $country = $countryRows[0] ?? [];
        $countryName = trim((string) ($country['country_name_en'] ?? ''));
        if ($countryName === '') {
            $countryName = trim((string) ($country['country_name_th'] ?? ''));
        }
        if ($countryName === '') {
            $countryName = (string) $countryId;
        }

        $aliases = [];
        foreach (['country_name_en', 'country_name_th', 'country_code', 'country_code_alpha2'] as $field) {
            $value = strtoupper(trim((string) ($country[$field] ?? '')));
            if ($value === '') {
                continue;
            }
            $aliases[$value] = true;
        }

        $conditions = [
            "{$alias}.owner_country_id = :scope_country_id",
            "{$alias}.flag_state_id = :scope_country_id",
        ];

        $params = [
            ':scope_country_id' => $countryId,
        ];

        if (!empty($aliases)) {
            $placeholders = [];
            $i = 0;
            foreach (array_keys($aliases) as $aliasValue) {
                $placeholder = ':scope_country_alias_' . $i;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $aliasValue;
                $i++;
            }

            $conditions[] = "UPPER(TRIM(COALESCE({$alias}.flag_country, ''))) IN (" . implode(', ', $placeholders) . ')';
        }

        $scopeSql = '(' . implode(' OR ', $conditions) . ')';

        return [
            'valid' => true,
            'sql' => $scopeSql,
            'params' => $params,
            'warning' => '',
            'country_id' => $countryId,
            'country' => $country,
            'country_name' => $countryName,
        ];
    }
}

if (!function_exists('dashboard_notification_window_sql_from_anchor')) {
    function dashboard_notification_window_sql_from_anchor($dateColumn, $days, $anchorDate)
    {
        $dateColumn = trim((string) $dateColumn);
        $days = max(1, (int) $days);
        $anchorDate = trim((string) $anchorDate);

        if ($dateColumn === '' || $anchorDate === '') {
            return [
                'sql' => '1=0',
                'params' => [],
            ];
        }

        $startTimestamp = strtotime($anchorDate . ' -' . ($days - 1) . ' day');
        if ($startTimestamp === false) {
            return [
                'sql' => '1=0',
                'params' => [],
            ];
        }

        return [
            'sql' => "{$dateColumn} BETWEEN :window_start_date AND :window_end_date",
            'params' => [
                ':window_start_date' => date('Y-m-d', $startTimestamp),
                ':window_end_date' => $anchorDate,
            ],
        ];
    }
}

if (!function_exists('dashboard_table_exists')) {
    function dashboard_table_exists($table)
    {
        $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);

        if ($table === '') {
            return false;
        }

        $sql = 'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name';
        return (int) dashboard_scalar($sql, [':table_name' => $table], 0) > 0;
    }
}

if (!function_exists('dashboard_scalar_if_table_exists')) {
    function dashboard_scalar_if_table_exists($table, $sql, array $params = [], $default = 0)
    {
        if (!dashboard_table_exists($table)) {
            return $default;
        }

        return dashboard_scalar($sql, $params, $default);
    }
}
