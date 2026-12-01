<?php
declare(strict_types=1);
require_once __DIR__ . '/VesselRiskEvaluatorV2.php';

final class VesselRiskPpsSource
{
    private ?array $capture = null;

    public function __construct(private PDO $database)
    {
    }

    public function capture(int $vesselId): void
    {
        if (!$this->database->inTransaction()) {
            throw new LogicException('PPS capture requires the freeze transaction.');
        }
        $mappingIndex = $this->leadingIndex('pps_vessel_mapping', 'vessel_id');
        $portCallIndex = $this->leadingIndex('pps_port_calls', 'vessel_name');
        if ($mappingIndex === null || $portCallIndex === null) {
            $this->capture = ['vessel_id' => $vesselId, 'index_unavailable' => true, 'candidates' => []];
            return;
        }
        $mappingIndex = str_replace('`', '``', $mappingIndex);
        $portCallIndex = str_replace('`', '``', $portCallIndex);
        $query = $this->database->prepare("SELECT pc.berth_date,pc.created_at,pc.updated_at,
                b.completed_at,m.created_at mapping_created_at,m.updated_at mapping_updated_at,m.verified_at
            FROM pps_vessel_mapping m FORCE INDEX (`$mappingIndex`)
            JOIN pps_port_calls pc FORCE INDEX (`$portCallIndex`) ON pc.vessel_name=m.source_vessel_name
                AND COALESCE(pc.vessel_registration_no,'')=COALESCE(m.source_registration_no,'')
            JOIN pps_import_batches b ON b.id=pc.import_batch_id
            WHERE m.vessel_id=? AND m.verified_by IS NOT NULL AND m.verified_at IS NOT NULL
                AND b.status='COMPLETED' AND b.completed_at IS NOT NULL AND pc.berth_date IS NOT NULL");
        $query->execute([$vesselId]);
        $this->capture = ['vessel_id' => $vesselId, 'candidates' => $query->fetchAll(PDO::FETCH_ASSOC)];
    }

    private function leadingIndex(string $table, string $column): ?string
    {
        foreach ($this->database->query("SHOW INDEX FROM `$table`")->fetchAll(PDO::FETCH_ASSOC) as $index) {
            if ((int) $index['Seq_in_index'] === 1 && $index['Column_name'] === $column) {
                return (string) $index['Key_name'];
            }
        }
        return null;
    }

    public function parameters(int $vesselId, DateTimeImmutable $time): array
    {
        if ($this->capture === null || $this->capture['vessel_id'] !== $vesselId) {
            throw new LogicException('No PPS capture for this vessel.');
        }
        $parameters = [
            'P07' => ['status' => 'BLOCKED', 'reason_code' => 'COMPLETED_VOYAGE_CONTRACT_UNCONFIRMED'],
            'P08' => ['status' => 'BLOCKED', 'reason_code' => 'ARRIVAL_COVERAGE_FRESHNESS_UNCONFIRMED'],
            'P09' => ['status' => 'BLOCKED', 'reason_code' => 'INTERVAL_BOUNDARY_AND_ARRIVAL_CONTRACT_UNCONFIRMED'],
        ];
        if (($this->capture['index_unavailable'] ?? false) === true) {
            $parameters['P08']['reason_code'] = 'PPS_INDEX_UNAVAILABLE';
            $parameters['P09']['reason_code'] = 'PPS_INDEX_UNAVAILABLE';
            return $parameters;
        }
        foreach ($this->capture['candidates'] as $candidate) {
            if ($candidate['berth_date'] >= $time->format('Y-m-d')) continue;
            try {
                foreach (['created_at','updated_at','completed_at','mapping_created_at','mapping_updated_at','verified_at'] as $field) {
                    if (VesselRiskEvaluatorV2::time((string) $candidate[$field]) >= $time) continue 2;
                }
            } catch (InvalidArgumentException $e) {
                error_log('Vessel Risk PPS candidate has an invalid source timestamp: ' . $e->getMessage());
                continue;
            }
            $parameters['P08']['reason_code'] = 'DATE_PRECISION_UNCONFIRMED';
            $parameters['P09']['reason_code'] = 'DATE_PRECISION_UNCONFIRMED';
            break;
        }
        return $parameters;
    }
}
