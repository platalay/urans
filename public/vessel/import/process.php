<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';
require_once PRIVATE_PATH . '/classes/SimpleXLSX.php';
require_once PRIVATE_PATH . '/helpers/vessel_data.php';
use Shuchkin\SimpleXLSX;

require_login();
require_roles(['superuser', 'admin', 'liaison', 'neighboring']);

function vessel_normalize_header($value): string
{
    $value = trim((string) $value);
    $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value);
    $value = preg_replace('/\s+/u', '_', $value);

    return strtolower((string) $value);
}

function vessel_cell_value(array $row, array $header_map, string $header): string
{
    if (!isset($header_map[$header])) {
        return '';
    }

    $value = $row[$header_map[$header]] ?? '';

    return trim((string) $value);
}

function vessel_import_reject(
    string $message,
    string $reason,
    string $message_type = 'warning',
    ?array $duplicate_batch_notice = null
): void {
    global $session;
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $message_type;

    if ($duplicate_batch_notice !== null) {
        $_SESSION['duplicate_batch_notice'] = $duplicate_batch_notice;
    }

    Audit::log(
        'VESSEL_IMPORT_REJECTED',
        'etl_import_batches',
        null,
        $reason
    );

    NotificationService::dispatch('VESSEL_IMPORT_REJECTED', [
        'actor_id' => $session->get_user_id(),
        'title'    => t('vessel', 'import_rejected_title'),
        'message' => sprintf(
            t('vessel', 'import_rejected_notification'),
            $reason
        ),
        'link_url' => url_for('/vessel/batches/index.php')
    ]);



    redirect_to(url_for('/vessel/import.php'));
}

function vessel_merge_batch_to_master(PDO $database, int $batch_id): array
{
    $result = [
        'vessel_inserted' => 0,
        'vessel_updated' => 0,
        'vessel_matched' => 0,
        'vessel_conflict' => 0,
        'vessel_skipped' => 0,
        'errors' => 0,
        'license_inserted' => 0,
        'license_existing_updated' => 0,
        'license_not_processed' => 0,
        'license_no_license' => 0,
        'registry_conflict' => 0,
        'name_ambiguous' => 0,
        'license_master_conflict' => 0,
    ];

    $matching_scope_sql = " AND flag_country = 'MYANMAR'";

    $stmt_error_rows = $database->prepare(
        "
        UPDATE vessel_snapshot
        SET
            vessel_action = 'ERROR',
            license_action = 'NOT_PROCESSED',
            conflict_type = NULL
        WHERE batch_id = :batch_id
          AND row_status = 'ERROR'
        "
    );
    error_log('MERGE-ERROR-ROWS-EXECUTE');
    $stmt_error_rows->execute([':batch_id' => $batch_id]);

    $sql_rows = "
        SELECT
            id,
            row_no,
            license_no,
            license_expiry_date,
            vessel_name,
            owner_name,
            vessel_type,
            flag_country,
            registry_id,
            length_m,
            width_m,
            gross_tonnage_gt,
            row_status,
            error_message,
            raw_payload_json
        FROM vessel_snapshot
        WHERE batch_id = :batch_id
          AND row_status IN ('OK', 'WARNING')
        ORDER BY row_no ASC
    ";
    $stmt_rows = $database->prepare($sql_rows);
    error_log('MERGE-ROWS-EXECUTE');
    $stmt_rows->execute([':batch_id' => $batch_id]);
    $rows = $stmt_rows->fetchAll(PDO::FETCH_ASSOC);

    $stmt_matching_master = $database->prepare(
        "
        SELECT id, vessel_name, registry_id, license_no, flag_country, deleted_at
        FROM vessel_master
        ORDER BY id ASC
        "
    );
    $stmt_matching_master->execute();
    $all_master_rows = $stmt_matching_master->fetchAll(PDO::FETCH_ASSOC);
    $matching_master_rows = array_values(array_filter(
        $all_master_rows,
        static function (array $master): bool {
            return ($master['deleted_at'] ?? null) === null;
        }
    ));

    $stmt_matching_licenses = $database->prepare(
        "
        SELECT id, vessel_id, license_no
        FROM vessel_licenses
        ORDER BY id ASC
        "
    );
    $stmt_matching_licenses->execute();
    $matching_license_rows = $stmt_matching_licenses->fetchAll(PDO::FETCH_ASSOC);
    $scoped_master_rows = array_values(array_filter(
        $matching_master_rows,
        static function (array $master): bool {
            return ($master['flag_country'] ?? null) === 'MYANMAR';
        }
    ));

    $stmt_get_master = $database->prepare(
        "
        SELECT
            id,
            license_no,
            vessel_name,
            owner_name,
            vessel_type,
            flag_country,
            registry_id,
            length_m,
            width_m,
            gross_tonnage_gt,
            deleted_at
        FROM vessel_master
        WHERE id = :vessel_id
          AND deleted_at IS NULL
                " . $matching_scope_sql . "
        LIMIT 1
                FOR UPDATE
        "
    );

    $stmt_update_master = $database->prepare(
        "
        UPDATE vessel_master
        SET
            license_no = :license_no,
            vessel_name = :vessel_name,
            owner_name = :owner_name,
            vessel_type = :vessel_type,
            flag_country = :flag_country,
            registry_id = :registry_id,
            length_m = :length_m,
            width_m = :width_m,
            gross_tonnage_gt = :gross_tonnage_gt,
            last_seen_batch_id = :batch_id,
            last_seen_at = NOW(),
            updated_at = NOW()
        WHERE id = :vessel_id
        " . $matching_scope_sql . "
        LIMIT 1
        "
    );

    $stmt_insert_master = $database->prepare(
        "
        INSERT INTO vessel_master (
            license_no,
            vessel_name,
            owner_name,
            vessel_type,
            flag_country,
            registry_id,
            length_m,
            width_m,
            gross_tonnage_gt,
            source_system,
            data_status,
            first_seen_batch_id,
            last_seen_batch_id,
            last_seen_at,
            created_at,
            updated_at
        ) VALUES (
            :license_no,
            :vessel_name,
            :owner_name,
            :vessel_type,
            :flag_country,
            :registry_id,
            :length_m,
            :width_m,
            :gross_tonnage_gt,
            'MYANMAR_REGISTRY',
            'ACTIVE',
            :first_seen_batch_id,
            :last_seen_batch_id,
            NOW(),
            NOW(),
            NOW()
        )
        "
    );

    $stmt_update_license = $database->prepare(
        "
        UPDATE vessel_licenses
        SET
            license_no = :license_no,
            expiry_date = :expiry_date,
            source_system = :source_system,
            last_seen_batch_id = :last_seen_batch_id,
            last_seen_at = NOW(),
            updated_at = NOW()
        WHERE id = :id
          AND vessel_id = :vessel_id
        LIMIT 1
        "
    );

    $stmt_insert_license = $database->prepare(
        "
        INSERT INTO vessel_licenses (
            vessel_id,
            license_no,
            expiry_date,
            source_system,
            first_seen_batch_id,
            last_seen_batch_id,
            first_seen_at,
            last_seen_at,
            is_active,
            created_at,
            updated_at
        ) VALUES (
            :vessel_id,
            :license_no,
            :expiry_date,
            :source_system,
            :first_seen_batch_id,
            :last_seen_batch_id,
            NOW(),
            NOW(),
            1,
            NOW(),
            NOW()
        )
        "
    );

    $stmt_update_snapshot = $database->prepare(
        "
        UPDATE vessel_snapshot
        SET
            vessel_id = :vessel_id,
            vessel_action = :vessel_action,
            license_action = :license_action,
            conflict_type = :conflict_type,
            row_status = :row_status,
            error_message = :error_message,
            raw_payload_json = :raw_payload_json
        WHERE id = :snapshot_id
        LIMIT 1
        "
    );

    $status_vessel_ids = [];
    foreach ($rows as $row) {
        $snapshot_id = (int) ($row['id'] ?? 0);
        $license_no = vessel_import_normalize_whitespace((string) ($row['license_no'] ?? ''));
        $incoming_license_no = $license_no;
        $vessel_name = vessel_import_normalize_whitespace((string) ($row['vessel_name'] ?? ''));
        $owner_name = trim((string) ($row['owner_name'] ?? ''));
        $vessel_type = trim((string) ($row['vessel_type'] ?? ''));
        $flag_country = trim((string) ($row['flag_country'] ?? ''));
        $registry_id = vessel_import_normalize_whitespace((string) ($row['registry_id'] ?? ''));
        $length_m = $row['length_m'];
        $width_m = $row['width_m'];
        $gross_tonnage_gt = $row['gross_tonnage_gt'];

        $resolved_vessel_id = null;
        $vessel_action = 'SKIPPED';
        $license_action = 'NOT_PROCESSED';
        $conflict_type = null;
        $row_status = (string) ($row['row_status'] ?? 'OK');
        $error_message = $row['error_message'] !== null ? (string) $row['error_message'] : null;

        $payload = [];
        if (!empty($row['raw_payload_json'])) {
            $decoded = json_decode((string) $row['raw_payload_json'], true);
            if (is_array($decoded)) {
                $payload = $decoded;
            }
        }

        foreach (['length_m', 'width_m', 'gross_tonnage_gt'] as $field) {
            if (array_key_exists($field, $payload)) {
                ${$field} = $payload[$field];
            }
        }

        if ($registry_id === '') {
            $vessel_action = 'ERROR';
            $license_action = 'NOT_PROCESSED';
            $row_status = 'ERROR';
            $error_message = 'REGISTRY_ID_MISSING: registry_id is required to identify a Myanmar vessel';
            $result['errors']++;
        } else {
            $master_row = null;

            if ($registry_id !== '') {
                error_log('MERGE-FIND-REGISTRY-EXECUTE');
                $registry_matches = vessel_import_find_normalized_matches($database, $scoped_master_rows, 'vessel_master', 'registry_id', $registry_id);
                $registry_count = count($registry_matches);
                $foreign_registry_only = false;
                $foreign_master_rows = array_values(array_filter(
                    $matching_master_rows,
                    static function (array $master): bool {
                        return ($master['flag_country'] ?? '') !== 'MYANMAR';
                    }
                ));
                $foreign_registry_matches = vessel_import_find_normalized_matches($database, $foreign_master_rows, 'vessel_master', 'registry_id', $registry_id);
                if ($foreign_registry_matches !== []) {
                    $registry_matches = $foreign_registry_matches;
                    $registry_count = count($foreign_registry_matches);
                    $foreign_registry_only = true;
                }

                if ($registry_count === 1 && !$foreign_registry_only) {
                    $resolved_vessel_id = (int) $registry_matches[0]['id'];
                } elseif ($registry_count > 1 || $foreign_registry_only) {
                    $ids = array_map(
                        static function ($match): string {
                            return (string) ((int) ($match['id'] ?? 0));
                        },
                        $registry_matches
                    );
                    $vessel_action = 'CONFLICT';
                    $license_action = 'NOT_PROCESSED';
                    $conflict_type = 'REGISTRY_CONFLICT';
                    $row_status = 'ERROR';
                    $error_message = 'REGISTRY_CONFLICT: registry_id=' . $registry_id
                        . ($foreign_registry_only ? ' exists outside MYANMAR; vessel_id=[' : ' matched vessel_id=[')
                        . implode(',', $ids) . ']';
                    $result['vessel_conflict']++;
                    $result['registry_conflict']++;
                    $result['license_not_processed']++;
                    $result['errors']++;
                }
            }

            if ($conflict_type === null) {
                $incoming = [
                    'vessel_name' => $vessel_name,
                    'license_no' => $license_no,
                    'owner_name' => $owner_name,
                    'vessel_type' => $vessel_type,
                    'flag_country' => 'MYANMAR',
                    'registry_id' => $registry_id,
                    'length_m' => $length_m,
                    'width_m' => $width_m,
                    'gross_tonnage_gt' => $gross_tonnage_gt,
                ];
                if ($resolved_vessel_id !== null) {
                    $stmt_get_master->execute([':vessel_id' => $resolved_vessel_id]);
                    $master_row = $stmt_get_master->fetch(PDO::FETCH_ASSOC) ?: null;
                    if (!$master_row) {
                        throw new RuntimeException('Resolved vessel no longer available.');
                    }
                    $effective = vessel_import_normalize_fields(vessel_data_effective($master_row, $incoming));
                    $effective['license_no'] = $license_no !== ''
                        ? $license_no
                        : vessel_import_normalize_whitespace((string) ($master_row['license_no'] ?? ''));
                } else {
                    $effective = vessel_import_normalize_fields($incoming);
                    $effective['license_no'] = $license_no;
                    $effective['vessel_type'] = $vessel_type !== '' ? $vessel_type : 'Carrier';
                }
                $effective_errors = vessel_data_validation($effective);
                if (!empty($effective_errors)) {
                    $field = array_key_first($effective_errors);
                    $key = $effective_errors[$field];
                    $vessel_action = 'ERROR';
                    $license_action = 'NOT_PROCESSED';
                    $row_status = 'ERROR';
                    $error_message = $key === 'invalid_field_value'
                        ? 'DQF-VALIDATION: ' . $field
                        : strtoupper(str_replace(['dqf_', '_message'], ['DQF-', ''], $key)) . ': ' . $field;
                    $result['errors']++;
                } else {
                    $effective_license_no = $effective['license_no'];
                    $registry_id = $effective['registry_id'];
                    $vessel_name = $effective['vessel_name'];
                    $owner_name = $effective['owner_name'] ?? '';
                    $vessel_type = $effective['vessel_type'];
                    $flag_country = $effective['flag_country'] ?? '';
                    $registry_id = $effective['registry_id'] ?? '';
                    $length_m = $effective['length_m'];
                    $width_m = $effective['width_m'];
                    $gross_tonnage_gt = $effective['gross_tonnage_gt'] ?? null;
                    $row_status = $gross_tonnage_gt === null || $gross_tonnage_gt === '' || (float) $gross_tonnage_gt <= 0 ? 'WARNING' : 'OK';
                    $error_message = $row_status === 'WARNING' ? 'DQF-W001: gross_tonnage_gt ไม่มีข้อมูล' : null;
                }
            }

            if ($conflict_type === null && $vessel_action !== 'ERROR' && $registry_id !== '') {
                $registry_conflicts = vessel_import_find_normalized_matches($database, $all_master_rows, 'vessel_master', 'registry_id', $registry_id);
                $registry_conflicts = array_values(array_filter(
                    $registry_conflicts,
                    static function (array $master) use ($resolved_vessel_id): bool {
                        return $resolved_vessel_id === null || (int) $master['id'] !== $resolved_vessel_id;
                    }
                ));
                if ($registry_conflicts !== []) {
                    $ids = array_map(static function (array $master): string {
                        return (string) ((int) $master['id']);
                    }, $registry_conflicts);
                    $vessel_action = 'CONFLICT';
                    $license_action = 'NOT_PROCESSED';
                    $conflict_type = 'REGISTRY_CONFLICT';
                    $row_status = 'ERROR';
                    $error_message = 'REGISTRY_CONFLICT: registry_id=' . $registry_id . ' matched vessel_id=[' . implode(',', $ids) . ']';
                    $resolved_vessel_id = null;
                    $result['vessel_conflict']++;
                    $result['registry_conflict']++;
                    $result['license_not_processed']++;
                    $result['errors']++;
                }
            }

            if ($conflict_type === null && $vessel_action !== 'ERROR' && $effective_license_no !== '') {
                $license_master_matches = vessel_import_find_normalized_matches($database, $all_master_rows, 'vessel_master', 'license_no', $effective_license_no);
                $license_master_matches = array_values(array_filter(
                    $license_master_matches,
                    static function (array $master) use ($resolved_vessel_id): bool {
                        return $resolved_vessel_id === null || (int) $master['id'] !== $resolved_vessel_id;
                    }
                ));
                $license_matches = $incoming_license_no === ''
                    ? []
                    : vessel_import_find_normalized_matches($database, $matching_license_rows, 'vessel_licenses', 'license_no', $incoming_license_no);
                $license_matches_other_vessel = array_values(array_filter(
                    $license_matches,
                    static function (array $license) use ($resolved_vessel_id): bool {
                        return $resolved_vessel_id === null || (int) $license['vessel_id'] !== $resolved_vessel_id;
                    }
                ));

                if (count($license_master_matches) > 0 || count($license_matches) > 1 || count($license_matches_other_vessel) > 0) {
                    $master_ids = array_map(static function (array $master): string {
                        return (string) ((int) $master['id']);
                    }, $license_master_matches);
                    $license_ids = array_map(static function (array $license): string {
                        return (string) ((int) $license['id']);
                    }, $license_matches);
                    $vessel_action = 'CONFLICT';
                    $license_action = 'NOT_PROCESSED';
                    $conflict_type = 'LICENSE_MASTER_CONFLICT';
                    $row_status = 'ERROR';
                    $error_message = 'LICENSE_MASTER_CONFLICT: license_no=' . $effective_license_no
                        . ' vessel_master_id=[' . implode(',', $master_ids) . ']'
                        . ' vessel_license_id=[' . implode(',', $license_ids) . ']';
                    $resolved_vessel_id = null;
                    $result['vessel_conflict']++;
                    $result['license_master_conflict']++;
                    $result['license_not_processed']++;
                    $result['errors']++;
                }
            }

            if ($resolved_vessel_id === null && $conflict_type === null && $vessel_action !== 'ERROR') {
                // Legacy compatibility only.
                // Canonical license data is stored in vessel_licenses.
                // Pending refactor.
                error_log('MERGE-INSERT-MASTER-EXECUTE');
                $stmt_insert_master->execute([
                    ':license_no' => $effective_license_no,
                    ':vessel_name' => $vessel_name,
                    ':owner_name' => $owner_name !== '' ? $owner_name : null,
                    ':vessel_type' => $vessel_type !== '' ? $vessel_type : 'Carrier',
                    ':flag_country' => $flag_country !== '' ? $flag_country : null,
                    ':registry_id' => $registry_id !== '' ? $registry_id : null,
                    ':length_m' => $length_m,
                    ':width_m' => $width_m,
                    ':gross_tonnage_gt' => $gross_tonnage_gt,
                    ':first_seen_batch_id' => $batch_id,
                    ':last_seen_batch_id' => $batch_id,
                ]);

                $resolved_vessel_id = (int) $database->lastInsertId();
                $inserted_master = [
                    'id' => $resolved_vessel_id,
                    'vessel_name' => $vessel_name,
                    'registry_id' => $registry_id,
                    'license_no' => $effective_license_no,
                    'flag_country' => $flag_country,
                    'deleted_at' => null,
                ];
                $all_master_rows[] = $inserted_master;
                $matching_master_rows[] = $inserted_master;
                $scoped_master_rows[] = $inserted_master;
                $vessel_action = 'INSERTED';
                $result['vessel_inserted']++;
            }

            if ($resolved_vessel_id !== null && $conflict_type === null && !in_array($vessel_action, ['INSERTED', 'ERROR'], true)) {
                error_log('MERGE-GET-MASTER-EXECUTE');
                $stmt_get_master->execute([':vessel_id' => $resolved_vessel_id]);
                $master_row = $stmt_get_master->fetch(PDO::FETCH_ASSOC) ?: null;

                if (!$master_row) {
                    $vessel_action = 'ERROR';
                    $license_action = 'NOT_PROCESSED';
                    $row_status = 'ERROR';
                    $error_message = 'Resolved vessel_id not found in vessel_master';
                    $result['errors']++;
                } else {
                    $changed = !empty(vessel_data_changes($master_row, $effective));

                    if ($changed) {
                        error_log('MERGE-UPDATE-MASTER-EXECUTE');
                        $stmt_update_master->execute([
                            ':license_no' => $effective_license_no !== '' ? $effective_license_no : null,
                            ':vessel_name' => $vessel_name,
                            ':owner_name' => $owner_name !== '' ? $owner_name : null,
                            ':vessel_type' => $vessel_type !== '' ? $vessel_type : 'Carrier',
                            ':flag_country' => $flag_country !== '' ? $flag_country : null,
                            ':registry_id' => $registry_id !== '' ? $registry_id : null,
                            ':length_m' => $length_m,
                            ':width_m' => $width_m,
                            ':gross_tonnage_gt' => $gross_tonnage_gt,
                            ':batch_id' => $batch_id,
                            ':vessel_id' => $resolved_vessel_id,
                        ]);
                        foreach ($matching_master_rows as &$matching_master) {
                            if ((int) $matching_master['id'] === $resolved_vessel_id) {
                                $matching_master['license_no'] = $effective_license_no;
                                $matching_master['vessel_name'] = $vessel_name;
                                $matching_master['registry_id'] = $registry_id;
                                $matching_master['flag_country'] = $flag_country;
                                break;
                            }
                        }
                        unset($matching_master);
                        foreach ($all_master_rows as &$all_master) {
                            if ((int) $all_master['id'] === $resolved_vessel_id) {
                                $all_master['license_no'] = $effective_license_no;
                                $all_master['vessel_name'] = $vessel_name;
                                $all_master['registry_id'] = $registry_id;
                                $all_master['flag_country'] = $flag_country;
                                break;
                            }
                        }
                        unset($all_master);
                        foreach ($scoped_master_rows as &$scoped_master) {
                            if ((int) $scoped_master['id'] === $resolved_vessel_id) {
                                $scoped_master['license_no'] = $effective_license_no;
                                $scoped_master['vessel_name'] = $vessel_name;
                                $scoped_master['registry_id'] = $registry_id;
                                $scoped_master['flag_country'] = $flag_country;
                                break;
                            }
                        }
                        unset($scoped_master);

                        $vessel_action = 'UPDATED';
                        $result['vessel_updated']++;
                    } else {
                        $vessel_action = 'MATCHED';
                        $result['vessel_matched']++;
                    }
                }
            }

            if ($resolved_vessel_id !== null && $conflict_type === null && $vessel_action !== 'ERROR') {
                if ($incoming_license_no === '') {
                    $license_action = 'NO_LICENSE';
                    $result['license_no_license']++;
                } else {
                    $license_row = count($license_matches) === 1 ? $license_matches[0] : null;

                    if ($license_row) {
                        error_log('MERGE-UPDATE-LICENSE-EXECUTE');
                        $stmt_update_license->execute([
                            ':license_no' => $incoming_license_no,
                            ':expiry_date' => $row['license_expiry_date'],
                            ':source_system' => 'MYANMAR_REGISTRY',
                            ':last_seen_batch_id' => $batch_id,
                            ':id' => (int) $license_row['id'],
                            ':vessel_id' => $resolved_vessel_id,
                        ]);
                        foreach ($matching_license_rows as &$matching_license) {
                            if ((int) $matching_license['id'] === (int) $license_row['id']) {
                                $matching_license['license_no'] = $incoming_license_no;
                                $matching_license['expiry_date'] = $row['license_expiry_date'];
                                break;
                            }
                        }
                        unset($matching_license);

                        $license_action = 'EXISTING_UPDATED';
                        $result['license_existing_updated']++;
                    } else {
                        error_log('MERGE-INSERT-LICENSE-EXECUTE');
                        $stmt_insert_license->execute([
                            ':vessel_id' => $resolved_vessel_id,
                            ':license_no' => $incoming_license_no,
                            ':expiry_date' => $row['license_expiry_date'],
                            ':source_system' => 'MYANMAR_REGISTRY',
                            ':first_seen_batch_id' => $batch_id,
                            ':last_seen_batch_id' => $batch_id,
                        ]);
                        $matching_license_rows[] = [
                            'id' => (int) $database->lastInsertId(),
                            'vessel_id' => $resolved_vessel_id,
                            'license_no' => $incoming_license_no,
                            'expiry_date' => $row['license_expiry_date'],
                        ];

                        $license_action = 'INSERTED';
                        $result['license_inserted']++;
                    }
                }

                if ($resolved_vessel_id !== null && $conflict_type === null && $row_status !== 'ERROR') {
                    $status_vessel_ids[$resolved_vessel_id] = $resolved_vessel_id;
                }
            }
        }

        if ($vessel_action === 'SKIPPED') {
            $result['vessel_skipped']++;
        }

        $payload['resolved_vessel_id'] = $resolved_vessel_id;
        $payload['vessel_action'] = $vessel_action;
        $payload['license_action'] = $license_action;
        $payload['conflict_type'] = $conflict_type;

        error_log('MERGE-UPDATE-SNAPSHOT-EXECUTE');
        $stmt_update_snapshot->execute([
            ':vessel_id' => $resolved_vessel_id,
            ':vessel_action' => $vessel_action,
            ':license_action' => $license_action,
            ':conflict_type' => $conflict_type,
            ':row_status' => $row_status,
            ':error_message' => $error_message,
            ':raw_payload_json' => json_encode($payload, JSON_UNESCAPED_UNICODE),
            ':snapshot_id' => $snapshot_id,
        ]);
    }

    if ($status_vessel_ids !== []) {
        VesselLicenseStatusService::syncForVessels($database, array_values($status_vessel_ids), 'vessel_import');
    }

    $sql_delete_dqf_flags = "
        DELETE vdf
        FROM vessel_dqf_flag vdf
        INNER JOIN vessel_snapshot vs
            ON vs.vessel_id = vdf.vessel_id
        WHERE vs.batch_id = :batch_id
          AND vs.row_status IN ('WARNING', 'ERROR')
          AND vs.vessel_id IS NOT NULL
    ";
    $stmt_delete_dqf_flags = $database->prepare($sql_delete_dqf_flags);
    error_log('MERGE-DELETE-DQF-EXECUTE');
    $stmt_delete_dqf_flags->execute([':batch_id' => $batch_id]);

    $sql_insert_dqf_flags = "
        INSERT INTO vessel_dqf_flag (
            vessel_id,
            based_on_version_id,
            dqf_code,
            severity,
            score,
            evidence_json,
            detected_at,
            detected_by,
            is_active,
            created_at,
            updated_at
        )
        SELECT
            vs.vessel_id,
            NULL AS based_on_version_id,
            SUBSTRING_INDEX(vs.error_message, ':', 1) AS dqf_code,
            CASE
                WHEN vs.row_status = 'ERROR' THEN 'HIGH'
                WHEN vs.row_status = 'WARNING' THEN 'WARN'
                ELSE 'INFO'
            END AS severity,
            CASE
                WHEN vs.row_status = 'ERROR' THEN 100
                WHEN vs.row_status = 'WARNING' THEN 50
                ELSE 0
            END AS score,
            JSON_OBJECT(
                'batch_id', vs.batch_id,
                'snapshot_id', vs.id,
                'row_no', vs.row_no,
                'license_no', vs.license_no,
                'vessel_name', vs.vessel_name,
                'registry_id', vs.registry_id,
                'vessel_id', vs.vessel_id,
                'vessel_action', vs.vessel_action,
                'license_action', vs.license_action,
                'conflict_type', vs.conflict_type,
                'row_status', vs.row_status,
                'message', vs.error_message
            ) AS evidence_json,
            NOW() AS detected_at,
            'SYSTEM' AS detected_by,
            1 AS is_active,
            NOW() AS created_at,
            NOW() AS updated_at
        FROM vessel_snapshot vs
        WHERE vs.batch_id = :batch_id
          AND vs.vessel_id IS NOT NULL
          AND vs.row_status IN ('WARNING', 'ERROR')
          AND vs.error_message IS NOT NULL
          AND vs.error_message <> ''
    ";
    $stmt_insert_dqf_flags = $database->prepare($sql_insert_dqf_flags);
    error_log('MERGE-INSERT-DQF-EXECUTE');
    $stmt_insert_dqf_flags->execute([':batch_id' => $batch_id]);

    return $result;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to(url_for('/vessel/import.php'));
}

if (!csrf_verify()) {
    vessel_import_reject(
        t('vessel', 'invalid_csrf'),
        'Rejected vessel import: invalid CSRF token.'
    );
}

if (!isset($_FILES['vessel_file']) || $_FILES['vessel_file']['error'] !== UPLOAD_ERR_OK) {
    vessel_import_reject(
        t('vessel', 'invalid_xlsx_file'),
        'Rejected vessel import: upload failed or missing file.'
    );
}

$file_name = $_FILES['vessel_file']['name'];
$file_tmp = $_FILES['vessel_file']['tmp_name'];
$extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

if ($extension !== 'xlsx') {
    vessel_import_reject(
        t('vessel', 'xlsx_only_allowed'),
        'Rejected vessel import: invalid extension for file ' . $file_name
    );
}

if ($file_tmp === '' || !is_uploaded_file($file_tmp)) {
    vessel_import_reject(
        t('vessel', 'invalid_xlsx_file'),
        'Rejected vessel import: temporary file not available for ' . $file_name
    );
}

$source_file_hash = hash_file('sha256', $file_tmp);

if ($source_file_hash === false) {
    error_log('Unable to calculate source_file_hash for vessel import.');
    vessel_import_reject(
        t('vessel', 'import_failed'),
        'Rejected vessel import: unable to calculate SHA-256 hash for ' . $file_name,
        'danger'
    );
}

error_log(sprintf(
    '[VESSEL_IMPORT_HASH] file_name=%s tmp_name=%s sha256=%s',
    $file_name,
    $file_tmp,
    $source_file_hash
));

$database = Database::connect();

$sql_duplicate = "
    SELECT id, source_file_name, imported_at
    FROM etl_import_batches
    WHERE source_file_hash = :source_file_hash
      AND data_type = 'VESSEL_REGISTRY'
      AND status IN ('SUCCESS', 'PARTIAL')
    ORDER BY id DESC
    LIMIT 1
";

$stmt_duplicate = $database->prepare($sql_duplicate);
error_log('STEP-DUPLICATE-CHECK-EXECUTE');
$stmt_duplicate->execute([
    ':source_file_hash' => $source_file_hash,
]);

$existing_batch = $stmt_duplicate->fetch(PDO::FETCH_ASSOC);

if ($existing_batch) {
    error_log(sprintf(
        '[VESSEL_IMPORT_DUPLICATE] file_name=%s tmp_name=%s sha256=%s matched_batch_id=%d',
        $file_name,
        $file_tmp,
        $source_file_hash,
        (int) ($existing_batch['id'] ?? 0)
    ));

    vessel_import_reject(
        t('vessel', 'duplicate_file_message'),
        'Rejected vessel import: duplicate SHA-256 hash for file ' . $file_name,
        'warning',
        [
            'id' => (int) ($existing_batch['id'] ?? 0),
            'source_file_name' => (string) ($existing_batch['source_file_name'] ?? ''),
            'imported_at' => (string) ($existing_batch['imported_at'] ?? '-')
        ]
    );
}

$xlsx = SimpleXLSX::parse($file_tmp);

if (!$xlsx) {
    $parse_error = SimpleXLSX::parseError() ?: t('vessel', 'xlsx_parse_failed');
    vessel_import_reject(
        t('vessel', 'xlsx_parse_failed'),
        'Rejected vessel import: XLSX parse failed for ' . $file_name . ' | ' . $parse_error
    );
}

$xlsx->setDateTimeFormat(false);
$rows = $xlsx->rows();

if (!is_array($rows) || count($rows) < 2) {
    vessel_import_reject(
        t('vessel', 'xlsx_no_data_rows'),
        'Rejected vessel import: no data rows found in file ' . $file_name
    );
}

$required_headers = [
    'id',
    'vessel_name',
    'owner_name',
    'license_no',
    'flag_country',
    'vessel_type',
    'registry_id',
    'length_m',
    'width_m',
    'gross_tonnage_gt',
    'license_expiry_date'
];

$header_row = array_values((array) ($rows[0] ?? []));
$header_map = [];

foreach ($header_row as $index => $header_value) {
    $normalized_header = vessel_normalize_header($header_value);

    if ($normalized_header !== '' && !isset($header_map[$normalized_header])) {
        $header_map[$normalized_header] = $index;
    }
}

$missing_headers = [];

foreach ($required_headers as $required_header) {
    if (!isset($header_map[$required_header])) {
        $missing_headers[] = $required_header;
    }
}

if (!empty($missing_headers)) {
    vessel_import_reject(
        sprintf(
            t('vessel', 'missing_required_headers'),
            implode(', ', $missing_headers)
        ),
        'Rejected vessel import: missing required headers in file ' . $file_name . ' | ' . implode(', ', $missing_headers)
    );
}

try {
    $batch_id = null;
    $database->beginTransaction();

    $sql_batch = "
        INSERT INTO etl_import_batches (
            source_system,
            source_country_id,
            data_type,
            source_year,
            source_file_name,
            source_file_hash,
            status,
            started_at,
            created_at
        ) VALUES (
            :source_system,
            :source_country_id,
            :data_type,
            :source_year,
            :source_file_name,
            :source_file_hash,
            :status,
            NOW(),
            NOW()
        )
    ";

    $stmt_batch = $database->prepare($sql_batch);
    error_log('STEP-BATCH-EXECUTE');
    $stmt_batch->execute([
        ':source_system' => 'MYANMAR_REGISTRY',
        ':source_country_id' => 2,
        ':data_type' => 'VESSEL_REGISTRY',
        ':source_year' => date('Y'),
        ':source_file_name' => $file_name,
        ':source_file_hash' => $source_file_hash,
        ':status' => 'PENDING'
    ]);

    $batch_id = (int) $database->lastInsertId();

    $row_no = 0;

    $sql_snapshot = "
        INSERT INTO vessel_snapshot (
            batch_id,
            source_country_id,
            row_no,
            license_no,
            license_expiry_date,
            vessel_name,
            owner_name,
            vessel_type,
            flag_country,
            registry_id,
            length_m,
            width_m,
            gross_tonnage_gt,
            raw_payload_json,
            row_status,
            error_message,
            vessel_action,
            license_action,
            conflict_type,
            created_at
        ) VALUES (
            :batch_id,
            :source_country_id,
            :row_no,
            :license_no,
            :license_expiry_date,
            :vessel_name,
            :owner_name,
            :vessel_type,
            :flag_country,
            :registry_id,
            :length_m,
            :width_m,
            :gross_tonnage_gt,
            :raw_payload_json,
            :row_status,
            :error_message,
            :vessel_action,
            :license_action,
            :conflict_type,
            NOW()
        )
    ";

    $stmt_snapshot = $database->prepare($sql_snapshot);

    foreach (array_slice($rows, 1) as $row) {
        $row_no++;

        $vessel_name = vessel_cell_value($row, $header_map, 'vessel_name');
        $owner_name = vessel_cell_value($row, $header_map, 'owner_name');
        $license_no = vessel_cell_value($row, $header_map, 'license_no');
        $raw_license_expiry_date = $header_map['license_expiry_date'] !== null
            ? ($row[$header_map['license_expiry_date']] ?? '')
            : '';
        $flag_country = vessel_cell_value($row, $header_map, 'flag_country');
        $vessel_type = vessel_cell_value($row, $header_map, 'vessel_type');
        $registry_id = vessel_cell_value($row, $header_map, 'registry_id');
        $length_m = vessel_cell_value($row, $header_map, 'length_m');
        $width_m = vessel_cell_value($row, $header_map, 'width_m');
        $gross_tonnage_gt = vessel_cell_value($row, $header_map, 'gross_tonnage_gt');
        $xlsx_id = vessel_cell_value($row, $header_map, 'id');
        $license_expiry_date = null;

        $vessel_name = mb_convert_encoding($vessel_name, 'UTF-8', 'auto');
        $owner_name = mb_convert_encoding($owner_name, 'UTF-8', 'auto');
        $flag_country = mb_convert_encoding($flag_country, 'UTF-8', 'auto');
        $vessel_type = mb_convert_encoding($vessel_type, 'UTF-8', 'auto');

        $row_status = 'OK';
        $error_message = null;

        $raw_payload = [
            'xlsx_id' => $xlsx_id,
            'vessel_name' => $vessel_name,
            'owner_name' => $owner_name,
            'license_no' => $license_no,
            'license_expiry_date' => $raw_license_expiry_date,
            'flag_country' => $flag_country,
            'vessel_type' => $vessel_type,
            'registry_id' => $registry_id,
            'length_m' => $length_m,
            'width_m' => $width_m,
            'gross_tonnage_gt' => $gross_tonnage_gt
        ];

        $raw_payload_json = json_encode($raw_payload, JSON_UNESCAPED_UNICODE);
        $normalized_import_fields = vessel_import_normalize_fields([
            'vessel_name' => $vessel_name,
            'registry_id' => $registry_id,
            'license_no' => $license_no,
        ]);
        $vessel_name = $normalized_import_fields['vessel_name'];
        $registry_id = $normalized_import_fields['registry_id'];
        $license_no = $normalized_import_fields['license_no'];

        if ($registry_id === '') {
            $row_status = 'ERROR';
            $error_message = 'REGISTRY_ID_MISSING: registry_id is required to identify a Myanmar vessel';
        }
        $countryCode = mb_strtoupper(trim($flag_country), 'UTF-8');
        if ($countryCode !== '' && !in_array($countryCode, ['MYANMAR', 'MMR', 'MM'], true)) {
            $row_status = 'ERROR';
            $error_message = 'COUNTRY_NOT_SUPPORTED: Vessel Model imports Myanmar vessels only';
        }

        $expiry_validation = vessel_import_validate_license_expiry(
            $license_no,
            $raw_license_expiry_date,
            (int) $xlsx->date1904
        );
        $license_expiry_date = $expiry_validation['expiry_date'];
        if ($expiry_validation['error_message'] !== null && $row_status !== 'ERROR') {
            $row_status = 'ERROR';
            $error_message = $expiry_validation['error_message'];
        }
        $raw_payload['normalized_license_expiry_date'] = $license_expiry_date;
        $raw_payload_json = json_encode($raw_payload, JSON_UNESCAPED_UNICODE);

        error_log('STEP-SNAPSHOT-EXECUTE');
        $stmt_snapshot->execute([
            ':batch_id' => $batch_id,
            ':source_country_id' => 2,
            ':row_no' => $row_no,
            ':license_no' => $license_no,
            ':license_expiry_date' => $license_expiry_date,
            ':vessel_name' => $vessel_name,
            ':owner_name' => $owner_name,
            ':vessel_type' => $vessel_type,
            ':flag_country' => 'MYANMAR',
            ':registry_id' => $registry_id,
            ':length_m' => vessel_data_snapshot_decimal($length_m),
            ':width_m' => vessel_data_snapshot_decimal($width_m),
            ':gross_tonnage_gt' => vessel_data_snapshot_decimal($gross_tonnage_gt),
            ':raw_payload_json' => $raw_payload_json,
            ':row_status' => $row_status,
            ':error_message' => $error_message,
            ':vessel_action' => $row_status === 'ERROR' ? 'ERROR' : null,
            ':license_action' => $row_status === 'ERROR' ? 'NOT_PROCESSED' : null,
            ':conflict_type' => null,
        ]);
    }

    $sql_count = "
        SELECT
            COUNT(*) AS total_rows,
            SUM(row_status = 'OK') AS success_rows,
            SUM(row_status = 'WARNING') AS warning_rows,
            SUM(row_status = 'ERROR') AS error_rows
        FROM vessel_snapshot
        WHERE batch_id = :batch_id
    ";

    $stmt_count = $database->prepare($sql_count);
    error_log('STEP-COUNT-BEFORE-MERGE-EXECUTE');
    $stmt_count->execute([
        ':batch_id' => $batch_id
    ]);

    $count_result = $stmt_count->fetch();

    $row_no = (int) $count_result['total_rows'];
    $success_rows = (int) $count_result['success_rows'];
    $failed_rows = (int) $count_result['error_rows'];
    $warning_rows = (int) $count_result['warning_rows'];
    $batch_status = ($failed_rows > 0) ? 'PARTIAL' : 'SUCCESS';

    error_log('STEP-MERGE-CALL');
    $merge_result = vessel_merge_batch_to_master($database, $batch_id);
    $master_inserted_rows = (int) ($merge_result['vessel_inserted'] ?? 0);
    $master_updated_rows = (int) ($merge_result['vessel_updated'] ?? 0);
    $master_matched_rows = (int) ($merge_result['vessel_matched'] ?? 0);
    $master_conflict_rows = (int) ($merge_result['vessel_conflict'] ?? 0);
    $master_skipped_rows = (int) ($merge_result['vessel_skipped'] ?? 0);
    $license_inserted_rows = (int) ($merge_result['license_inserted'] ?? 0);
    $license_existing_rows = (int) ($merge_result['license_existing_updated'] ?? 0);
    $license_not_processed_rows = (int) ($merge_result['license_not_processed'] ?? 0);
    $license_no_license_rows = (int) ($merge_result['license_no_license'] ?? 0);
    $registry_conflict_rows = (int) ($merge_result['registry_conflict'] ?? 0);
    $name_ambiguous_rows = (int) ($merge_result['name_ambiguous'] ?? 0);
    $license_master_conflict_rows = (int) ($merge_result['license_master_conflict'] ?? 0);
    $merge_error_rows = (int) ($merge_result['errors'] ?? 0);
    $summary_note = sprintf(
        'vessel inserted=%d updated=%d matched=%d conflict=%d skipped=%d | license inserted=%d existing_updated=%d not_processed=%d no_license=%d | conflict registry=%d name_ambiguous=%d license_master=%d | errors=%d',
        $master_inserted_rows,
        $master_updated_rows,
        $master_matched_rows,
        $master_conflict_rows,
        $master_skipped_rows,
        $license_inserted_rows,
        $license_existing_rows,
        $license_not_processed_rows,
        $license_no_license_rows,
        $registry_conflict_rows,
        $name_ambiguous_rows,
        $license_master_conflict_rows,
        $merge_error_rows
    );

    // Re-count after merge because merge can change row_status to ERROR (conflicts).
    $stmt_count_after_merge = $database->prepare($sql_count);
    error_log('STEP-COUNT-AFTER-MERGE-EXECUTE');
    $stmt_count_after_merge->execute([
        ':batch_id' => $batch_id
    ]);
    $count_after_merge = $stmt_count_after_merge->fetch(PDO::FETCH_ASSOC) ?: [];

    $row_no = (int) ($count_after_merge['total_rows'] ?? 0);
    $success_rows = (int) ($count_after_merge['success_rows'] ?? 0);
    $failed_rows = (int) ($count_after_merge['error_rows'] ?? 0);
    $warning_rows = (int) ($count_after_merge['warning_rows'] ?? 0);
    $batch_status = ($failed_rows > 0) ? 'PARTIAL' : 'SUCCESS';

    $sql_update_batch = "
        UPDATE etl_import_batches
        SET
            status = :status,
            finished_at = NOW(),
            total_rows = :total_rows,
            success_rows = :success_rows,
            error_rows = :error_rows,
            warning_rows = :warning_rows,
            summary_note = :summary_note
        WHERE id = :id
    ";

    $stmt_update_batch = $database->prepare($sql_update_batch);
    error_log('STEP-UPDATE-BATCH-EXECUTE');
    $stmt_update_batch->execute([
        ':status' => $batch_status,
        ':total_rows' => $row_no,
        ':success_rows' => $success_rows,
        ':error_rows' => $failed_rows,
        ':warning_rows' => $warning_rows,
        ':summary_note' => $summary_note,
        ':id' => $batch_id
    ]);

    Audit::log(
        'VESSEL_MERGE',
        'etl_import_batches',
        $batch_id,
        sprintf(
            'Automatic vessel merge completed for batch #%d | vessel inserted=%d updated=%d matched=%d conflict=%d skipped=%d | license inserted=%d existing_updated=%d not_processed=%d no_license=%d | conflicts registry=%d name_ambiguous=%d license_master=%d | errors=%d',
            $batch_id,
            $master_inserted_rows,
            $master_updated_rows,
            $master_matched_rows,
            $master_conflict_rows,
            $master_skipped_rows,
            $license_inserted_rows,
            $license_existing_rows,
            $license_not_processed_rows,
            $license_no_license_rows,
            $registry_conflict_rows,
            $name_ambiguous_rows,
            $license_master_conflict_rows,
            $merge_error_rows
        )
    );

    $database->commit();

    Audit::log(
        'VESSEL_IMPORT',
        'etl_import_batches',
        (int) $batch_id,
        sprintf(
            'Vessel import completed for batch #%d | rows=%d ok=%d warning=%d error=%d | vessel_inserted=%d vessel_updated=%d vessel_matched=%d vessel_conflict=%d vessel_skipped=%d | license_inserted=%d license_existing_updated=%d license_not_processed=%d license_no_license=%d | conflict_registry=%d conflict_name_ambiguous=%d conflict_license_master=%d merge_errors=%d',
            (int) $batch_id,
            $row_no,
            $success_rows,
            $warning_rows,
            $failed_rows,
            $master_inserted_rows,
            $master_updated_rows,
            $master_matched_rows,
            $master_conflict_rows,
            $master_skipped_rows,
            $license_inserted_rows,
            $license_existing_rows,
            $license_not_processed_rows,
            $license_no_license_rows,
            $registry_conflict_rows,
            $name_ambiguous_rows,
            $license_master_conflict_rows,
            $merge_error_rows
        )
    );

    NotificationService::dispatch('VESSEL_IMPORT_COMPLETED', [
        'actor_id' => $session->get_user_id(),
        'title'    => t('vessel', 'import_completed_title'),
        'message' => sprintf(
            t('vessel', 'import_completed_notification'),
            (int) $batch_id,
            $master_inserted_rows,
            $master_updated_rows,
            $master_matched_rows,
            $master_conflict_rows
        ),
        'link_url' => url_for('/vessel/batches/view.php?id=' . (int) $batch_id)
    ]);

    $_SESSION['message'] = sprintf(
        t('vessel', 'upload_success_with_merge_summary'),
        $master_inserted_rows,
        $master_updated_rows,
        $license_inserted_rows,
        $license_existing_rows,
        $registry_conflict_rows,
        $name_ambiguous_rows,
        $merge_error_rows
    );
    $_SESSION['message_type'] = 'success';
    redirect_to(url_for('/vessel/batches/index.php'));

} catch (Throwable $e) {
    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }

    $is_duplicate_hash_exception = $e instanceof PDOException
        && stripos($e->getMessage(), 'uq_source_file_hash') !== false;

    if ($is_duplicate_hash_exception) {
        $stmt_duplicate = $database->prepare($sql_duplicate);
        error_log('STEP-DUPLICATE-CATCH-EXECUTE');
        $stmt_duplicate->execute([
            ':source_file_hash' => $source_file_hash,
        ]);
        $existing_batch = $stmt_duplicate->fetch(PDO::FETCH_ASSOC);

        error_log(sprintf(
            '[VESSEL_IMPORT_DUPLICATE_CONFLICT] file_name=%s tmp_name=%s sha256=%s matched_batch_id=%d',
            $file_name,
            $file_tmp,
            $source_file_hash,
            (int) ($existing_batch['id'] ?? 0)
        ));

        vessel_import_reject(
            t('vessel', 'duplicate_file_message'),
            'Rejected vessel import: duplicate hash conflict detected during insert for ' . $file_name,
            'warning',
            $existing_batch
                ? [
                    'id' => (int) ($existing_batch['id'] ?? 0),
                    'source_file_name' => (string) ($existing_batch['source_file_name'] ?? ''),
                    'imported_at' => (string) ($existing_batch['imported_at'] ?? '-')
                ]
                : null
        );
    }

    error_log(sprintf(
        '[VESSEL_IMPORT_ERROR] sqlstate=%s message=%s',
        (string) $e->getCode(),
        (string) $e->getMessage()
    ));

    if (!empty($batch_id)) {
        Audit::log(
            'VESSEL_MERGE',
            'etl_import_batches',
            (int) $batch_id,
            'Automatic vessel merge failed: ' . $e->getMessage()
        );
        NotificationService::dispatch('VESSEL_IMPORT_FAILED', [
            'actor_id' => $session->get_user_id(),
            'title'    => t('vessel', 'import_failed_title'),
            'message' => sprintf(
                t('vessel', 'import_failed_notification'),
                $file_name
            ),
            'link_url' => url_for('/vessel/batches/index.php')
        ]);
    }

    vessel_import_reject(
        t('vessel', 'import_failed'),
        'Rejected vessel import: unexpected error for ' . $file_name . ' | ' . $e->getMessage(),
        'danger'
    );
}