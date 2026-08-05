<?php

class HistoricalVesselFeatureService
{
    private static array $personNameCache = [];
    private static array $portNameCache = [];
    private static array $historicalNotificationCache = [];

    public static function resolveForNotification($notification_id)
    {
        $result = self::baseResult();

        try {
            global $database;

            $notification = self::fetchNotification((int)$notification_id);

            if (!$notification) {
                $result['status'] = 'SOURCE_NOT_AVAILABLE';
                $result['warnings'][] = 'NOTIFICATION_NOT_FOUND';
                return $result;
            }

            $result['cutoff_date'] = $notification['notification_date'] ?? null;
            $result['cutoff_datetime'] = $notification['notification_datetime'] ?? null;

            if (empty($notification['notification_date'])) {
                $result['status'] = 'SOURCE_NOT_AVAILABLE';
                $result['warnings'][] = 'NOTIFICATION_DATE_MISSING';
                return $result;
            }

            $cutoff_date = (string)$notification['notification_date'];
            $cutoff_datetime = (string)($notification['notification_datetime'] ?? ($notification['notification_date'] . ' 00:00:00'));

            if (!empty($notification['notification_time'])) {
                $result['warnings'][] = 'PPS_USES_DATE_ONLY_CUTOFF';
            }

            if (empty($notification['vessel_master_id'])) {
                $result['status'] = 'NO_VESSEL_MASTER';
                return $result;
            }

            $vessel_id = (int)$notification['vessel_master_id'];
            $result['vessel_id'] = $vessel_id;

            $relationship = self::historicalImporterPortRelationship(
                $vessel_id,
                (int)$notification['id'],
                $cutoff_datetime
            );

            $result['features'] = array_merge($result['features'], $relationship['features']);
            $result['supporting'] = array_merge($result['supporting'], $relationship['supporting']);
            foreach ($relationship['warnings'] as $warning_code) {
                $result['warnings'][] = $warning_code;
            }

            $strict_mapping = self::strictMappingSummary($vessel_id);
            $result['mapping'] = $strict_mapping;

            $port_compliance = self::historicalPortCompliance(
                $vessel_id,
                (int)$notification['id'],
                $cutoff_datetime
            );

            $result['features']['historical_port_mismatch_count'] = (int)$port_compliance['mismatch_count'];
            $result['features']['historical_port_mismatch_rate'] = $port_compliance['comparable_count'] > 0
                ? ((float)$port_compliance['mismatch_count'] / (float)$port_compliance['comparable_count'])
                : null;

            // Round 1 scope: control issue count is based on historical port issues only.
            $result['features']['previous_control_issue_count'] = (int)$port_compliance['mismatch_count'];

            $result['supporting']['historical_port_comparable_count'] = (int)$port_compliance['comparable_count'];
            $result['supporting']['historical_port_insufficient_data_count'] = (int)$port_compliance['insufficient_data_count'];
            $result['supporting']['historical_port_count_mismatch_count'] = (int)$port_compliance['port_count_mismatch_count'];
            $result['supporting']['historical_port_identity_mismatch_count'] = (int)$port_compliance['port_identity_mismatch_count'];

            if ($port_compliance['comparable_count'] === 0) {
                $result['warnings'][] = 'NO_COMPARABLE_PORT_HISTORY';
            }

            $result['warnings'][] = 'CONTROL_ISSUE_USES_PORT_ISSUES_ONLY';

            $weight_compliance = self::historicalWeightMismatch(
                $vessel_id,
                (int)$notification['id'],
                $cutoff_datetime
            );

            $result['supporting']['historical_weight_comparable_count'] = (int)$weight_compliance['comparable_count'];
            $result['supporting']['historical_weight_mismatch_count'] = (int)$weight_compliance['mismatch_count'];

            $result['features']['historical_weight_mismatch_rate'] = $weight_compliance['comparable_count'] > 0
                ? ((float)$weight_compliance['mismatch_count'] / (float)$weight_compliance['comparable_count'])
                : null;

            if ($weight_compliance['comparable_count'] === 0) {
                $result['warnings'][] = 'NO_COMPARABLE_WEIGHT_HISTORY';
            } else {
                $result['warnings'][] = 'WEIGHT_MISMATCH_USES_EXISTING_EXCESS_PERCENT_GT_5';
            }

            if (!(bool)$strict_mapping['has_strict_mapping']) {
                $result['status'] = 'NO_STRICT_PPS_MAPPING';
                return $result;
            }

            $pps_history = self::ppsHistorySummary($vessel_id, $cutoff_date);

            $result['features']['previous_entry_count'] = (int)$pps_history['previous_entry_count'];
            $result['features']['is_first_entry'] = ((int)$pps_history['previous_entry_count'] === 0) ? 1 : 0;
            $result['features']['entry_count_7d'] = (int)$pps_history['entry_count_7d'];
            $result['features']['entry_count_30d'] = (int)$pps_history['entry_count_30d'];
            $result['features']['entry_count_90d'] = (int)$pps_history['entry_count_90d'];

            if (!empty($pps_history['last_event_date'])) {
                $result['features']['days_since_previous_entry'] = (int)$pps_history['days_since_previous_entry'];
                $result['supporting']['last_pps_event_date'] = $pps_history['last_event_date'];
            } else {
                $result['features']['days_since_previous_entry'] = null;
            }

            $result['supporting']['first_pps_event_date'] = $pps_history['first_event_date'];
            $result['supporting']['previous_notification_count'] = (int)$port_compliance['previous_notification_count'];

            if ((int)$pps_history['previous_entry_count'] === 0) {
                $result['status'] = 'NO_HISTORY';
                return $result;
            }

            if (
                $result['features']['historical_port_mismatch_rate'] === null ||
                $result['features']['historical_weight_mismatch_rate'] === null
            ) {
                $result['status'] = 'PARTIAL';
                return $result;
            }

            $result['status'] = 'READY';
            return $result;
        } catch (Throwable $e) {
            error_log('[HistoricalVesselFeatureService] ' . $e->getMessage());

            $result['status'] = 'ERROR';
            $result['warnings'][] = 'SERVICE_EXCEPTION';

            return $result;
        }
    }

    private static function baseResult()
    {
        return [
            'status' => 'ERROR',
            'vessel_id' => null,
            'mapping_basis' => 'STRICT_100_ONLY',
            'cutoff_date' => null,
            'cutoff_datetime' => null,
            'mapping' => [
                'has_strict_mapping' => false,
                'mapping_row_count' => 0,
                'match_methods' => []
            ],
            'features' => [
                'previous_entry_count' => null,
                'is_first_entry' => null,
                'entry_count_7d' => null,
                'entry_count_30d' => null,
                'entry_count_90d' => null,
                'days_since_previous_entry' => null,
                'historical_port_mismatch_count' => null,
                'historical_port_mismatch_rate' => null,
                'previous_control_issue_count' => null,
                'historical_weight_mismatch_rate' => null,
                'historical_importer_count' => null,
                'primary_importer_id' => null,
                'primary_importer_share' => null,
                'is_new_importer_for_vessel' => null,
                'same_importer_streak' => null,
                'importer_change_count_90d' => null,
                'importer_concentration_hhi' => null,
                'historical_port_count' => null,
                'primary_port_id' => null,
                'primary_port_share' => null,
                'is_new_port_for_vessel' => null,
                'same_port_streak' => null,
                'port_change_count_90d' => null,
                'port_concentration_hhi' => null,
                'historical_importer_port_pair_count' => null,
                'primary_importer_port_pair' => null,
                'primary_importer_port_pair_share' => null,
                'is_new_importer_port_pair' => null,
                'same_importer_port_pair_streak' => null,
                'importer_port_concentration_status' => null
            ],
            'supporting' => [
                'historical_port_comparable_count' => 0,
                'historical_port_insufficient_data_count' => 0,
                'historical_port_count_mismatch_count' => 0,
                'historical_port_identity_mismatch_count' => 0,
                'historical_weight_comparable_count' => 0,
                'historical_weight_mismatch_count' => 0,
                'previous_notification_count' => 0,
                'first_pps_event_date' => null,
                'last_pps_event_date' => null,
                'historical_notification_count_datetime_cutoff' => 0,
                'historical_notification_count_with_importer' => 0,
                'historical_notification_count_with_port' => 0,
                'historical_notification_count_with_importer_and_port' => 0,
                'primary_importer_status' => 'NO_HISTORY',
                'primary_importer_name' => null,
                'primary_port_status' => 'NO_HISTORY',
                'primary_port_name' => null,
                'primary_importer_port_pair_status' => 'NO_HISTORY',
                'primary_importer_port_pair_importer_name' => null,
                'primary_importer_port_pair_port_name' => null
            ],
            'warnings' => []
        ];
    }

    private static function fetchNotification($notification_id)
    {
        global $database;

        $sql = "
            SELECT
                id,
                vessel_master_id,
                notification_date,
                notification_time,
                TIMESTAMP(notification_date, COALESCE(NULLIF(notification_time, ''), '00:00:00')) AS notification_datetime
            FROM notifications
            WHERE id = :id
            LIMIT 1
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute([
            ':id' => (int)$notification_id
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    private static function fetchHistoricalNotifications($vessel_id, $notification_id, $cutoff_datetime)
    {
        global $database;

        $cacheKey = (int)$vessel_id . '|' . (int)$notification_id . '|' . (string)$cutoff_datetime;
        if (array_key_exists($cacheKey, self::$historicalNotificationCache)) {
            return self::$historicalNotificationCache[$cacheKey];
        }

        $sql = "
            SELECT
                n.id,
                n.notification_date,
                TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time, ''), '00:00:00')) AS notification_datetime
            FROM notifications n
            WHERE n.vessel_master_id = :vessel_id
              AND n.id <> :notification_id
              AND n.notification_date IS NOT NULL
              AND TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time, ''), '00:00:00')) < :cutoff_datetime
            ORDER BY notification_datetime DESC, n.id DESC
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute([
            ':vessel_id' => (int)$vessel_id,
            ':notification_id' => (int)$notification_id,
            ':cutoff_datetime' => (string)$cutoff_datetime,
        ]);

        self::$historicalNotificationCache[$cacheKey] = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return self::$historicalNotificationCache[$cacheKey];
    }

    private static function strictMappingSummary($vessel_id)
    {
        global $database;

        $sql = "
            SELECT
                COUNT(*) AS mapping_row_count,
                GROUP_CONCAT(DISTINCT match_method ORDER BY match_method SEPARATOR ',') AS match_methods
            FROM pps_vessel_mapping
            WHERE vessel_id = :vessel_id
              AND confidence_score = 100
              AND vessel_id IS NOT NULL
              AND (match_method IS NULL OR match_method <> 'UNMATCHED')
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute([
            ':vessel_id' => (int)$vessel_id
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $methods_raw = trim((string)($row['match_methods'] ?? ''));
        $methods = $methods_raw === '' ? [] : explode(',', $methods_raw);

        return [
            'has_strict_mapping' => ((int)($row['mapping_row_count'] ?? 0)) > 0,
            'mapping_row_count' => (int)($row['mapping_row_count'] ?? 0),
            'match_methods' => $methods
        ];
    }

    private static function ppsHistorySummary($vessel_id, $cutoff_date)
    {
        global $database;

        $sql = "
            SELECT
                COUNT(*) AS previous_entry_count,
                SUM(event_date >= DATE_SUB(:cutoff_date_7_from, INTERVAL 7 DAY) AND event_date < :cutoff_date_7_to) AS entry_count_7d,
                SUM(event_date >= DATE_SUB(:cutoff_date_30_from, INTERVAL 30 DAY) AND event_date < :cutoff_date_30_to) AS entry_count_30d,
                SUM(event_date >= DATE_SUB(:cutoff_date_90_from, INTERVAL 90 DAY) AND event_date < :cutoff_date_90_to) AS entry_count_90d,
                MIN(event_date) AS first_event_date,
                MAX(event_date) AS last_event_date,
                DATEDIFF(:cutoff_date_diff, MAX(event_date)) AS days_since_previous_entry
            FROM (
                SELECT
                    pc.id AS pps_event_id,
                    COALESCE(
                        pc.arep_date,
                        pc.berth_date,
                        pc.unloading_start_date,
                        pc.unloading_end_date
                    ) AS event_date
                FROM pps_port_calls pc
                INNER JOIN pps_vessel_mapping m
                    ON m.source_vessel_name = pc.vessel_name
                   AND COALESCE(m.source_registration_no, '') = COALESCE(pc.vessel_registration_no, '')
                WHERE m.vessel_id = :vessel_id
                  AND m.confidence_score = 100
                  AND m.vessel_id IS NOT NULL
                  AND (m.match_method IS NULL OR m.match_method <> 'UNMATCHED')
                  AND COALESCE(
                        pc.arep_date,
                        pc.berth_date,
                        pc.unloading_start_date,
                        pc.unloading_end_date
                  ) < :cutoff_date_event
                GROUP BY
                    pc.id,
                    COALESCE(
                        pc.arep_date,
                        pc.berth_date,
                        pc.unloading_start_date,
                        pc.unloading_end_date
                    )
            ) pps_events
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute([
            ':cutoff_date_7_from' => $cutoff_date,
            ':cutoff_date_7_to' => $cutoff_date,
            ':cutoff_date_30_from' => $cutoff_date,
            ':cutoff_date_30_to' => $cutoff_date,
            ':cutoff_date_90_from' => $cutoff_date,
            ':cutoff_date_90_to' => $cutoff_date,
            ':cutoff_date_diff' => $cutoff_date,
            ':vessel_id' => (int)$vessel_id,
            ':cutoff_date_event' => $cutoff_date
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'previous_entry_count' => (int)($row['previous_entry_count'] ?? 0),
            'entry_count_7d' => (int)($row['entry_count_7d'] ?? 0),
            'entry_count_30d' => (int)($row['entry_count_30d'] ?? 0),
            'entry_count_90d' => (int)($row['entry_count_90d'] ?? 0),
            'first_event_date' => $row['first_event_date'] ?? null,
            'last_event_date' => $row['last_event_date'] ?? null,
            'days_since_previous_entry' => isset($row['days_since_previous_entry']) ? (int)$row['days_since_previous_entry'] : null
        ];
    }

    private static function historicalPortCompliance($vessel_id, $notification_id, $cutoff_date)
    {
        $rows = self::fetchHistoricalNotifications($vessel_id, $notification_id, $cutoff_date);
        $notificationIds = array_map(static function (array $row): int {
            return (int)$row['id'];
        }, $rows);

        $notifiedMap = self::fetchDistinctCountMap('notification_port', 'notification_id', 'port_id', $notificationIds);
        $actualMap = self::fetchDistinctCountMap('transhipment_controls', 'notification_id', 'port_id', $notificationIds);
        $matchedMap = self::fetchMatchedPortCountMap($notificationIds);

        $previous_notification_count = count($rows);
        $comparable_count = 0;
        $insufficient_data_count = 0;
        $mismatch_count = 0;
        $port_count_mismatch_count = 0;
        $port_identity_mismatch_count = 0;

        foreach ($rows as $row) {
            $rowId = (int)$row['id'];
            $notified_count = $notifiedMap[$rowId] ?? 0;
            $actual_count = $actualMap[$rowId] ?? 0;
            $matched_count = $matchedMap[$rowId] ?? 0;

            if ($notified_count <= 0 || $actual_count <= 0) {
                $insufficient_data_count++;
                continue;
            }

            $comparable_count++;

            $port_count_mismatch = ($notified_count !== $actual_count);
            $port_identity_mismatch = ($matched_count !== $notified_count) || ($matched_count !== $actual_count);

            if ($port_count_mismatch) {
                $port_count_mismatch_count++;
            }

            if ($port_identity_mismatch) {
                $port_identity_mismatch_count++;
            }

            if ($port_count_mismatch || $port_identity_mismatch) {
                $mismatch_count++;
            }
        }

        return [
            'previous_notification_count' => $previous_notification_count,
            'comparable_count' => $comparable_count,
            'insufficient_data_count' => $insufficient_data_count,
            'mismatch_count' => $mismatch_count,
            'port_count_mismatch_count' => $port_count_mismatch_count,
            'port_identity_mismatch_count' => $port_identity_mismatch_count
        ];
    }

    private static function historicalWeightMismatch($vessel_id, $notification_id, $cutoff_date)
    {
        global $database;

        $rows = self::fetchHistoricalNotifications($vessel_id, $notification_id, $cutoff_date);
        $notificationIds = array_map(static function (array $row): int {
            return (int)$row['id'];
        }, $rows);

        if (empty($notificationIds)) {
            return [
                'comparable_count' => 0,
                'mismatch_count' => 0,
            ];
        }

        $placeholders = implode(',', array_fill(0, count($notificationIds), '?'));

        $sql = "
            SELECT
                SUM(
                    CASE
                        WHEN npw.excess_percent IS NOT NULL
                         AND tc.has_actual_weight = 1
                        THEN 1
                        ELSE 0
                    END
                ) AS comparable_count,
                SUM(
                    CASE
                        WHEN npw.excess_percent IS NOT NULL
                         AND tc.has_actual_weight = 1
                         AND ABS(npw.excess_percent) > 5
                        THEN 1
                        ELSE 0
                    END
                ) AS mismatch_count
            FROM (
                SELECT id
                FROM notifications
                WHERE id IN ($placeholders)
            ) n
            LEFT JOIN (
                SELECT
                    a.notification_id,
                    a.excess_percent
                FROM notification_preliminary_weight a
                INNER JOIN (
                    SELECT
                        notification_id,
                        MAX(id) AS latest_id
                    FROM notification_preliminary_weight
                    WHERE notification_id IN ($placeholders)
                    GROUP BY notification_id
                ) b
                    ON b.latest_id = a.id
            ) npw
                ON npw.notification_id = n.id
            LEFT JOIN (
                SELECT
                    notification_id,
                    CASE
                        WHEN SUM(actual_weight_kg IS NOT NULL) > 0 THEN 1
                        ELSE 0
                    END AS has_actual_weight
                FROM transhipment_controls
                WHERE notification_id IN ($placeholders)
                GROUP BY notification_id
            ) tc
                ON tc.notification_id = n.id
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute(array_merge($notificationIds, $notificationIds, $notificationIds));

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'comparable_count' => (int)($row['comparable_count'] ?? 0),
            'mismatch_count' => (int)($row['mismatch_count'] ?? 0)
        ];
    }

    private static function historicalImporterPortRelationship($vessel_id, $notification_id, $cutoff_datetime)
    {
        $result = [
            'features' => [
                'historical_importer_count' => null,
                'primary_importer_id' => null,
                'primary_importer_share' => null,
                'is_new_importer_for_vessel' => null,
                'same_importer_streak' => null,
                'importer_change_count_90d' => null,
                'importer_concentration_hhi' => null,
                'historical_port_count' => null,
                'primary_port_id' => null,
                'primary_port_share' => null,
                'is_new_port_for_vessel' => null,
                'same_port_streak' => null,
                'port_change_count_90d' => null,
                'port_concentration_hhi' => null,
                'historical_importer_port_pair_count' => null,
                'primary_importer_port_pair' => null,
                'primary_importer_port_pair_share' => null,
                'is_new_importer_port_pair' => null,
                'same_importer_port_pair_streak' => null,
                'importer_port_concentration_status' => null
            ],
            'supporting' => [
                'historical_notification_count_datetime_cutoff' => 0,
                'historical_notification_count_with_importer' => 0,
                'historical_notification_count_with_port' => 0,
                'historical_notification_count_with_importer_and_port' => 0,
                'primary_importer_status' => 'NO_HISTORY',
                'primary_importer_name' => null,
                'primary_port_status' => 'NO_HISTORY',
                'primary_port_name' => null,
                'primary_importer_port_pair_status' => 'NO_HISTORY',
                'primary_importer_port_pair_importer_name' => null,
                'primary_importer_port_pair_port_name' => null
            ],
            'warnings' => []
        ];

        $current_event = self::fetchNotificationEvent($notification_id);
        if (!$current_event) {
            $result['warnings'][] = 'REL_CURRENT_EVENT_NOT_FOUND';
            return $result;
        }

        $historical_events = self::fetchHistoricalNotificationEvents($vessel_id, $notification_id, $cutoff_datetime);

        $result['supporting']['historical_notification_count_datetime_cutoff'] = count($historical_events);

        $current_importers = self::parseSetKey($current_event['importer_set_key'] ?? null);
        $current_ports = self::parseSetKey($current_event['port_set_key'] ?? null);

        $importer_timeline_events = [];
        $port_timeline_events = [];
        $pair_timeline_events = [];
        $importer_events = [];
        $port_events = [];
        $pair_events = [];

        foreach ($historical_events as $event) {
            $importers = self::parseSetKey($event['importer_set_key'] ?? null);
            $ports = self::parseSetKey($event['port_set_key'] ?? null);

            $importer_timeline_events[] = [
                'datetime' => $event['notification_datetime'],
                'set_key' => self::setKeyFromIds($importers),
                'ids' => $importers
            ];

            $port_timeline_events[] = [
                'datetime' => $event['notification_datetime'],
                'set_key' => self::setKeyFromIds($ports),
                'ids' => $ports
            ];

            $pair_timeline_events[] = [
                'datetime' => $event['notification_datetime'],
                'importer_set_key' => self::setKeyFromIds($importers),
                'port_set_key' => self::setKeyFromIds($ports),
                'pairs' => self::buildPairs($importers, $ports)
            ];

            if (!empty($importers)) {
                $importer_events[] = [
                    'datetime' => $event['notification_datetime'],
                    'set_key' => self::setKeyFromIds($importers),
                    'ids' => $importers
                ];
            }

            if (!empty($ports)) {
                $port_events[] = [
                    'datetime' => $event['notification_datetime'],
                    'set_key' => self::setKeyFromIds($ports),
                    'ids' => $ports
                ];
            }

            if (!empty($importers) && !empty($ports)) {
                $pair_events[] = [
                    'datetime' => $event['notification_datetime'],
                    'importer_set_key' => self::setKeyFromIds($importers),
                    'port_set_key' => self::setKeyFromIds($ports),
                    'pairs' => self::buildPairs($importers, $ports)
                ];
            }
        }

        $result['supporting']['historical_notification_count_with_importer'] = count($importer_events);
        $result['supporting']['historical_notification_count_with_port'] = count($port_events);
        $result['supporting']['historical_notification_count_with_importer_and_port'] = count($pair_events);

        $importer_metrics = self::entityMetrics(
            $importer_events,
            $importer_timeline_events,
            $current_importers,
            'set_key',
            'ids'
        );

        $result['features']['historical_importer_count'] = $importer_metrics['historical_entity_count'];
        $result['features']['primary_importer_id'] = $importer_metrics['primary_entity_id'];
        $result['features']['primary_importer_share'] = $importer_metrics['primary_share'];
        $result['features']['is_new_importer_for_vessel'] = $importer_metrics['is_new_for_vessel'];
        $result['features']['same_importer_streak'] = $importer_metrics['same_set_streak'];
        $result['features']['importer_change_count_90d'] = $importer_metrics['change_count_90d'];
        $result['features']['importer_concentration_hhi'] = $importer_metrics['concentration_hhi'];
        $result['supporting']['primary_importer_status'] = $importer_metrics['primary_status'];

        if ($importer_metrics['primary_entity_id'] !== null) {
            $names = self::personNamesByIds([$importer_metrics['primary_entity_id']]);
            $result['supporting']['primary_importer_name'] = $names[$importer_metrics['primary_entity_id']] ?? null;
        }

        $port_metrics = self::entityMetrics(
            $port_events,
            $port_timeline_events,
            $current_ports,
            'set_key',
            'ids'
        );

        $result['features']['historical_port_count'] = $port_metrics['historical_entity_count'];
        $result['features']['primary_port_id'] = $port_metrics['primary_entity_id'];
        $result['features']['primary_port_share'] = $port_metrics['primary_share'];
        $result['features']['is_new_port_for_vessel'] = $port_metrics['is_new_for_vessel'];
        $result['features']['same_port_streak'] = $port_metrics['same_set_streak'];
        $result['features']['port_change_count_90d'] = $port_metrics['change_count_90d'];
        $result['features']['port_concentration_hhi'] = $port_metrics['concentration_hhi'];
        $result['supporting']['primary_port_status'] = $port_metrics['primary_status'];

        if ($port_metrics['primary_entity_id'] !== null) {
            $names = self::portNamesByIds([$port_metrics['primary_entity_id']]);
            $result['supporting']['primary_port_name'] = $names[$port_metrics['primary_entity_id']] ?? null;
        }

        $pair_metrics = self::pairMetrics($pair_events, $pair_timeline_events, $current_importers, $current_ports);

        $result['features']['historical_importer_port_pair_count'] = $pair_metrics['historical_pair_count'];
        $result['features']['primary_importer_port_pair'] = $pair_metrics['primary_pair'];
        $result['features']['primary_importer_port_pair_share'] = $pair_metrics['primary_share'];
        $result['features']['is_new_importer_port_pair'] = $pair_metrics['is_new_pair'];
        $result['features']['same_importer_port_pair_streak'] = $pair_metrics['same_pair_streak'];
        $result['features']['importer_port_concentration_status'] = $pair_metrics['concentration_status'];
        $result['supporting']['primary_importer_port_pair_status'] = $pair_metrics['primary_status'];

        if (!empty($pair_metrics['primary_pair'])) {
            $pair = $pair_metrics['primary_pair'];
            $importer_names = self::personNamesByIds([(int)$pair['importer_id']]);
            $port_names = self::portNamesByIds([(int)$pair['port_id']]);
            $result['supporting']['primary_importer_port_pair_importer_name'] = $importer_names[(int)$pair['importer_id']] ?? null;
            $result['supporting']['primary_importer_port_pair_port_name'] = $port_names[(int)$pair['port_id']] ?? null;
        }

        if ($pair_metrics['concentration_status'] === null) {
            $result['warnings'][] = 'IMPORTER_PORT_CONCENTRATION_THRESHOLD_PENDING';
        }

        return $result;
    }

    private static function fetchNotificationEvent($notification_id)
    {
        global $database;

        $sql = "
            SELECT
                n.id,
                TIMESTAMP(n.notification_date, COALESCE(NULLIF(n.notification_time, ''), '00:00:00')) AS notification_datetime
            FROM notifications n
            WHERE n.id = :notification_id
            LIMIT 1
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute([
            ':notification_id' => (int)$notification_id
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($row === null) {
            return null;
        }

        $notificationIds = [(int)$row['id']];
        $importerMap = self::fetchImporterAggregateMap($notificationIds);
        $portMap = self::fetchPortAggregateMap($notificationIds);

        $row['importer_set_key'] = $importerMap[(int)$row['id']]['importer_set_key'] ?? null;
        $row['importer_count'] = $importerMap[(int)$row['id']]['importer_count'] ?? null;
        $row['port_set_key'] = $portMap[(int)$row['id']]['port_set_key'] ?? null;
        $row['port_count'] = $portMap[(int)$row['id']]['port_count'] ?? null;

        return $row;
    }

    private static function fetchHistoricalNotificationEvents($vessel_id, $notification_id, $cutoff_datetime)
    {
        $rows = self::fetchHistoricalNotifications($vessel_id, $notification_id, $cutoff_datetime);
        if (empty($rows)) {
            return [];
        }

        $notificationIds = array_map(static function (array $row): int {
            return (int)$row['id'];
        }, $rows);

        $importerMap = self::fetchImporterAggregateMap($notificationIds);
        $portMap = self::fetchPortAggregateMap($notificationIds);

        foreach ($rows as &$row) {
            $rowId = (int)$row['id'];
            $row['importer_set_key'] = $importerMap[$rowId]['importer_set_key'] ?? null;
            $row['importer_count'] = $importerMap[$rowId]['importer_count'] ?? null;
            $row['port_set_key'] = $portMap[$rowId]['port_set_key'] ?? null;
            $row['port_count'] = $portMap[$rowId]['port_count'] ?? null;
        }
        unset($row);

        return $rows;
    }

    private static function fetchDistinctCountMap(string $table, string $groupColumn, string $valueColumn, array $notificationIds)
    {
        global $database;

        $ids = array_values(array_unique(array_filter(array_map('intval', $notificationIds), static function ($value) {
            return $value > 0;
        })));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = sprintf(
            'SELECT %s AS notification_id, COUNT(DISTINCT %s) AS item_count FROM %s WHERE %s IN (%s) AND %s IS NOT NULL GROUP BY %s',
            $groupColumn,
            $valueColumn,
            $table,
            $groupColumn,
            $placeholders,
            $valueColumn,
            $groupColumn
        );

        $stmt = $database->prepare($sql);
        $stmt->execute($ids);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['notification_id']] = (int)$row['item_count'];
        }

        return $result;
    }

    private static function fetchMatchedPortCountMap(array $notificationIds)
    {
        global $database;

        $ids = array_values(array_unique(array_filter(array_map('intval', $notificationIds), static function ($value) {
            return $value > 0;
        })));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT
                np.notification_id,
                COUNT(DISTINCT np.port_id) AS matched_count
            FROM notification_port np
            INNER JOIN transhipment_controls tc
                ON tc.notification_id = np.notification_id
               AND tc.port_id = np.port_id
            WHERE np.notification_id IN ($placeholders)
              AND np.port_id IS NOT NULL
            GROUP BY np.notification_id
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute($ids);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['notification_id']] = (int)$row['matched_count'];
        }

        return $result;
    }

    private static function fetchImporterAggregateMap(array $notificationIds)
    {
        global $database;

        $ids = array_values(array_unique(array_filter(array_map('intval', $notificationIds), static function ($value) {
            return $value > 0;
        })));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT
                npw.notification_id,
                GROUP_CONCAT(DISTINCT CAST(npwi.person_id AS CHAR) ORDER BY npwi.person_id SEPARATOR ',') AS importer_set_key,
                COUNT(DISTINCT npwi.person_id) AS importer_count
            FROM notification_preliminary_weight npw
            INNER JOIN notification_preliminary_weight_importers npwi
                ON npwi.notification_preliminary_weight_id = npw.id
            WHERE npw.notification_id IN ($placeholders)
              AND npwi.person_id IS NOT NULL
            GROUP BY npw.notification_id
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute($ids);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['notification_id']] = [
                'importer_set_key' => $row['importer_set_key'] ?? null,
                'importer_count' => isset($row['importer_count']) ? (int)$row['importer_count'] : null,
            ];
        }

        return $result;
    }

    private static function fetchPortAggregateMap(array $notificationIds)
    {
        global $database;

        $ids = array_values(array_unique(array_filter(array_map('intval', $notificationIds), static function ($value) {
            return $value > 0;
        })));

        if (empty($ids)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "
            SELECT
                np.notification_id,
                GROUP_CONCAT(DISTINCT CAST(np.port_id AS CHAR) ORDER BY np.port_id SEPARATOR ',') AS port_set_key,
                COUNT(DISTINCT np.port_id) AS port_count
            FROM notification_port np
            WHERE np.notification_id IN ($placeholders)
              AND np.port_id IS NOT NULL
            GROUP BY np.notification_id
        ";

        $stmt = $database->prepare($sql);
        $stmt->execute($ids);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row['notification_id']] = [
                'port_set_key' => $row['port_set_key'] ?? null,
                'port_count' => isset($row['port_count']) ? (int)$row['port_count'] : null,
            ];
        }

        return $result;
    }

    private static function entityMetrics(array $events, array $timeline_events, array $current_ids, $set_key_field, $ids_field)
    {
        $history_entity_ids = [];
        $presence_count = [];

        foreach ($events as $event) {
            foreach ($event[$ids_field] as $id) {
                $history_entity_ids[$id] = true;
                if (!isset($presence_count[$id])) {
                    $presence_count[$id] = 0;
                }
                $presence_count[$id]++;
            }
        }

        $comparable_count = count($events);
        $historical_entity_count = $comparable_count > 0 ? count($history_entity_ids) : null;

        $primary_entity_id = null;
        $primary_share = null;
        $primary_status = 'NO_HISTORY';

        if (!empty($presence_count) && $comparable_count > 0) {
            $max = max($presence_count);
            $leaders = [];
            foreach ($presence_count as $id => $cnt) {
                if ($cnt === $max) {
                    $leaders[] = (int)$id;
                }
            }

            if (count($leaders) === 1) {
                $primary_entity_id = $leaders[0];
                $primary_share = $max / $comparable_count;
                $primary_status = 'UNIQUE';
            } else {
                $primary_status = 'TIED';
            }
        }

        $is_new = null;
        if (!empty($current_ids) && !empty($history_entity_ids)) {
            $is_new = 0;
            foreach ($current_ids as $id) {
                if (!isset($history_entity_ids[$id])) {
                    $is_new = 1;
                    break;
                }
            }
        }

        $same_streak = self::sameSetStreak($timeline_events, $current_ids, $set_key_field);
        $change_count_90d = self::setChangeCount90d($events, $set_key_field);

        $hhi = null;
        if ($comparable_count > 0 && !empty($presence_count)) {
            $hhi_sum = 0.0;
            foreach ($presence_count as $cnt) {
                $share = ((float)$cnt) / ((float)$comparable_count);
                $hhi_sum += ($share * $share);
            }
            $hhi = $hhi_sum;
        }

        return [
            'historical_entity_count' => $historical_entity_count,
            'primary_entity_id' => $primary_entity_id,
            'primary_share' => $primary_share,
            'is_new_for_vessel' => $is_new,
            'same_set_streak' => $same_streak,
            'change_count_90d' => $change_count_90d,
            'concentration_hhi' => $hhi,
            'primary_status' => $primary_status
        ];
    }

    private static function pairMetrics(array $events, array $timeline_events, array $current_importers, array $current_ports)
    {
        $pair_presence_count = [];

        foreach ($events as $event) {
            foreach ($event['pairs'] as $pair_key => $pair) {
                if (!isset($pair_presence_count[$pair_key])) {
                    $pair_presence_count[$pair_key] = [
                        'count' => 0,
                        'importer_id' => $pair['importer_id'],
                        'port_id' => $pair['port_id']
                    ];
                }
                $pair_presence_count[$pair_key]['count']++;
            }
        }

        $comparable_count = count($events);
        $historical_pair_count = $comparable_count > 0 ? count($pair_presence_count) : null;

        $primary_pair = null;
        $primary_share = null;
        $primary_status = 'NO_HISTORY';

        if (!empty($pair_presence_count) && $comparable_count > 0) {
            $max = 0;
            foreach ($pair_presence_count as $row) {
                if ($row['count'] > $max) {
                    $max = $row['count'];
                }
            }

            $leaders = [];
            foreach ($pair_presence_count as $pair_key => $row) {
                if ($row['count'] === $max) {
                    $leaders[$pair_key] = $row;
                }
            }

            if (count($leaders) === 1) {
                $only = array_values($leaders)[0];
                $primary_pair = [
                    'importer_id' => (int)$only['importer_id'],
                    'port_id' => (int)$only['port_id']
                ];
                $primary_share = ((float)$max) / ((float)$comparable_count);
                $primary_status = 'UNIQUE';
            } else {
                $primary_status = 'TIED';
            }
        }

        $is_new_pair = null;
        $current_pairs = self::buildPairs($current_importers, $current_ports);
        if (!empty($current_pairs) && !empty($pair_presence_count)) {
            $is_new_pair = 0;
            foreach ($current_pairs as $pair_key => $pair) {
                if (!isset($pair_presence_count[$pair_key])) {
                    $is_new_pair = 1;
                    break;
                }
            }
        }

        $same_pair_streak = self::samePairStreak($timeline_events, $current_importers, $current_ports);

        $concentration_status = null;
        if ($comparable_count === 0) {
            $concentration_status = 'NO_HISTORY';
        }

        return [
            'historical_pair_count' => $historical_pair_count,
            'primary_pair' => $primary_pair,
            'primary_share' => $primary_share,
            'is_new_pair' => $is_new_pair,
            'same_pair_streak' => $same_pair_streak,
            'concentration_status' => $concentration_status,
            'primary_status' => $primary_status
        ];
    }

    private static function sameSetStreak(array $events, array $current_ids, $set_key_field)
    {
        if (empty($current_ids) || empty($events)) {
            return null;
        }

        $current_key = self::setKeyFromIds($current_ids);
        $count = 0;

        foreach ($events as $event) {
            $event_key = (string)($event[$set_key_field] ?? '');
            if ($event_key === '') {
                break;
            }

            if ($event_key === $current_key) {
                $count++;
                continue;
            }

            break;
        }

        return $count;
    }

    private static function setChangeCount90d(array $events, $set_key_field)
    {
        if (count($events) < 2) {
            return null;
        }

        $latest_datetime = strtotime((string)$events[0]['datetime']);
        if ($latest_datetime === false) {
            return null;
        }

        $window_start = $latest_datetime - (90 * 24 * 60 * 60);
        $window_events = [];

        foreach ($events as $event) {
            $dt = strtotime((string)$event['datetime']);
            if ($dt === false) {
                continue;
            }

            if ($dt >= $window_start && (string)($event[$set_key_field] ?? '') !== '') {
                $window_events[] = [
                    'datetime' => $dt,
                    'set_key' => (string)$event[$set_key_field]
                ];
            }
        }

        if (count($window_events) < 2) {
            return null;
        }

        usort($window_events, function ($a, $b) {
            return $a['datetime'] <=> $b['datetime'];
        });

        $changes = 0;
        for ($i = 1; $i < count($window_events); $i++) {
            if ($window_events[$i]['set_key'] !== $window_events[$i - 1]['set_key']) {
                $changes++;
            }
        }

        return $changes;
    }

    private static function samePairStreak(array $events, array $current_importers, array $current_ports)
    {
        if (empty($current_importers) || empty($current_ports) || empty($events)) {
            return null;
        }

        $current_importer_key = self::setKeyFromIds($current_importers);
        $current_port_key = self::setKeyFromIds($current_ports);

        $count = 0;
        foreach ($events as $event) {
            if (
                (string)($event['importer_set_key'] ?? '') === '' ||
                (string)($event['port_set_key'] ?? '') === ''
            ) {
                break;
            }

            if (
                (string)$event['importer_set_key'] === $current_importer_key &&
                (string)$event['port_set_key'] === $current_port_key
            ) {
                $count++;
                continue;
            }

            break;
        }

        return $count;
    }

    private static function buildPairs(array $importer_ids, array $port_ids)
    {
        $pairs = [];

        if (empty($importer_ids) || empty($port_ids)) {
            return $pairs;
        }

        foreach ($importer_ids as $importer_id) {
            foreach ($port_ids as $port_id) {
                $key = $importer_id . ':' . $port_id;
                $pairs[$key] = [
                    'importer_id' => (int)$importer_id,
                    'port_id' => (int)$port_id
                ];
            }
        }

        return $pairs;
    }

    private static function parseSetKey($set_key)
    {
        $raw = trim((string)$set_key);
        if ($raw === '') {
            return [];
        }

        $parts = explode(',', $raw);
        $ids = [];
        foreach ($parts as $part) {
            $id = (int)trim($part);
            if ($id > 0) {
                $ids[$id] = true;
            }
        }

        $result = array_keys($ids);
        sort($result, SORT_NUMERIC);
        return $result;
    }

    private static function setKeyFromIds(array $ids)
    {
        if (empty($ids)) {
            return '';
        }

        $unique = [];
        foreach ($ids as $id) {
            $v = (int)$id;
            if ($v > 0) {
                $unique[$v] = true;
            }
        }

        $keys = array_keys($unique);
        sort($keys, SORT_NUMERIC);
        return implode(',', $keys);
    }

    private static function personNamesByIds(array $person_ids)
    {
        global $database;

        $ids = array_values(array_filter(array_map('intval', $person_ids), function ($v) {
            return $v > 0;
        }));

        if (empty($ids)) {
            return [];
        }

        $result = [];
        $missingIds = [];
        foreach ($ids as $id) {
            if (array_key_exists($id, self::$personNameCache)) {
                $result[$id] = self::$personNameCache[$id];
                continue;
            }

            $missingIds[] = $id;
        }

        if (empty($missingIds)) {
            return $result;
        }

        $placeholders = implode(',', array_fill(0, count($missingIds), '?'));
        $sql = "SELECT id, full_name FROM ref_person WHERE id IN ($placeholders)";
        $stmt = $database->prepare($sql);
        $stmt->execute($missingIds);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $personId = (int)$row['id'];
            self::$personNameCache[$personId] = (string)$row['full_name'];
            $result[$personId] = self::$personNameCache[$personId];
        }

        foreach ($missingIds as $id) {
            if (!array_key_exists($id, $result) && array_key_exists($id, self::$personNameCache)) {
                $result[$id] = self::$personNameCache[$id];
            }
        }

        return $result;
    }

    private static function portNamesByIds(array $port_ids)
    {
        global $database;

        $ids = array_values(array_filter(array_map('intval', $port_ids), function ($v) {
            return $v > 0;
        }));

        if (empty($ids)) {
            return [];
        }

        $result = [];
        $missingIds = [];
        foreach ($ids as $id) {
            if (array_key_exists($id, self::$portNameCache)) {
                $result[$id] = self::$portNameCache[$id];
                continue;
            }

            $missingIds[] = $id;
        }

        if (empty($missingIds)) {
            return $result;
        }

        $placeholders = implode(',', array_fill(0, count($missingIds), '?'));
        $sql = "SELECT id, port_name_th FROM ref_port WHERE id IN ($placeholders)";
        $stmt = $database->prepare($sql);
        $stmt->execute($missingIds);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $portId = (int)$row['id'];
            self::$portNameCache[$portId] = (string)$row['port_name_th'];
            $result[$portId] = self::$portNameCache[$portId];
        }

        foreach ($missingIds as $id) {
            if (!array_key_exists($id, $result) && array_key_exists($id, self::$portNameCache)) {
                $result[$id] = self::$portNameCache[$id];
            }
        }

        return $result;
    }
}
