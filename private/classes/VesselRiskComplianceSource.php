<?php
declare(strict_types=1);
require_once __DIR__ . '/VesselRiskEvaluatorV2.php';

/**
 * Locks the current source rows before assessment time; it cannot reconstruct a past read view.
 */
final class VesselRiskComplianceSource
{
    private ?array $capture = null;

    public function __construct(private PDO $database)
    {
    }

    public function capture(int $vesselId): void
    {
        if (!$this->database->inTransaction()) {
            throw new LogicException('Compliance capture requires the freeze transaction.');
        }
        if ($this->database->query('SELECT @@tx_isolation')->fetchColumn() !== 'REPEATABLE-READ') {
            throw new DomainException('SOURCE_SNAPSHOT_UNCONFIRMED');
        }
        $master = $this->database->prepare('SELECT id,deleted_at FROM vessel_master WHERE id=? FOR UPDATE');
        $master->execute([$vesselId]);
        $vessel = $master->fetch(PDO::FETCH_ASSOC);
        if (!$vessel || $vessel['deleted_at'] !== null) {
            $this->capture = ['vessel_id' => $vesselId, 'identity_confirmed' => false];
            return;
        }
        $records = $this->database->prepare('SELECT id,vessel_master_id,record_type_id,record_group,record_date,
                record_status,verification_status,case_status,case_reference_no,source_reference_no,
                port_entry_denied_flag,vessel_detained_flag,license_revoked_flag,created_at,updated_at
            FROM vessel_compliance_records FORCE INDEX (idx_vrc_vessel_pit)
            WHERE vessel_master_id=? ORDER BY id FOR UPDATE');
        $records->execute([$vesselId]);
        $rows = $records->fetchAll(PDO::FETCH_ASSOC);
        $types = $this->database->query('SELECT id,record_group,record_code FROM ref_compliance_record_types ORDER BY id FOR UPDATE')
            ->fetchAll(PDO::FETCH_ASSOC);
        $evidence = $this->database->prepare("SELECT id,kind,source_table,source_id,source_revision,valid_from,valid_to,supersedes_id,
                known_at,captured_at,payload_json,sha256,provenance_json
            FROM vessel_risk_evidence FORCE INDEX (idx_vre_lookup)
            WHERE vessel_id=? AND kind IN ('DETENTION_STATE','LICENSE_STATE') ORDER BY id FOR UPDATE");
        $evidence->execute([$vesselId]);
        $states = $evidence->fetchAll(PDO::FETCH_ASSOC);
        $licenses = $this->database->prepare('SELECT id,vessel_id,expiry_date,is_active,manual_deactivated
            FROM vessel_licenses FORCE INDEX (idx_vessel_licenses_status_expiry) WHERE vessel_id=? ORDER BY id FOR UPDATE');
        $licenses->execute([$vesselId]);
        $licenseRows = $licenses->fetchAll(PDO::FETCH_ASSOC);
        $utc = (string) $this->database->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
        $knownAt = VesselRiskEvaluatorV2::time($utc . 'Z')->format('Y-m-d H:i:s.u');
        $this->capture = ['vessel_id' => $vesselId, 'identity_confirmed' => true, 'records' => $rows,
            'types' => array_column($types, null, 'id'), 'states' => $states,
            'licenses' => array_column($licenseRows, null, 'id'), 'known_at' => $knownAt];
    }

    public function parameters(int $vesselId, DateTimeImmutable $time): array
    {
        if ($this->capture === null || $this->capture['vessel_id'] !== $vesselId) {
            throw new LogicException('No locked compliance capture for this vessel.');
        }
        if (!$this->capture['identity_confirmed']) {
            return array_fill_keys(['P01','P02','P03','P04','P05','P06'],
                ['status' => 'BLOCKED', 'reason_code' => 'VESSEL_IDENTITY_UNCONFIRMED']);
        }
        $knownAt = VesselRiskEvaluatorV2::time($this->capture['known_at']);
        if ($knownAt >= $time) {
            return array_fill_keys(['P01','P02','P03','P04','P05','P06'],
                ['status' => 'BLOCKED', 'reason_code' => 'SOURCE_CHRONOLOGY_CONFLICT']);
        }
        $events = array_fill_keys(['P01','P02','P03','P04','P05','P06'], []);
        $blocked = [];
        $stateEligible = [];
        $special = ['PORT_ENTRY_DENIED' => 'P03', 'VESSEL_DETAINED' => 'P04', 'LICENSE_REVOKED' => 'P05'];
        $flags = ['PORT_ENTRY_DENIED' => 'port_entry_denied_flag',
            'VESSEL_DETAINED' => 'vessel_detained_flag', 'LICENSE_REVOKED' => 'license_revoked_flag'];
        $genericAdministrative = false;
        $specialAdministrative = false;
        foreach ($this->capture['records'] as $row) {
            if ($row['record_status'] !== 'ACTIVE') continue;
            $date = (string) $row['record_date'];
            if ($date > $time->format('Y-m-d')) continue;
            $type = $this->capture['types'][$row['record_type_id']] ?? null;
            $group = $row['record_group'];
            if ($type === null || $type['record_group'] !== $group) {
                foreach (array_keys($events) as $code) $blocked[$code] = 'EVENT_ADMISSIBILITY_UNCONFIRMED';
                continue;
            }
            $targets = [];
            if ($group === 'LEGAL_VIOLATION') $targets[] = 'P01';
            if ($group === 'ADMINISTRATIVE_ACTION') $targets[] = 'P02';
            if ($group === 'ABNORMAL_EVENT') $targets[] = 'P06';
            $eventTypes = [];
            foreach ($special as $typeCode => $parameter) {
                $isType = $type['record_code'] === $typeCode;
                $hasFlag = (int) $row[$flags[$typeCode]] === 1;
                if ($isType || $hasFlag) {
                    $targets[] = $parameter;
                    $eventTypes[] = $typeCode;
                }
                if ($isType !== $hasFlag) {
                    $blocked[$parameter] = 'EVENT_ADMISSIBILITY_UNCONFIRMED';
                    if ($group === 'ADMINISTRATIVE_ACTION') $blocked['P02'] = 'EVENT_ADMISSIBILITY_UNCONFIRMED';
                }
            }
            $targets = array_values(array_unique($targets));
            if ($targets === []) continue;
            $ambiguousDate = $date === $time->format('Y-m-d')
                || $date === VesselRiskEvaluatorV2::monthsBefore($time, 6)->format('Y-m-d')
                || $date === VesselRiskEvaluatorV2::monthsBefore($time, 12)->format('Y-m-d');
            try {
                $created = VesselRiskEvaluatorV2::time((string) $row['created_at']);
                $updated = $row['updated_at'] === null ? $created : VesselRiskEvaluatorV2::time((string) $row['updated_at']);
            } catch (InvalidArgumentException $e) {
                foreach ($targets as $code) $blocked[$code] = 'EVENT_ADMISSIBILITY_UNCONFIRMED';
                continue;
            }
            if ($row['verification_status'] !== 'VERIFIED' || $ambiguousDate || $created >= $time || $updated >= $time) {
                foreach ($targets as $code) $blocked[$code] = 'EVENT_ADMISSIBILITY_UNCONFIRMED';
                continue;
            }
            if ($group === 'LEGAL_VIOLATION' && $row['case_status'] !== 'CONVICTED') {
                $blocked['P01'] = 'EVENT_ADMISSIBILITY_UNCONFIRMED';
            }
            if ($group === 'ADMINISTRATIVE_ACTION') {
                $genericAdministrative = $genericAdministrative || $eventTypes === [];
                $specialAdministrative = $specialAdministrative || $eventTypes !== [];
            }
            foreach (['VESSEL_DETAINED' => 'P04', 'LICENSE_REVOKED' => 'P05'] as $typeCode => $parameter) {
                if ($group === 'ADMINISTRATIVE_ACTION' && $type['record_code'] === $typeCode
                    && (int) $row[$flags[$typeCode]] === 1) {
                    $stateEligible[$parameter][(string) $row['id']] = true;
                }
            }
            $revision = hash('sha256', json_encode([$row, $type], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $event = ['id' => 'COMPLIANCE:' . $row['id'], 'vessel_id' => $vesselId,
                'source_revision' => $revision, 'event_at' => $date . ' 00:00:00',
                'known_at' => $this->capture['known_at'], 'record_status' => 'ACTIVE', 'verified' => true,
                'group' => $group, 'event_types' => $eventTypes];
            foreach ($targets as $code) $events[$code][] = $event;
        }
        if ($genericAdministrative && $specialAdministrative) {
            $blocked['P02'] = 'EVENT_ADMISSIBILITY_UNCONFIRMED';
        }
        $currentStates = [];
        $candidateStates = [];
        $stateIndex = array_column($this->capture['states'], null, 'id');
        $stateBlocked = [];
        foreach ($this->capture['states'] as $state) {
            $code = $state['kind'] === 'DETENTION_STATE' ? 'P04' : 'P05';
            $reason = $code === 'P04' ? 'DETENTION_LIFECYCLE_UNCONFIRMED' : 'LICENSE_LIFECYCLE_UNCONFIRMED';
            try {
                $from = VesselRiskEvaluatorV2::time((string) $state['valid_from']);
                $to = VesselRiskEvaluatorV2::time((string) $state['valid_to']);
                $known = VesselRiskEvaluatorV2::time((string) $state['known_at']);
                $captured = VesselRiskEvaluatorV2::time((string) $state['captured_at']);
                if ($known >= $time || $captured >= $time || $from > $time || $to <= $time) continue;
                $payload = json_decode((string) $state['payload_json'], true, 512, JSON_THROW_ON_ERROR);
                $provenance = json_decode((string) $state['provenance_json'], true, 512, JSON_THROW_ON_ERROR);
            } catch (InvalidArgumentException | JsonException $e) {
                $blocked[$code] = $reason;
                $stateBlocked[$code] = true;
                continue;
            }
            $matching = array_values(array_filter($events[$code], static fn(array $event): bool =>
                $event['id'] === 'COMPLIANCE:' . $state['source_id']
                && $event['source_revision'] === ($payload['record_revision'] ?? null)));
            $allowed = $code === 'P04' ? ['DETAINED', 'RELEASED']
                : ['REVOKED_NO_VALID_REPLACEMENT', 'VALID_REPLACEMENT'];
            if ($known > $captured || $from >= $to || !is_array($payload) || !is_array($provenance) || empty($provenance['evidence_id'])
                || ($payload['verified'] ?? false) !== true || !in_array($payload['status'] ?? null, $allowed, true)
                || $state['source_table'] !== 'vessel_compliance_records' || count($matching) !== 1
                || !isset($stateEligible[$code][(string) $state['source_id']])
                || !hash_equals((string) $state['sha256'], hash('sha256', (string) $state['payload_json']))) {
                $blocked[$code] = $reason;
                $stateBlocked[$code] = true;
                continue;
            }
            if ($code === 'P05' && $payload['status'] === 'REVOKED_NO_VALID_REPLACEMENT'
                && ($payload['replacement_checked'] ?? false) !== true) {
                $blocked[$code] = $reason;
                $stateBlocked[$code] = true;
                continue;
            }
            if ($code === 'P05' && $payload['status'] === 'VALID_REPLACEMENT') {
                $license = $this->capture['licenses'][$payload['replacement_license_id'] ?? ''] ?? null;
                if (!$license || (int) $license['vessel_id'] !== $vesselId || (int) $license['is_active'] !== 1
                    || (int) $license['manual_deactivated'] !== 0 || $license['expiry_date'] === null
                    || $license['expiry_date'] < $time->format('Y-m-d')) {
                    $blocked[$code] = $reason;
                    $stateBlocked[$code] = true;
                    continue;
                }
            }
            $supersedes = $state['supersedes_id'];
            $previous = $supersedes === null ? null : ($stateIndex[$supersedes] ?? null);
            if ($supersedes !== null && (!$previous || (int) $supersedes >= (int) $state['id']
                || $previous['kind'] !== $state['kind'] || $previous['source_table'] !== $state['source_table']
                || $previous['source_id'] !== $state['source_id']
                || VesselRiskEvaluatorV2::time($previous['known_at']) > $known
                || VesselRiskEvaluatorV2::time($previous['captured_at']) > $captured)) {
                $blocked[$code] = $reason;
                $stateBlocked[$code] = true;
                continue;
            }
            $candidateStates[$code][$state['id']] = ['status' => $payload['status'], 'verified' => true, 'confirmed_current' => true,
                'vessel_id' => $vesselId, 'evidence_id' => (string) $state['id'],
                'source_id' => (string) $state['source_id'], 'source_revision' => (string) $state['source_revision'],
                'known_at' => $this->capture['known_at'], 'valid_from' => $state['valid_from'], 'valid_to' => $state['valid_to'],
                'supersedes_id' => $supersedes];
        }
        foreach ($candidateStates as $code => $candidates) {
            $superseded = [];
            foreach ($candidates as $candidate) {
                if ($candidate['supersedes_id'] !== null && isset($candidates[$candidate['supersedes_id']])) {
                    $superseded[$candidate['supersedes_id']] = true;
                }
            }
            $latest = array_diff_key($candidates, $superseded);
            if (count($latest) !== 1) {
                $blocked[$code] = $code === 'P04' ? 'DETENTION_LIFECYCLE_UNCONFIRMED' : 'LICENSE_LIFECYCLE_UNCONFIRMED';
                $stateBlocked[$code] = true;
                continue;
            }
            $currentStates[$code] = reset($latest);
        }
        $result = [];
        foreach ($events as $code => $items) {
            $overrideStatus = $code === 'P04' ? 'DETAINED' : 'REVOKED_NO_VALID_REPLACEMENT';
            $override = in_array($code, ['P04', 'P05'], true) && !isset($stateBlocked[$code])
                && ($currentStates[$code]['status'] ?? null) === $overrideStatus;
            if (isset($blocked[$code]) && !$override) {
                $result[$code] = ['status' => 'BLOCKED', 'reason_code' => $blocked[$code]];
                continue;
            }
            $result[$code] = ['status' => 'READY', 'contract_confirmed' => true, 'events' => $items,
                'history_check' => ['completed' => !isset($blocked[$code]), 'scope' => 'ALL_RECORDED_HISTORY',
                    'reference_at' => $time->format('Y-m-d H:i:s.u'),
                    'current_state_checked' => !in_array($code, ['P04','P05'], true)
                        || $items === [] || isset($currentStates[$code])]];
            if (isset($currentStates[$code])) $result[$code]['state'] = $currentStates[$code];
        }
        return $result;
    }
}
