<?php

class StatisticsService
{
    private const PORT_ENTRY_COUNT_SQL = 'SELECT COUNT(*) FROM pps_port_calls WHERE DATE(eta_at) BETWEEN :start_date AND :end_date';
    private const VESSEL_IDENTITY_SQL = "COALESCE(NULLIF(TRIM(vessel_registration_no), ''), NULLIF(TRIM(vessel_name), ''))";
    private const DISTINCT_VESSEL_COUNT_SQL = 'SELECT COUNT(DISTINCT ' . self::VESSEL_IDENTITY_SQL . ') FROM pps_port_calls WHERE DATE(eta_at) BETWEEN :start_date AND :end_date';

    private static $database = null;
    private static $cache = [];
    private static $queryTimings = [];

    public static function buildPageData()
    {
        $ranges = self::comparisonRanges();
        $summaryRows = self::summaryRows($ranges);
        $cards = array_values($summaryRows);

        return [
            'ranges' => $ranges,
            'cards' => $cards,
            'monthly_port_entry_chart' => self::monthlyPortEntryChart($ranges),
            'monthly_quantity_chart' => self::monthlyQuantityChart($ranges),
            'major_species_chart' => self::majorSpeciesChart($ranges),
            'top_ports_chart' => self::topPortsChart($ranges),
            'summary_table' => $cards,
            'data_as_of' => self::dataAsOf(),
            'last_updated' => self::lastUpdated(),
            'has_data' => self::hasData($cards),
            'performance' => self::performanceSummary(),
        ];
    }

    private static function db()
    {
        if (self::$database === null) {
            self::$database = Database::connect();
        }

        return self::$database;
    }

    private static function cacheKey($prefix, $payload)
    {
        return $prefix . ':' . md5(json_encode($payload));
    }

    private static function scalar($name, $sql, array $params = [], $default = 0)
    {
        $cacheKey = self::cacheKey('scalar:' . $name, [$sql, $params, $default]);
        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $startedAt = microtime(true);

        try {
            $statement = self::db()->prepare($sql);
            $statement->execute($params);
            $value = $statement->fetchColumn();
            $result = ($value === false || $value === null) ? $default : $value;
        } catch (Throwable $exception) {
            error_log('[STATISTICS_SCALAR] ' . $exception->getMessage());
            $result = $default;
        }

        self::$queryTimings[$name] = round((microtime(true) - $startedAt) * 1000, 2);
        self::$cache[$cacheKey] = $result;

        return $result;
    }

    private static function rows($name, $sql, array $params = [])
    {
        $cacheKey = self::cacheKey('rows:' . $name, [$sql, $params]);
        if (array_key_exists($cacheKey, self::$cache)) {
            return self::$cache[$cacheKey];
        }

        $startedAt = microtime(true);

        try {
            $statement = self::db()->prepare($sql);
            $statement->execute($params);
            $result = $statement->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $exception) {
            error_log('[STATISTICS_ROWS] ' . $exception->getMessage());
            $result = [];
        }

        self::$queryTimings[$name] = round((microtime(true) - $startedAt) * 1000, 2);
        self::$cache[$cacheKey] = $result;

        return $result;
    }

    public static function comparisonRanges()
    {
        $today = new DateTimeImmutable('today');
        $currentStart = new DateTimeImmutable($today->format('Y-01-01'));

        $previousYear = (int) $today->format('Y') - 1;
        $month = (int) $today->format('m');
        $day = (int) $today->format('d');
        $lastDayOfPreviousMonth = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $previousYear, $month)))
            ->modify('last day of this month')
            ->format('d');
        $previousEnd = new DateTimeImmutable(sprintf(
            '%04d-%02d-%02d',
            $previousYear,
            $month,
            min($day, $lastDayOfPreviousMonth)
        ));
        $previousStart = new DateTimeImmutable(sprintf('%04d-01-01', $previousYear));

        return [
            'current' => [
                'year' => (int) $today->format('Y'),
                'start' => $currentStart->format('Y-m-d'),
                'end' => $today->format('Y-m-d'),
                'label' => self::formatDateRange($currentStart, $today),
            ],
            'previous' => [
                'year' => $previousYear,
                'start' => $previousStart->format('Y-m-d'),
                'end' => $previousEnd->format('Y-m-d'),
                'label' => self::formatDateRange($previousStart, $previousEnd),
            ],
            'current_month_limit' => (int) $today->format('n'),
        ];
    }

    private static function formatDateRange(DateTimeImmutable $start, DateTimeImmutable $end)
    {
        return $start->format('d/m/Y') . ' - ' . $end->format('d/m/Y');
    }

    private static function comparisonValue($currentValue, $previousValue, $labelKey, $unitKey, $precision = 0, $valueType = 'count')
    {
        $currentValue = (float) $currentValue;
        $previousValue = (float) $previousValue;
        $difference = $currentValue - $previousValue;
        $direction = 'same';

        if ($difference > 0) {
            $direction = 'increase';
        } elseif ($difference < 0) {
            $direction = 'decrease';
        }

        $percentChange = null;
        if ((float) $previousValue !== 0.0) {
            $percentChange = ($difference / $previousValue) * 100;
        }

        return [
            'label_key' => $labelKey,
            'unit_key' => $unitKey,
            'value_type' => $valueType,
            'precision' => $precision,
            'current' => $currentValue,
            'previous' => $previousValue,
            'difference' => $difference,
            'percent_change' => $percentChange,
            'direction' => $direction,
        ];
    }

    public static function rollingYearRange(): array
    {
        $ranges = self::comparisonRanges();
        return ['start' => $ranges['previous']['end'], 'end' => $ranges['current']['end']];
    }

    public static function monthlyUniqueVessels(string $startDate, string $endDate): array
    {
        $rows = self::rows(
            'monthly_unique_vessels',
            "SELECT DATE_FORMAT(eta_at, '%Y-%m') AS month_key,
                    COUNT(DISTINCT " . self::VESSEL_IDENTITY_SQL . ") AS vessel_count
             FROM pps_port_calls
             WHERE DATE(eta_at) BETWEEN :start_date AND :end_date
             GROUP BY DATE_FORMAT(eta_at, '%Y-%m')
             ORDER BY month_key",
            [':start_date' => $startDate, ':end_date' => $endDate]
        );
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['month_key']] = (int) $row['vessel_count'];
        }

        $months = [];
        $values = [];
        $lastMonth = new DateTimeImmutable(substr($endDate, 0, 7) . '-01');
        for ($month = new DateTimeImmutable(substr($startDate, 0, 7) . '-01');
             $month <= $lastMonth; $month = $month->modify('+1 month')) {
            $key = $month->format('Y-m');
            $months[] = $key;
            $values[] = $counts[$key] ?? 0;
        }
        return ['months' => $months, 'values' => $values];
    }

    public static function portEntryCounts(string $startDate, string $endDate): array
    {
        $params = [':start_date' => $startDate, ':end_date' => $endDate];

        return [
            'trip_count' => (int) self::scalar('port_entry_count_window', self::PORT_ENTRY_COUNT_SQL, $params, 0),
            'distinct_vessel_count' => (int) self::scalar('distinct_vessel_count_window', self::DISTINCT_VESSEL_COUNT_SQL, $params, 0),
        ];
    }

    private static function summaryRows(array $ranges)
    {
        $current = $ranges['current'];
        $previous = $ranges['previous'];

        $tripSql = self::PORT_ENTRY_COUNT_SQL;
        $vesselSql = self::DISTINCT_VESSEL_COUNT_SQL;
        $weightSql = 'SELECT COALESCE(SUM(ci.quantity_kg), 0) FROM pps_catch_items ci INNER JOIN pps_port_calls pc ON pc.id = ci.port_call_id WHERE DATE(pc.eta_at) BETWEEN :start_date AND :end_date';
        $speciesSql = "SELECT COUNT(DISTINCT COALESCE(NULLIF(TRIM(ci.species_name), ''), 'UNKNOWN')) FROM pps_catch_items ci INNER JOIN pps_port_calls pc ON pc.id = ci.port_call_id WHERE DATE(pc.eta_at) BETWEEN :start_date AND :end_date";
        $portSql = "SELECT COUNT(DISTINCT COALESCE(NULLIF(TRIM(post_inspection_port), ''), NULLIF(TRIM(psm_port), ''))) FROM pps_port_calls WHERE DATE(eta_at) BETWEEN :start_date AND :end_date";
        $controlSql = 'SELECT COUNT(*) FROM transhipment_controls WHERE control_date BETWEEN :start_date AND :end_date';

        $currentParams = [':start_date' => $current['start'], ':end_date' => $current['end']];
        $previousParams = [':start_date' => $previous['start'], ':end_date' => $previous['end']];

        return [
            'trip_count' => self::comparisonValue(
                (int) self::scalar('summary_trip_count_current', $tripSql, $currentParams, 0),
                (int) self::scalar('summary_trip_count_previous', $tripSql, $previousParams, 0),
                'trip_count',
                'trip_unit'
            ),
            'distinct_vessel_count' => self::comparisonValue(
                (int) self::scalar('summary_vessel_count_current', $vesselSql, $currentParams, 0),
                (int) self::scalar('summary_vessel_count_previous', $vesselSql, $previousParams, 0),
                'distinct_vessel_count',
                'vessel_unit'
            ),
            'total_quantity_ton' => self::comparisonValue(
                ((float) self::scalar('summary_weight_current', $weightSql, $currentParams, 0)) / 1000,
                ((float) self::scalar('summary_weight_previous', $weightSql, $previousParams, 0)) / 1000,
                'total_quantity_ton',
                'ton_unit',
                2,
                'weight'
            ),
            'major_species_count' => self::comparisonValue(
                (int) self::scalar('summary_species_count_current', $speciesSql, $currentParams, 0),
                (int) self::scalar('summary_species_count_previous', $speciesSql, $previousParams, 0),
                'major_species_count',
                'species_unit'
            ),
            'active_port_count' => self::comparisonValue(
                (int) self::scalar('summary_port_count_current', $portSql, $currentParams, 0),
                (int) self::scalar('summary_port_count_previous', $portSql, $previousParams, 0),
                'active_port_count',
                'port_unit'
            ),
            'transhipment_control_count' => self::comparisonValue(
                (int) self::scalar('summary_control_count_current', $controlSql, $currentParams, 0),
                (int) self::scalar('summary_control_count_previous', $controlSql, $previousParams, 0),
                'transhipment_control_count',
                'control_unit'
            ),
        ];
    }

    private static function monthLabels()
    {
        return [
            t('statistics', 'month_1'),
            t('statistics', 'month_2'),
            t('statistics', 'month_3'),
            t('statistics', 'month_4'),
            t('statistics', 'month_5'),
            t('statistics', 'month_6'),
            t('statistics', 'month_7'),
            t('statistics', 'month_8'),
            t('statistics', 'month_9'),
            t('statistics', 'month_10'),
            t('statistics', 'month_11'),
            t('statistics', 'month_12'),
        ];
    }

    private static function monthlySeries($queryNameCurrent, $queryNamePrevious, $sql, array $ranges, $valueTransform = null)
    {
        $currentRows = self::rows($queryNameCurrent, $sql, [
            ':start_date' => $ranges['current']['start'],
            ':end_date' => $ranges['current']['end'],
        ]);
        $previousRows = self::rows($queryNamePrevious, $sql, [
            ':start_date' => $ranges['previous']['start'],
            ':end_date' => $ranges['previous']['end'],
        ]);

        $currentMap = [];
        foreach ($currentRows as $row) {
            $currentMap[(int) $row['month_no']] = $valueTransform ? $valueTransform($row['metric_value']) : (float) $row['metric_value'];
        }

        $previousMap = [];
        foreach ($previousRows as $row) {
            $previousMap[(int) $row['month_no']] = $valueTransform ? $valueTransform($row['metric_value']) : (float) $row['metric_value'];
        }

        $currentSeries = [];
        $previousSeries = [];
        for ($month = 1; $month <= 12; $month++) {
            if ($month > (int) $ranges['current_month_limit']) {
                $currentSeries[] = null;
                $previousSeries[] = null;
                continue;
            }

            $currentSeries[] = $currentMap[$month] ?? 0;
            $previousSeries[] = $previousMap[$month] ?? 0;
        }

        return [
            'labels' => self::monthLabels(),
            'current' => $currentSeries,
            'previous' => $previousSeries,
        ];
    }

    private static function monthlyPortEntryChart(array $ranges)
    {
        $series = self::monthlySeries(
            'monthly_port_entry_current',
            'monthly_port_entry_previous',
            'SELECT MONTH(eta_at) AS month_no, COUNT(*) AS metric_value FROM pps_port_calls WHERE DATE(eta_at) BETWEEN :start_date AND :end_date GROUP BY MONTH(eta_at) ORDER BY MONTH(eta_at) ASC',
            $ranges,
            function ($value) {
                return (int) $value;
            }
        );

        return [
            'title_key' => 'monthly_port_entry_title',
            'labels' => $series['labels'],
            'series' => [
                ['label' => (string) $ranges['current']['year'], 'data' => $series['current']],
                ['label' => (string) $ranges['previous']['year'], 'data' => $series['previous']],
            ],
            'unit_key' => 'trip_unit',
        ];
    }

    private static function monthlyQuantityChart(array $ranges)
    {
        $series = self::monthlySeries(
            'monthly_quantity_current',
            'monthly_quantity_previous',
            'SELECT MONTH(pc.eta_at) AS month_no, COALESCE(SUM(ci.quantity_kg), 0) AS metric_value FROM pps_catch_items ci INNER JOIN pps_port_calls pc ON pc.id = ci.port_call_id WHERE DATE(pc.eta_at) BETWEEN :start_date AND :end_date GROUP BY MONTH(pc.eta_at) ORDER BY MONTH(pc.eta_at) ASC',
            $ranges,
            function ($value) {
                return round(((float) $value) / 1000, 2);
            }
        );

        return [
            'title_key' => 'monthly_quantity_title',
            'labels' => $series['labels'],
            'series' => [
                ['label' => (string) $ranges['current']['year'], 'data' => $series['current']],
                ['label' => (string) $ranges['previous']['year'], 'data' => $series['previous']],
            ],
            'unit_key' => 'ton_unit',
        ];
    }

    private static function topTenLabels(array $currentRows, array $previousRows, $labelField)
    {
        $labels = [];

        foreach ($currentRows as $row) {
            $labels[] = (string) $row[$labelField];
        }

        if (empty($labels)) {
            foreach ($previousRows as $row) {
                $labels[] = (string) $row[$labelField];
            }
        }

        return array_slice(array_values(array_unique($labels)), 0, 10);
    }

    private static function rowMap(array $rows, $labelField, $valueField)
    {
        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row[$labelField]] = (float) $row[$valueField];
        }

        return $map;
    }

    private static function majorSpeciesChart(array $ranges)
    {
        $sql = "SELECT COALESCE(NULLIF(TRIM(ci.species_name), ''), :unknown_species_select) AS species_label,
                       ROUND(COALESCE(SUM(ci.quantity_kg), 0) / 1000, 2) AS total_ton
                FROM pps_catch_items ci
                INNER JOIN pps_port_calls pc ON pc.id = ci.port_call_id
                WHERE DATE(pc.eta_at) BETWEEN :start_date AND :end_date
            GROUP BY COALESCE(NULLIF(TRIM(ci.species_name), ''), :unknown_species_group)
                ORDER BY total_ton DESC
                LIMIT 10";

        $currentRows = self::rows('major_species_current', $sql, [
            ':unknown_species_select' => t('statistics', 'unspecified_species'),
            ':unknown_species_group' => t('statistics', 'unspecified_species'),
            ':start_date' => $ranges['current']['start'],
            ':end_date' => $ranges['current']['end'],
        ]);
        $previousRows = self::rows('major_species_previous', $sql, [
            ':unknown_species_select' => t('statistics', 'unspecified_species'),
            ':unknown_species_group' => t('statistics', 'unspecified_species'),
            ':start_date' => $ranges['previous']['start'],
            ':end_date' => $ranges['previous']['end'],
        ]);

        $labels = self::topTenLabels($currentRows, $previousRows, 'species_label');
        $currentMap = self::rowMap($currentRows, 'species_label', 'total_ton');
        $previousMap = self::rowMap($previousRows, 'species_label', 'total_ton');

        $currentSeries = [];
        $previousSeries = [];
        foreach ($labels as $label) {
            $currentSeries[] = $currentMap[$label] ?? 0;
            $previousSeries[] = $previousMap[$label] ?? 0;
        }

        return [
            'title_key' => 'major_species_title',
            'labels' => $labels,
            'series' => [
                ['label' => (string) $ranges['current']['year'], 'data' => $currentSeries],
                ['label' => (string) $ranges['previous']['year'], 'data' => $previousSeries],
            ],
            'unit_key' => 'ton_unit',
        ];
    }

    private static function topPortsChart(array $ranges)
    {
        $sql = "SELECT COALESCE(NULLIF(TRIM(post_inspection_port), ''), NULLIF(TRIM(psm_port), ''), :unknown_port_select) AS port_label,
                       COUNT(*) AS total_trips
                FROM pps_port_calls
                WHERE DATE(eta_at) BETWEEN :start_date AND :end_date
            GROUP BY COALESCE(NULLIF(TRIM(post_inspection_port), ''), NULLIF(TRIM(psm_port), ''), :unknown_port_group)
                ORDER BY total_trips DESC
                LIMIT 10";

        $currentRows = self::rows('top_ports_current', $sql, [
            ':unknown_port_select' => t('statistics', 'unspecified_port'),
            ':unknown_port_group' => t('statistics', 'unspecified_port'),
            ':start_date' => $ranges['current']['start'],
            ':end_date' => $ranges['current']['end'],
        ]);
        $previousRows = self::rows('top_ports_previous', $sql, [
            ':unknown_port_select' => t('statistics', 'unspecified_port'),
            ':unknown_port_group' => t('statistics', 'unspecified_port'),
            ':start_date' => $ranges['previous']['start'],
            ':end_date' => $ranges['previous']['end'],
        ]);

        $labels = self::topTenLabels($currentRows, $previousRows, 'port_label');
        $currentMap = self::rowMap($currentRows, 'port_label', 'total_trips');
        $previousMap = self::rowMap($previousRows, 'port_label', 'total_trips');

        $currentSeries = [];
        $previousSeries = [];
        foreach ($labels as $label) {
            $currentSeries[] = $currentMap[$label] ?? 0;
            $previousSeries[] = $previousMap[$label] ?? 0;
        }

        return [
            'title_key' => 'top_ports_title',
            'labels' => $labels,
            'series' => [
                ['label' => (string) $ranges['current']['year'], 'data' => $currentSeries],
                ['label' => (string) $ranges['previous']['year'], 'data' => $previousSeries],
            ],
            'unit_key' => 'trip_unit',
        ];
    }

    private static function hasData(array $cards)
    {
        foreach ($cards as $card) {
            if (((float) ($card['current'] ?? 0)) > 0 || ((float) ($card['previous'] ?? 0)) > 0) {
                return true;
            }
        }

        return false;
    }

    private static function dataAsOf()
    {
        return (string) self::scalar('data_as_of', 'SELECT DATE(MAX(eta_at)) FROM pps_port_calls', [], '');
    }

    private static function lastUpdated()
    {
        return (string) self::scalar(
            'last_updated',
            'SELECT MAX(last_updated) FROM (
                SELECT MAX(updated_at) AS last_updated FROM pps_port_calls
                UNION ALL
                SELECT MAX(updated_at) AS last_updated FROM pps_catch_items
                UNION ALL
                SELECT MAX(updated_at) AS last_updated FROM transhipment_controls
            ) summary_updates',
            [],
            ''
        );
    }

    private static function performanceSummary()
    {
        if (empty(self::$queryTimings)) {
            return [
                'slowest_query' => '',
                'slowest_ms' => 0,
                'all' => [],
            ];
        }

        $timings = self::$queryTimings;
        arsort($timings);
        $slowestQuery = (string) array_key_first($timings);

        return [
            'slowest_query' => $slowestQuery,
            'slowest_ms' => (float) ($timings[$slowestQuery] ?? 0),
            'all' => $timings,
        ];
    }
}