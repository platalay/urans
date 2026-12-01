<?php
declare(strict_types=1);
require_once __DIR__ . '/VesselRiskEvaluatorV2.php';
require_once __DIR__ . '/VesselRiskComplianceSource.php';
require_once __DIR__ . '/VesselRiskPpsSource.php';

interface VesselRiskInputProvider
{
    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array;
}

final class VesselRiskSourceAdapter implements VesselRiskInputProvider
{
    private ?array $experimentalEntries = null;
    private ?string $experimentalSpanFrom = null;
    private array $chronologyFailures = [];
    private ?bool $complianceSchemaReadable = null;
    private ?bool $licenseSchemaReadable = null;
    private ?VesselRiskComplianceSource $complianceCapture = null;
    private bool $captureSchemaUnavailable = false;
    private ?VesselRiskPpsSource $ppsCapture = null;
    private bool $ppsSchemaUnavailable = false;

    public function __construct(private PDO $database)
    {
    }

    public function prepareCurrent(int $vesselId): void
    {
        $this->complianceCapture = null;
        $this->captureSchemaUnavailable = false;
        $this->ppsCapture = null;
        $this->ppsSchemaUnavailable = false;
        if ($this->complianceSchemaReadable() && $this->licenseSchemaReadable()) {
            try {
                $capture = new VesselRiskComplianceSource($this->database);
                $capture->capture($vesselId);
                $this->complianceCapture = $capture;
            } catch (PDOException $e) {
                if (!in_array((string) $e->getCode(), ['42000', '42S02', '42S22'], true)) throw $e;
                error_log('Vessel Risk compliance capture schema check failed: ' . $e);
                $this->captureSchemaUnavailable = true;
            }
        }
        try {
            $capture = new VesselRiskPpsSource($this->database);
            $capture->capture($vesselId);
            $this->ppsCapture = $capture;
        } catch (PDOException $e) {
            if (!in_array((string) $e->getCode(), ['42000', '42S02', '42S22'], true)) throw $e;
            error_log('Vessel Risk PPS capture schema check failed: ' . $e);
            $this->ppsSchemaUnavailable = true;
        }
    }

    public function preparedBundle(int $vesselId, string $referenceAt): array
    {
        $bundle = $this->bundle($vesselId, $referenceAt, 'STRICT_PIT');
        if ($this->complianceCapture !== null) {
            foreach ($this->complianceCapture->parameters($vesselId, VesselRiskEvaluatorV2::time($referenceAt)) as $code => $input) {
                $bundle['parameters'][$code] = $input;
            }
        } elseif ($this->captureSchemaUnavailable) {
            foreach (['P01','P02','P03','P04','P05','P06'] as $code) {
                $bundle['parameters'][$code] = ['status' => 'BLOCKED', 'reason_code' => 'SOURCE_SCHEMA_UNAVAILABLE'];
            }
        }
        if ($this->ppsCapture !== null) {
            foreach ($this->ppsCapture->parameters($vesselId, VesselRiskEvaluatorV2::time($referenceAt)) as $code => $input) {
                $bundle['parameters'][$code] = $input;
            }
        } elseif ($this->ppsSchemaUnavailable) {
            foreach (['P07','P08','P09'] as $code) {
                $bundle['parameters'][$code] = ['status' => 'BLOCKED', 'reason_code' => 'SOURCE_SCHEMA_UNAVAILABLE'];
            }
        }
        $bundle['limitations'] = array_values(array_unique(array_map(
            static fn(array $input): string => $input['reason_code'],
            array_filter($bundle['parameters'], static fn(array $input): bool => $input['status'] === 'BLOCKED')
        )));
        if (in_array($bundle['parameters']['P08']['reason_code'] ?? null,
            ['DATE_PRECISION_UNCONFIRMED', 'PPS_INDEX_UNAVAILABLE'], true)) {
            $bundle['limitations'][] = 'ARRIVAL_COVERAGE_FRESHNESS_UNCONFIRMED';
            $bundle['limitations'][] = 'INTERVAL_BOUNDARY_AND_ARRIVAL_CONTRACT_UNCONFIRMED';
            $bundle['limitations'][] = 'PPS_IDENTITY_AND_ENTRY_CONTRACT_UNCONFIRMED';
        }
        return $bundle;
    }

    public function bundle(int $vesselId, string $referenceAt, string $mode = 'STRICT_PIT'): array
    {
        $time = VesselRiskEvaluatorV2::time($referenceAt);
        if ($vesselId < 1 || !in_array($mode, ['STRICT_PIT','EXPLORATORY_ASOF'], true)) {
            throw new InvalidArgumentException('Invalid source adapter request.');
        }
        $reasons = ['P01' => 'EVENT_ADMISSIBILITY_UNCONFIRMED', 'P02' => 'EVENT_ADMISSIBILITY_UNCONFIRMED',
            'P03' => 'EVENT_ADMISSIBILITY_UNCONFIRMED', 'P04' => 'DETENTION_LIFECYCLE_UNCONFIRMED',
            'P05' => 'LICENSE_LIFECYCLE_UNCONFIRMED', 'P06' => 'EVENT_ADMISSIBILITY_UNCONFIRMED',
            'P07' => 'COMPLETED_VOYAGE_CONTRACT_UNCONFIRMED', 'P08' => 'ARRIVAL_COVERAGE_FRESHNESS_UNCONFIRMED',
            'P09' => 'INTERVAL_BOUNDARY_AND_ARRIVAL_CONTRACT_UNCONFIRMED'];
        if (!$this->complianceSchemaReadable()) {
            foreach (['P01', 'P02', 'P03', 'P04', 'P05', 'P06'] as $code) {
                $reasons[$code] = 'SOURCE_SCHEMA_UNAVAILABLE';
            }
        } elseif (!$this->licenseSchemaReadable()) {
            $reasons['P05'] = 'SOURCE_SCHEMA_UNAVAILABLE';
        }
        $parameters = [];
        foreach ($reasons as $code => $reason) {
            $parameters[$code] = ['status' => 'BLOCKED', 'reason_code' => $reason];
        }
        $limitations = array_values(array_unique($reasons));
        if ($mode === 'EXPLORATORY_ASOF') {
            $this->loadExperimentalEntries();
            if (!isset($this->chronologyFailures[$vesselId])) {
                $entries = array_values(array_filter($this->experimentalEntries[$vesselId] ?? [],
                    static fn(array $e): bool => VesselRiskEvaluatorV2::time($e['known_at']) < $time));
                foreach (['P08','P09'] as $code) {
                    $parameters[$code] = ['status' => 'READY', 'contract_confirmed' => false,
                        'exploratory_proxy' => true, 'entries' => $entries, 'coverage' => ['confirmed' => false],
                        'source_span_from' => $this->experimentalSpanFrom];
                }
            } else {
                foreach (['P08','P09'] as $code) {
                    $parameters[$code]['reason_code'] = 'SOURCE_CHRONOLOGY_CONFLICT';
                }
            }
            $limitations[] = 'DESCRIPTIVE_PPS_BERTH_DATE_PROXY_NOT_OPERATIONAL_VALIDATION';
            $limitations[] = 'CONFIDENCE_100_MAPPING_IS_NOT_CERTIFIED_IDENTITY_OR_COVERAGE';
            $limitations[] = 'CURRENT_REVISIONS_KNOWN_BEFORE_T_ONLY_NOT_RECONSTRUCTED_HISTORY';
        }
        return ['vessel_id' => $vesselId, 'reference_at' => $time->format('Y-m-d H:i:s.u'),
            'mode' => $mode, 'parameters' => $parameters, 'limitations' => $limitations];
    }

    private function complianceSchemaReadable(): bool
    {
        if ($this->complianceSchemaReadable !== null) {
            return $this->complianceSchemaReadable;
        }
        try {
            $this->database->query('SELECT v.id, r.id, r.vessel_master_id, r.record_type_id, r.record_group,
                    r.record_date, r.record_status, r.verification_status, r.port_entry_denied_flag,
                    r.vessel_detained_flag, r.license_revoked_flag, t.record_group, t.record_code
                FROM vessel_master v
                LEFT JOIN vessel_compliance_records r ON r.vessel_master_id = v.id
                LEFT JOIN ref_compliance_record_types t ON t.id = r.record_type_id
                WHERE 1 = 0');
            $this->complianceSchemaReadable = true;
        } catch (PDOException $e) {
            error_log('Vessel Risk compliance source schema check failed: ' . $e);
            $this->complianceSchemaReadable = false;
        }
        return $this->complianceSchemaReadable;
    }

    private function licenseSchemaReadable(): bool
    {
        if ($this->licenseSchemaReadable !== null) {
            return $this->licenseSchemaReadable;
        }
        try {
            $this->database->query('SELECT id, vessel_id, expiry_date, is_active, manual_deactivated
                FROM vessel_licenses WHERE 1 = 0');
            $this->licenseSchemaReadable = true;
        } catch (PDOException $e) {
            error_log('Vessel Risk license source schema check failed: ' . $e);
            $this->licenseSchemaReadable = false;
        }
        return $this->licenseSchemaReadable;
    }

    private function loadExperimentalEntries(): void
    {
        if ($this->experimentalEntries !== null) {
            return;
        }
        $sql = <<<'SQL'
SELECT pc.id,pc.berth_date,pc.departure_date,pc.created_at,pc.updated_at,pc.source_hash,
       b.completed_at,b.status,m.vessel_id,m.mapping_known_at,v.created_at master_created_at
FROM pps_port_calls pc
JOIN pps_import_batches b ON b.id=pc.import_batch_id
JOIN (
 SELECT source_vessel_name,COALESCE(source_registration_no,'') registration,
        MIN(vessel_id) vessel_id,
        MAX(GREATEST(created_at,COALESCE(updated_at,created_at),COALESCE(verified_at,created_at))) mapping_known_at
 FROM pps_vessel_mapping
 GROUP BY source_vessel_name,COALESCE(source_registration_no,'')
 HAVING COUNT(*)=1 AND COUNT(DISTINCT vessel_id)=1
    AND MIN(confidence_score)=100 AND MIN(COALESCE(match_method,'')) IN ('REGISTRATION_EXACT','NAME_EXACT')
) m ON m.source_vessel_name=pc.vessel_name AND m.registration=COALESCE(pc.vessel_registration_no,'')
JOIN vessel_master v ON v.id=m.vessel_id AND v.deleted_at IS NULL
WHERE pc.berth_date IS NOT NULL AND b.status='COMPLETED' AND b.completed_at IS NOT NULL
ORDER BY m.vessel_id,pc.berth_date,pc.id
SQL;
        $this->experimentalEntries = [];
        $span = $this->database->query('SELECT MIN(berth_date) FROM pps_port_calls WHERE berth_date IS NOT NULL')->fetchColumn();
        $this->experimentalSpanFrom = is_string($span) ? $span . ' 00:00:00' : null;
        foreach ($this->database->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $vessel = (int) $row['vessel_id'];
            if ($row['departure_date'] !== null && $row['departure_date'] < $row['berth_date']) {
                $this->chronologyFailures[$vessel] = true;
            }
            $known = max($row['created_at'], $row['updated_at'], $row['completed_at'], $row['mapping_known_at'], $row['master_created_at']);
            $this->experimentalEntries[$vessel][] = [
                'id' => 'PPS:' . $row['id'], 'vessel_id' => $vessel, 'actual' => true, 'cancelled' => false,
                'event_at' => $row['berth_date'] . ' 00:00:00', 'known_at' => $known,
                'precision' => 'DAY', 'source_revision' => hash('sha256', json_encode($row, JSON_THROW_ON_ERROR)),
                'source_table' => 'pps_port_calls', 'source_id' => (string) $row['id'],
            ];
        }
    }
}
