<?php

class ComplianceRecordService
{
    private const RECORD_GROUPS = [
        'LEGAL_VIOLATION',
        'ADMINISTRATIVE_ACTION',
        'ABNORMAL_EVENT',
    ];

    private const SOURCE_TYPES = [
        'SYSTEM',
        'LEGACY',
        'DOMESTIC_AGENCY',
        'FOREIGN_AGENCY',
        'SEAFDEC',
        'MANUAL',
        'OTHER',
    ];

    private const CASE_STATUSES = [
        'REPORTED',
        'UNDER_INVESTIGATION',
        'PROSECUTED',
        'CONVICTED',
        'DISMISSED',
        'CLOSED',
        'UNKNOWN',
    ];

    private const VERIFICATION_STATUSES = [
        'UNVERIFIED',
        'PENDING_VERIFICATION',
        'VERIFIED',
        'REJECTED',
    ];

    private const RECORD_STATUSES = [
        'ACTIVE',
        'CANCELLED',
        'DELETED',
    ];

    private const SEVERITY_LEVELS = [
        'INFORMATION',
        'LOW',
        'MEDIUM',
        'HIGH',
        'CRITICAL',
    ];

    private const FLAG_FIELDS = [
        'imprisonment_flag',
        'vessel_detained_flag',
        'vessel_seized_flag',
        'catch_seized_flag',
        'gear_seized_flag',
        'license_suspended_flag',
        'license_revoked_flag',
        'port_entry_denied_flag',
        'transhipment_denied_flag',
        'inspection_refused_flag',
    ];

    public static function recordGroups(): array
    {
        return self::RECORD_GROUPS;
    }

    public static function sourceTypes(): array
    {
        return self::SOURCE_TYPES;
    }

    public static function caseStatuses(): array
    {
        return self::CASE_STATUSES;
    }

    public static function verificationStatuses(): array
    {
        return self::VERIFICATION_STATUSES;
    }

    public static function recordStatuses(): array
    {
        return self::RECORD_STATUSES;
    }

    public static function severityLevels(): array
    {
        return self::SEVERITY_LEVELS;
    }

    public static function flagFields(): array
    {
        return self::FLAG_FIELDS;
    }

    public static function fetchVesselOptions(PDO $database): array
    {
        VesselLicenseStatusService::syncAll($database, 'compliance_vessel_options');

        $sql = '
            SELECT
                vm.id,
                vm.vessel_name,
                vm.registry_id,
                vm.flag_state_id,
                vm.flag_country,
                rc.country_name_th,
                rc.country_name_en
            FROM vessel_master vm
            LEFT JOIN ref_countries rc
                ON rc.id = vm.flag_state_id
            WHERE vm.deleted_at IS NULL
              AND vm.is_active = 1
            ORDER BY vm.vessel_name ASC, vm.id ASC
        ';

        $stmt = $database->prepare($sql);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function fetchCountryOptions(PDO $database): array
    {
        $stmt = $database->prepare('
            SELECT id, country_code, country_name_th, country_name_en
            FROM ref_countries
            WHERE is_active = 1
            ORDER BY country_name_en ASC, id ASC
        ');
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function fetchActiveRecordTypes(PDO $database): array
    {
        $stmt = $database->prepare('
            SELECT id, record_group, record_code, record_name_th, record_name_en, is_active, sort_order
            FROM ref_compliance_record_types
            WHERE is_active = 1
            ORDER BY record_group ASC, sort_order ASC, id ASC
        ');
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function fetchAllRecordTypes(PDO $database): array
    {
        $stmt = $database->prepare('
            SELECT id, record_group, record_code, record_name_th, record_name_en, is_active, sort_order
            FROM ref_compliance_record_types
            ORDER BY record_group ASC, sort_order ASC, id ASC
        ');
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function fetchNotificationsByVessel(PDO $database, int $vessel_master_id): array
    {
        if ($vessel_master_id <= 0) {
            return [];
        }

        $stmt = $database->prepare('
            SELECT
                n.id,
                n.notification_date,
                n.activity_type,
                n.notification_status,
                n.registry_no
            FROM notifications n
            WHERE n.vessel_master_id = :vessel_master_id
            ORDER BY n.notification_date DESC, n.id DESC
        ');
        $stmt->bindValue(':vessel_master_id', $vessel_master_id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function fetchTranshipmentControlsByVessel(PDO $database, int $vessel_master_id, ?int $notification_id = null): array
    {
        if ($vessel_master_id <= 0) {
            return [];
        }

        $sql = '
            SELECT
                tc.id,
                tc.notification_id,
                tc.control_date,
                tc.control_status,
                tc.port_name_snapshot,
                tc.port_raw_text
            FROM transhipment_controls tc
            INNER JOIN notifications n
                ON n.id = tc.notification_id
            WHERE n.vessel_master_id = :vessel_master_id
        ';

        if ($notification_id !== null && $notification_id > 0) {
            $sql .= ' AND tc.notification_id = :notification_id';
        }

        $sql .= ' ORDER BY tc.control_date DESC, tc.id DESC';

        $stmt = $database->prepare($sql);
        $stmt->bindValue(':vessel_master_id', $vessel_master_id, PDO::PARAM_INT);
        if ($notification_id !== null && $notification_id > 0) {
            $stmt->bindValue(':notification_id', $notification_id, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function fetchListCardCounts(PDO $database): array
    {
        $sql = '
            SELECT
                COUNT(*) AS total_active,
                SUM(record_status = "ACTIVE" AND record_group = "LEGAL_VIOLATION") AS legal_active,
                SUM(record_status = "ACTIVE" AND record_group = "ADMINISTRATIVE_ACTION") AS administrative_active,
                SUM(record_status = "ACTIVE" AND record_group = "ABNORMAL_EVENT") AS abnormal_active
            FROM vessel_compliance_records
        ';

        $stmt = $database->prepare($sql);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'total_active' => (int)($row['total_active'] ?? 0),
            'legal_active' => (int)($row['legal_active'] ?? 0),
            'administrative_active' => (int)($row['administrative_active'] ?? 0),
            'abnormal_active' => (int)($row['abnormal_active'] ?? 0),
        ];
    }

    public static function sanitizeListFilters(array $input): array
    {
        $filters = [
            'keyword' => trim((string)($input['keyword'] ?? '')),
            'date_from' => trim((string)($input['date_from'] ?? '')),
            'date_to' => trim((string)($input['date_to'] ?? '')),
            'vessel_master_id' => self::positiveIntOrZero($input['vessel_master_id'] ?? null),
            'record_group' => strtoupper(trim((string)($input['record_group'] ?? ''))),
            'record_type_id' => self::positiveIntOrZero($input['record_type_id'] ?? null),
            'verification_status' => strtoupper(trim((string)($input['verification_status'] ?? ''))),
            'case_status' => strtoupper(trim((string)($input['case_status'] ?? ''))),
            'record_status' => strtoupper(trim((string)($input['record_status'] ?? 'ACTIVE'))),
            'calculated_severity' => strtoupper(trim((string)($input['calculated_severity'] ?? ''))),
        ];

        if (!in_array($filters['record_group'], self::RECORD_GROUPS, true)) {
            $filters['record_group'] = '';
        }

        if (!in_array($filters['verification_status'], self::VERIFICATION_STATUSES, true)) {
            $filters['verification_status'] = '';
        }

        if (!in_array($filters['case_status'], self::CASE_STATUSES, true)) {
            $filters['case_status'] = '';
        }

        $allowed_record_statuses = array_merge(self::RECORD_STATUSES, ['ALL']);
        if (!in_array($filters['record_status'], $allowed_record_statuses, true)) {
            $filters['record_status'] = 'ACTIVE';
        }

        if (!in_array($filters['calculated_severity'], self::SEVERITY_LEVELS, true)) {
            $filters['calculated_severity'] = '';
        }

        if (!self::isValidDateString($filters['date_from'])) {
            $filters['date_from'] = '';
        }

        if (!self::isValidDateString($filters['date_to'])) {
            $filters['date_to'] = '';
        }

        return $filters;
    }

    public static function bindParams(PDOStatement $stmt, array $params): void
    {
        foreach ($params as $name => $value) {
            if (is_int($value)) {
                $stmt->bindValue($name, $value, PDO::PARAM_INT);
            } elseif ($value === null) {
                $stmt->bindValue($name, null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue($name, $value, PDO::PARAM_STR);
            }
        }
    }

    public static function buildListWhere(array $filters, array &$params): string
    {
        $where = [];
        $params = [];

        if ($filters['keyword'] !== '') {
            $keyword = '%' . $filters['keyword'] . '%';
            $where[] = '(
                vm.vessel_name LIKE :keyword_vessel_name
                OR COALESCE(vm.registry_id, "") LIKE :keyword_registry_id
                OR rcrt.record_code LIKE :keyword_record_code
                OR rcrt.record_name_th LIKE :keyword_record_name_th
                OR rcrt.record_name_en LIKE :keyword_record_name_en
                OR COALESCE(vcr.source_agency, "") LIKE :keyword_source_agency
                OR COALESCE(vcr.case_reference_no, "") LIKE :keyword_case_reference_no
                OR COALESCE(vcr.source_reference_no, "") LIKE :keyword_source_reference_no
                OR COALESCE(vcr.title, "") LIKE :keyword_title
            )';
            $params[':keyword_vessel_name'] = $keyword;
            $params[':keyword_registry_id'] = $keyword;
            $params[':keyword_record_code'] = $keyword;
            $params[':keyword_record_name_th'] = $keyword;
            $params[':keyword_record_name_en'] = $keyword;
            $params[':keyword_source_agency'] = $keyword;
            $params[':keyword_case_reference_no'] = $keyword;
            $params[':keyword_source_reference_no'] = $keyword;
            $params[':keyword_title'] = $keyword;
        }

        if ($filters['date_from'] !== '') {
            $where[] = 'vcr.record_date >= :date_from';
            $params[':date_from'] = $filters['date_from'];
        }

        if ($filters['date_to'] !== '') {
            $where[] = 'vcr.record_date <= :date_to';
            $params[':date_to'] = $filters['date_to'];
        }

        if ($filters['vessel_master_id'] > 0) {
            $where[] = 'vcr.vessel_master_id = :vessel_master_id';
            $params[':vessel_master_id'] = $filters['vessel_master_id'];
        }

        if ($filters['record_group'] !== '') {
            $where[] = 'vcr.record_group = :record_group';
            $params[':record_group'] = $filters['record_group'];
        }

        if ($filters['record_type_id'] > 0) {
            $where[] = 'vcr.record_type_id = :record_type_id';
            $params[':record_type_id'] = $filters['record_type_id'];
        }

        if ($filters['verification_status'] !== '') {
            $where[] = 'vcr.verification_status = :verification_status';
            $params[':verification_status'] = $filters['verification_status'];
        }

        if ($filters['case_status'] !== '') {
            $where[] = 'vcr.case_status = :case_status';
            $params[':case_status'] = $filters['case_status'];
        }

        if ($filters['record_status'] !== '' && $filters['record_status'] !== 'ALL') {
            $where[] = 'vcr.record_status = :record_status';
            $params[':record_status'] = $filters['record_status'];
        }

        if ($filters['calculated_severity'] !== '') {
            $where[] = 'vcr.calculated_severity = :calculated_severity';
            $params[':calculated_severity'] = $filters['calculated_severity'];
        }

        return empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);
    }

    public static function baseListFromSql(): string
    {
        return '
            FROM vessel_compliance_records vcr
            INNER JOIN vessel_master vm
                ON vm.id = vcr.vessel_master_id
               AND vm.deleted_at IS NULL
            INNER JOIN ref_compliance_record_types rcrt
                ON rcrt.id = vcr.record_type_id
            LEFT JOIN ref_countries vfc
                ON vfc.id = vm.flag_state_id
            LEFT JOIN ref_countries ic
                ON ic.id = vcr.country_id
            LEFT JOIN users cu
                ON cu.id = vcr.created_by
            LEFT JOIN users uu
                ON uu.id = vcr.updated_by
        ';
    }

    public static function checkJoinIntegrity(PDO $database): bool
    {
        $raw_total = (int)$database->query('SELECT COUNT(*) FROM vessel_compliance_records')->fetchColumn();

        if ($raw_total === 0) {
            return true;
        }

        $joined_total = (int)$database->query(
            'SELECT COUNT(*)
             FROM vessel_compliance_records vcr
             INNER JOIN vessel_master vm
                 ON vm.id = vcr.vessel_master_id
                AND vm.deleted_at IS NULL
             INNER JOIN ref_compliance_record_types rcrt
                 ON rcrt.id = vcr.record_type_id'
        )->fetchColumn();

        return $raw_total === $joined_total;
    }

    public static function fetchRawRecordById(PDO $database, int $id): ?array
    {
        $stmt = $database->prepare('SELECT * FROM vessel_compliance_records WHERE id = :id LIMIT 1');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function fetchRecordDetailById(PDO $database, int $id): ?array
    {
        $sql = '
            SELECT
                vcr.*, 
                vm.vessel_name,
                vm.registry_id,
                vm.license_no,
                vm.flag_state_id,
                vm.flag_country AS flag_country_snapshot,
                vfc.country_name_th AS vessel_flag_country_th,
                vfc.country_name_en AS vessel_flag_country_en,
                rcrt.record_code,
                rcrt.record_name_th,
                rcrt.record_name_en,
                rcrt.default_score,
                ic.country_name_th AS incident_country_th,
                ic.country_name_en AS incident_country_en,
                cu.full_name AS created_by_name,
                cu.username AS created_by_username,
                uu.full_name AS updated_by_name,
                uu.username AS updated_by_username,
                n.notification_date,
                n.notification_status,
                tc.control_date AS transhipment_control_date,
                tc.control_status AS transhipment_control_status
            FROM vessel_compliance_records vcr
            INNER JOIN vessel_master vm
                ON vm.id = vcr.vessel_master_id
               AND vm.deleted_at IS NULL
            INNER JOIN ref_compliance_record_types rcrt
                ON rcrt.id = vcr.record_type_id
            LEFT JOIN ref_countries vfc
                ON vfc.id = vm.flag_state_id
            LEFT JOIN ref_countries ic
                ON ic.id = vcr.country_id
            LEFT JOIN users cu
                ON cu.id = vcr.created_by
            LEFT JOIN users uu
                ON uu.id = vcr.updated_by
            LEFT JOIN notifications n
                ON n.id = vcr.notification_id
            LEFT JOIN transhipment_controls tc
                ON tc.id = vcr.transhipment_control_id
            WHERE vcr.id = :id
            LIMIT 1
        ';

        $stmt = $database->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function validatePayload(PDO $database, array $input, string $mode = 'create', array $options = []): array
    {
        $existing = $options['existing_record'] ?? null;
        $allow_reference_change = (bool)($options['allow_reference_change'] ?? true);
        $allow_classification_change = (bool)($options['allow_classification_change'] ?? true);

        $errors = [];
        $payload = [];
        $context = [
            'vessel' => null,
            'notification' => null,
            'transhipment' => null,
            'record_type' => null,
            'country' => null,
        ];

        if ($mode === 'edit' && !is_array($existing)) {
            return [
                'errors' => [t('compliance', 'invalid_request')],
                'payload' => [],
                'context' => $context,
            ];
        }

        $payload['vessel_master_id'] = $mode === 'create'
            ? self::positiveIntOrZero($input['vessel_master_id'] ?? null)
            : (int)($existing['vessel_master_id'] ?? 0);

        if ($payload['vessel_master_id'] <= 0) {
            $errors[] = t('compliance', 'invalid_vessel');
        } else {
            if ($mode === 'create') {
                VesselLicenseStatusService::syncForVessel($database, $payload['vessel_master_id'], 'compliance_record_validation');
            }
            $context['vessel'] = self::fetchVesselById($database, $payload['vessel_master_id']);
            if ($context['vessel'] === null) {
                $errors[] = t('compliance', 'vessel_master_required');
            } elseif ($mode === 'create' && !VesselLicenseStatusService::hasActiveLicenseWithValidExpiry($database, $payload['vessel_master_id'])) {
                $errors[] = t('compliance', 'active_vessel_license_required');
            }
        }

        if ($mode === 'create' || $allow_reference_change) {
            $payload['notification_id'] = self::nullablePositiveInt($input['notification_id'] ?? null);
            $payload['transhipment_control_id'] = self::nullablePositiveInt($input['transhipment_control_id'] ?? null);
        } else {
            $payload['notification_id'] = self::nullablePositiveInt($existing['notification_id'] ?? null);
            $payload['transhipment_control_id'] = self::nullablePositiveInt($existing['transhipment_control_id'] ?? null);
        }

        if ($payload['notification_id'] !== null) {
            $context['notification'] = self::fetchNotificationById($database, (int)$payload['notification_id']);

            if ($context['notification'] === null
                || (int)($context['notification']['vessel_master_id'] ?? 0) !== (int)$payload['vessel_master_id']) {
                $errors[] = t('compliance', 'invalid_notification_reference');
            }
        }

        if ($payload['transhipment_control_id'] !== null) {
            $context['transhipment'] = self::fetchTranshipmentById($database, (int)$payload['transhipment_control_id']);

            if ($context['transhipment'] === null
                || (int)($context['transhipment']['vessel_master_id'] ?? 0) !== (int)$payload['vessel_master_id']) {
                $errors[] = t('compliance', 'invalid_transhipment_reference');
            }

            if ($context['transhipment'] !== null
                && $payload['notification_id'] !== null
                && (int)($context['transhipment']['notification_id'] ?? 0) !== (int)$payload['notification_id']) {
                $errors[] = t('compliance', 'invalid_transhipment_reference');
            }
        }

        $payload['record_group'] = $allow_classification_change || $mode === 'create'
            ? strtoupper(trim((string)($input['record_group'] ?? '')))
            : (string)($existing['record_group'] ?? '');

        if (!in_array($payload['record_group'], self::RECORD_GROUPS, true)) {
            $errors[] = t('compliance', 'invalid_record_group');
        }

        $payload['record_type_id'] = $allow_classification_change || $mode === 'create'
            ? self::positiveIntOrZero($input['record_type_id'] ?? null)
            : (int)($existing['record_type_id'] ?? 0);

        if ($payload['record_type_id'] <= 0) {
            $errors[] = t('compliance', 'record_type_required');
        } else {
            $context['record_type'] = self::fetchRecordTypeById($database, (int)$payload['record_type_id']);
            if ($context['record_type'] === null) {
                $errors[] = t('compliance', 'invalid_record_type');
            } elseif ((int)($context['record_type']['is_active'] ?? 0) !== 1) {
                $errors[] = t('compliance', 'record_type_inactive');
            } elseif ((string)($context['record_type']['record_group'] ?? '') !== $payload['record_group']) {
                $errors[] = t('compliance', 'record_type_group_mismatch');
            }
        }

        $payload['country_id'] = self::nullablePositiveInt($input['country_id'] ?? null);
        if ($payload['country_id'] !== null) {
            $context['country'] = self::fetchCountryById($database, (int)$payload['country_id']);
            if ($context['country'] === null) {
                $errors[] = t('compliance', 'invalid_country');
            }
        }

        $payload['record_date'] = trim((string)($input['record_date'] ?? ''));
        $payload['detected_date'] = trim((string)($input['detected_date'] ?? ''));

        if ($payload['record_date'] === '' || !self::isValidDateString($payload['record_date'])) {
            $errors[] = t('compliance', 'record_date_required');
        }

        if ($payload['detected_date'] !== '' && !self::isValidDateString($payload['detected_date'])) {
            $errors[] = t('compliance', 'invalid_detected_date');
        }

        if ($payload['record_date'] !== ''
            && $payload['detected_date'] !== ''
            && self::isValidDateString($payload['record_date'])
            && self::isValidDateString($payload['detected_date'])
            && $payload['detected_date'] < $payload['record_date']) {
            $errors[] = t('compliance', 'invalid_detected_date_order');
        }

        $payload['location_text'] = self::nullableText($input['location_text'] ?? null);
        $payload['title'] = self::normalizeText($input['title'] ?? '');
        $payload['description'] = self::nullableText($input['description'] ?? null);
        $payload['remark'] = self::nullableText($input['remark'] ?? null);
        $payload['source_type'] = strtoupper(trim((string)($input['source_type'] ?? 'SYSTEM')));
        $payload['source_agency'] = self::nullableText($input['source_agency'] ?? null);
        $payload['source_reference_no'] = self::nullableText($input['source_reference_no'] ?? null);
        $payload['legal_reference'] = self::nullableText($input['legal_reference'] ?? null);
        $payload['case_reference_no'] = self::nullableText($input['case_reference_no'] ?? null);
        $payload['case_status'] = strtoupper(trim((string)($input['case_status'] ?? '')));
        $payload['fine_currency'] = self::nullableText($input['fine_currency'] ?? null);
        $payload['action_taken'] = self::nullableText($input['action_taken'] ?? null);
        $payload['case_result'] = self::nullableText($input['case_result'] ?? null);

        if ($payload['title'] === '') {
            $errors[] = t('compliance', 'title_required');
        }

        if (!in_array($payload['source_type'], self::SOURCE_TYPES, true)) {
            $errors[] = t('compliance', 'invalid_source_type');
        }

        if ($payload['case_status'] === '') {
            $payload['case_status'] = null;
        } elseif (!in_array($payload['case_status'], self::CASE_STATUSES, true)) {
            $errors[] = t('compliance', 'invalid_case_status');
        }

        $fine_amount_input = trim((string)($input['fine_amount'] ?? ''));
        if ($fine_amount_input === '') {
            $payload['fine_amount'] = null;
        } elseif (!is_numeric($fine_amount_input) || (float)$fine_amount_input < 0) {
            $errors[] = t('compliance', 'invalid_fine_amount');
            $payload['fine_amount'] = null;
        } else {
            $payload['fine_amount'] = number_format((float)$fine_amount_input, 2, '.', '');
        }

        $imprisonment_days_input = trim((string)($input['imprisonment_days'] ?? ''));
        if ($imprisonment_days_input === '') {
            $payload['imprisonment_days'] = null;
        } else {
            $validated_days = filter_var($imprisonment_days_input, FILTER_VALIDATE_INT);
            if ($validated_days === false || (int)$validated_days < 0) {
                $errors[] = t('compliance', 'invalid_imprisonment_days');
                $payload['imprisonment_days'] = null;
            } else {
                $payload['imprisonment_days'] = (int)$validated_days;
            }
        }

        foreach (self::FLAG_FIELDS as $flag_field) {
            $flag_value = $input[$flag_field] ?? '0';
            if ($flag_value !== '0' && $flag_value !== '1' && $flag_value !== 0 && $flag_value !== 1) {
                $errors[] = t('compliance', 'invalid_flag_value');
                $payload[$flag_field] = 0;
            } else {
                $payload[$flag_field] = (int)$flag_value;
            }
        }

        $payload['calculated_severity'] = null;
        $payload['severity_score'] = null;
        $payload['severity_rule_version'] = null;
        $payload['severity_calculated_at'] = null;

        if ($mode === 'create') {
            $payload['verification_status'] = 'UNVERIFIED';
            $payload['record_status'] = 'ACTIVE';
        }

        return [
            'errors' => array_values(array_unique(array_filter($errors))),
            'payload' => $payload,
            'context' => $context,
        ];
    }

    public static function insertRecord(PDO $database, array $payload, int $user_id, ?string $ip_address): int
    {
        VesselLicenseStatusService::syncForVessel(
            $database,
            (int) $payload['vessel_master_id'],
            'compliance_record_create'
        );
        if (!VesselLicenseStatusService::hasActiveLicenseWithValidExpiry(
            $database,
            (int) $payload['vessel_master_id'],
            true
        )) {
            throw new DomainException('active_vessel_license_required');
        }

        $sql = '
            INSERT INTO vessel_compliance_records (
                vessel_master_id,
                notification_id,
                transhipment_control_id,
                record_type_id,
                country_id,
                record_group,
                record_date,
                detected_date,
                location_text,
                source_type,
                source_agency,
                source_reference_no,
                legal_reference,
                case_reference_no,
                case_status,
                fine_amount,
                fine_currency,
                imprisonment_flag,
                imprisonment_days,
                vessel_detained_flag,
                vessel_seized_flag,
                catch_seized_flag,
                gear_seized_flag,
                license_suspended_flag,
                license_revoked_flag,
                port_entry_denied_flag,
                transhipment_denied_flag,
                inspection_refused_flag,
                title,
                description,
                action_taken,
                case_result,
                remark,
                calculated_severity,
                severity_score,
                severity_rule_version,
                severity_calculated_at,
                verification_status,
                record_status,
                created_by,
                created_ip,
                created_at,
                updated_at
            ) VALUES (
                :vessel_master_id,
                :notification_id,
                :transhipment_control_id,
                :record_type_id,
                :country_id,
                :record_group,
                :record_date,
                :detected_date,
                :location_text,
                :source_type,
                :source_agency,
                :source_reference_no,
                :legal_reference,
                :case_reference_no,
                :case_status,
                :fine_amount,
                :fine_currency,
                :imprisonment_flag,
                :imprisonment_days,
                :vessel_detained_flag,
                :vessel_seized_flag,
                :catch_seized_flag,
                :gear_seized_flag,
                :license_suspended_flag,
                :license_revoked_flag,
                :port_entry_denied_flag,
                :transhipment_denied_flag,
                :inspection_refused_flag,
                :title,
                :description,
                :action_taken,
                :case_result,
                :remark,
                NULL,
                NULL,
                NULL,
                NULL,
                :verification_status,
                :record_status,
                :created_by,
                :created_ip,
                NOW(),
                NULL
            )
        ';

        $stmt = $database->prepare($sql);
        self::bindParams($stmt, [
            ':vessel_master_id' => (int)$payload['vessel_master_id'],
            ':notification_id' => $payload['notification_id'],
            ':transhipment_control_id' => $payload['transhipment_control_id'],
            ':record_type_id' => (int)$payload['record_type_id'],
            ':country_id' => $payload['country_id'],
            ':record_group' => $payload['record_group'],
            ':record_date' => $payload['record_date'],
            ':detected_date' => $payload['detected_date'] !== '' ? $payload['detected_date'] : null,
            ':location_text' => $payload['location_text'],
            ':source_type' => $payload['source_type'],
            ':source_agency' => $payload['source_agency'],
            ':source_reference_no' => $payload['source_reference_no'],
            ':legal_reference' => $payload['legal_reference'],
            ':case_reference_no' => $payload['case_reference_no'],
            ':case_status' => $payload['case_status'],
            ':fine_amount' => $payload['fine_amount'],
            ':fine_currency' => $payload['fine_currency'],
            ':imprisonment_flag' => (int)$payload['imprisonment_flag'],
            ':imprisonment_days' => $payload['imprisonment_days'],
            ':vessel_detained_flag' => (int)$payload['vessel_detained_flag'],
            ':vessel_seized_flag' => (int)$payload['vessel_seized_flag'],
            ':catch_seized_flag' => (int)$payload['catch_seized_flag'],
            ':gear_seized_flag' => (int)$payload['gear_seized_flag'],
            ':license_suspended_flag' => (int)$payload['license_suspended_flag'],
            ':license_revoked_flag' => (int)$payload['license_revoked_flag'],
            ':port_entry_denied_flag' => (int)$payload['port_entry_denied_flag'],
            ':transhipment_denied_flag' => (int)$payload['transhipment_denied_flag'],
            ':inspection_refused_flag' => (int)$payload['inspection_refused_flag'],
            ':title' => $payload['title'],
            ':description' => $payload['description'],
            ':action_taken' => $payload['action_taken'],
            ':case_result' => $payload['case_result'],
            ':remark' => $payload['remark'],
            ':verification_status' => $payload['verification_status'],
            ':record_status' => $payload['record_status'],
            ':created_by' => $user_id,
            ':created_ip' => $ip_address,
        ]);
        $stmt->execute();

        return (int)$database->lastInsertId();
    }

    public static function updateRecord(PDO $database, int $id, array $payload, int $user_id, ?string $ip_address): void
    {
        $sql = '
            UPDATE vessel_compliance_records
            SET
                notification_id = :notification_id,
                transhipment_control_id = :transhipment_control_id,
                record_type_id = :record_type_id,
                country_id = :country_id,
                record_group = :record_group,
                record_date = :record_date,
                detected_date = :detected_date,
                location_text = :location_text,
                source_type = :source_type,
                source_agency = :source_agency,
                source_reference_no = :source_reference_no,
                legal_reference = :legal_reference,
                case_reference_no = :case_reference_no,
                case_status = :case_status,
                fine_amount = :fine_amount,
                fine_currency = :fine_currency,
                imprisonment_flag = :imprisonment_flag,
                imprisonment_days = :imprisonment_days,
                vessel_detained_flag = :vessel_detained_flag,
                vessel_seized_flag = :vessel_seized_flag,
                catch_seized_flag = :catch_seized_flag,
                gear_seized_flag = :gear_seized_flag,
                license_suspended_flag = :license_suspended_flag,
                license_revoked_flag = :license_revoked_flag,
                port_entry_denied_flag = :port_entry_denied_flag,
                transhipment_denied_flag = :transhipment_denied_flag,
                inspection_refused_flag = :inspection_refused_flag,
                title = :title,
                description = :description,
                action_taken = :action_taken,
                case_result = :case_result,
                remark = :remark,
                updated_by = :updated_by,
                updated_ip = :updated_ip,
                updated_at = NOW()
            WHERE id = :id
            LIMIT 1
        ';

        $stmt = $database->prepare($sql);
        self::bindParams($stmt, [
            ':notification_id' => $payload['notification_id'],
            ':transhipment_control_id' => $payload['transhipment_control_id'],
            ':record_type_id' => (int)$payload['record_type_id'],
            ':country_id' => $payload['country_id'],
            ':record_group' => $payload['record_group'],
            ':record_date' => $payload['record_date'],
            ':detected_date' => $payload['detected_date'] !== '' ? $payload['detected_date'] : null,
            ':location_text' => $payload['location_text'],
            ':source_type' => $payload['source_type'],
            ':source_agency' => $payload['source_agency'],
            ':source_reference_no' => $payload['source_reference_no'],
            ':legal_reference' => $payload['legal_reference'],
            ':case_reference_no' => $payload['case_reference_no'],
            ':case_status' => $payload['case_status'],
            ':fine_amount' => $payload['fine_amount'],
            ':fine_currency' => $payload['fine_currency'],
            ':imprisonment_flag' => (int)$payload['imprisonment_flag'],
            ':imprisonment_days' => $payload['imprisonment_days'],
            ':vessel_detained_flag' => (int)$payload['vessel_detained_flag'],
            ':vessel_seized_flag' => (int)$payload['vessel_seized_flag'],
            ':catch_seized_flag' => (int)$payload['catch_seized_flag'],
            ':gear_seized_flag' => (int)$payload['gear_seized_flag'],
            ':license_suspended_flag' => (int)$payload['license_suspended_flag'],
            ':license_revoked_flag' => (int)$payload['license_revoked_flag'],
            ':port_entry_denied_flag' => (int)$payload['port_entry_denied_flag'],
            ':transhipment_denied_flag' => (int)$payload['transhipment_denied_flag'],
            ':inspection_refused_flag' => (int)$payload['inspection_refused_flag'],
            ':title' => $payload['title'],
            ':description' => $payload['description'],
            ':action_taken' => $payload['action_taken'],
            ':case_result' => $payload['case_result'],
            ':remark' => $payload['remark'],
            ':updated_by' => $user_id,
            ':updated_ip' => $ip_address,
            ':id' => $id,
        ]);
        $stmt->execute();
    }

    public static function updateRecordStatus(PDO $database, int $id, string $status, int $user_id, ?string $ip_address): void
    {
        $stmt = $database->prepare('
            UPDATE vessel_compliance_records
            SET record_status = :record_status,
                updated_by = :updated_by,
                updated_ip = :updated_ip,
                updated_at = NOW()
            WHERE id = :id
            LIMIT 1
        ');

        $stmt->bindValue(':record_status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':updated_by', $user_id, PDO::PARAM_INT);
        $stmt->bindValue(':updated_ip', $ip_address, $ip_address === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
    }

    public static function buildAuditDescription(string $label, array $before, array $after, ?string $extra_note = null): string
    {
        $description = $label
            . ' | before=' . json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . ' | after=' . json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($extra_note !== null && trim($extra_note) !== '') {
            $description .= ' | note=' . trim($extra_note);
        }

        return $description;
    }

    public static function renderBadge(string $type, ?string $value): string
    {
        $normalized = strtoupper(trim((string)$value));
        $label = $normalized !== '' ? $normalized : '-';
        $class = 'badge-secondary';

        if ($type === 'group') {
            if ($normalized === 'LEGAL_VIOLATION') {
                $class = 'badge-danger';
            } elseif ($normalized === 'ADMINISTRATIVE_ACTION') {
                $class = 'badge-warning';
            } elseif ($normalized === 'ABNORMAL_EVENT') {
                $class = 'badge-info';
            }
        } elseif ($type === 'record_status') {
            if ($normalized === 'ACTIVE') {
                $class = 'badge-success';
            } elseif ($normalized === 'CANCELLED') {
                $class = 'badge-warning';
            } elseif ($normalized === 'DELETED') {
                $class = 'badge-dark';
            }
        } elseif ($type === 'verification_status') {
            if ($normalized === 'UNVERIFIED') {
                $class = 'badge-secondary';
            } elseif ($normalized === 'PENDING_VERIFICATION') {
                $class = 'badge-warning';
            } elseif ($normalized === 'VERIFIED') {
                $class = 'badge-success';
            } elseif ($normalized === 'REJECTED') {
                $class = 'badge-danger';
            }
        } elseif ($type === 'severity') {
            if ($normalized === 'LOW') {
                $class = 'badge-success';
            } elseif ($normalized === 'MEDIUM') {
                $class = 'badge-warning';
            } elseif ($normalized === 'HIGH' || $normalized === 'CRITICAL') {
                $class = 'badge-danger';
            } elseif ($normalized === 'INFORMATION') {
                $class = 'badge-info';
            }
        }

        return '<span class="badge ' . $class . '">' . h($label) . '</span>';
    }

    private static function fetchVesselById(PDO $database, int $id): ?array
    {
        $stmt = $database->prepare('
            SELECT id, vessel_name, registry_id, flag_state_id, flag_country
            FROM vessel_master
            WHERE id = :id
              AND deleted_at IS NULL
            LIMIT 1
        ');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function fetchNotificationById(PDO $database, int $id): ?array
    {
        $stmt = $database->prepare('
            SELECT id, vessel_master_id, vessel_name, registry_no, notification_status
            FROM notifications
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function fetchTranshipmentById(PDO $database, int $id): ?array
    {
        $stmt = $database->prepare('
            SELECT tc.id, tc.notification_id, n.vessel_master_id, tc.control_status
            FROM transhipment_controls tc
            INNER JOIN notifications n
                ON n.id = tc.notification_id
            WHERE tc.id = :id
            LIMIT 1
        ');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function fetchRecordTypeById(PDO $database, int $id): ?array
    {
        $stmt = $database->prepare('
            SELECT id, record_group, record_code, record_name_th, record_name_en, is_active
            FROM ref_compliance_record_types
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function fetchCountryById(PDO $database, int $id): ?array
    {
        $stmt = $database->prepare('
            SELECT id, country_code, country_name_th, country_name_en, is_active
            FROM ref_countries
            WHERE id = :id
              AND is_active = 1
            LIMIT 1
        ');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    private static function positiveIntOrZero($value): int
    {
        $validated = filter_var($value, FILTER_VALIDATE_INT);
        if ($validated === false || $validated === null || (int)$validated <= 0) {
            return 0;
        }

        return (int)$validated;
    }

    private static function nullablePositiveInt($value): ?int
    {
        $validated = filter_var($value, FILTER_VALIDATE_INT);
        if ($validated === false || $validated === null || (int)$validated <= 0) {
            return null;
        }

        return (int)$validated;
    }

    private static function normalizeText($value): string
    {
        $value = trim((string)$value);
        $value = preg_replace('/\s+/u', ' ', $value);

        return $value ?? '';
    }

    private static function nullableText($value): ?string
    {
        $normalized = self::normalizeText($value);
        return $normalized === '' ? null : $normalized;
    }

    private static function isValidDateString(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        $date = DateTime::createFromFormat('Y-m-d', $value);
        return $date instanceof DateTime && $date->format('Y-m-d') === $value;
    }
}