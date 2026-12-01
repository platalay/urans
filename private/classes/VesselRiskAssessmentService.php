<?php

declare(strict_types=1);
require_once __DIR__ . '/VesselRiskFeature.php';

class VesselRiskAssessmentService
{
    public const VERSION = 'VESSEL_PERCENTILE_V1';
    private const DQF_CODES = ['DQF-001', 'DQF-002', 'DQF-003', 'DQF-004', 'DQF-006'];
    private const PARAMETERS = [
        'average_cc' => [null, null, null, 'definition_unavailable'],
        'entry_frequency' => ['entry_count_30d', null, null, 'direction_unconfirmed'],
        'entry_interval' => ['days_since_previous_entry', null, null, 'direction_unconfirmed'],
        'legal_history' => ['legal_violation_count_12m', 12, 'LEGAL_VIOLATION', null],
        'administrative_history' => ['administrative_action_count_12m', 12, 'ADMINISTRATIVE_ACTION', null],
        'entry_denial' => ['port_entry_denied_count_24m', null, null, 'direction_unconfirmed'],
        'detention_history' => ['vessel_detained_count_24m', 24, 'vessel_detained_flag', null],
        'license_history' => ['license_revoked_count_24m', 24, 'license_revoked_flag', null],
        'abnormal_history' => ['abnormal_event_count_6m', 6, 'ABNORMAL_EVENT', null],
    ];

    public function __construct(private PDO $database)
    {
    }

    public static function level(float $score): string
    {
        if (!is_finite($score) || $score < 0 || $score > 100) {
            throw new InvalidArgumentException('Invalid Vessel Risk score.');
        }
        return $score < 50 ? 'LOW' : ($score < 75 ? 'MEDIUM' : 'HIGH');
    }

    public static function percentile(float $value, array $population): float
    {
        if ($population === []) {
            throw new InvalidArgumentException('Vessel Risk population is empty.');
        }
        $less = 0;
        $equal = 0;
        foreach ($population as $entry) {
            if (!is_numeric($entry) || !is_finite((float) $entry)) {
                throw new InvalidArgumentException('Invalid Vessel Risk population value.');
            }
            $less += (float) $entry < $value ? 1 : 0;
            $equal += (float) $entry === $value ? 1 : 0;
        }
        return 100 * ($less + 0.5 * $equal) / count($population);
    }

    public static function calculate(array $notification, array $fleetIds, array $records, array $flags, array $contract): array
    {
        $date = (string) ($notification['notification_date'] ?? '');
        $vesselId = (int) ($notification['vessel_master_id'] ?? 0);
        $parameters = [];
        $scores = [];
        $rank = ['INSUFFICIENT_DATA' => 0, 'LOW' => 1, 'MEDIUM' => 2, 'HIGH' => 3];
        $ruleLevel = $vesselId > 0 ? 'INSUFFICIENT_DATA' : 'MEDIUM';
        $rules = $vesselId > 0 ? [] : [['code' => 'RB-001', 'level' => 'MEDIUM']];
        foreach ($flags as $flag) {
            if ((int) $flag['vessel_id'] !== $vesselId || (int) $flag['is_active'] !== 1
                || !in_array($flag['dqf_code'], self::DQF_CODES, true)) {
                continue;
            }
            $severity = $flag['severity'] === 'HIGH' ? 'HIGH' : ($flag['severity'] === 'WARN' ? 'MEDIUM' : null);
            if ($severity !== null) {
                $rules[] = ['code' => 'RB-DQF', 'dqf_id' => (int) $flag['id'], 'dqf_code' => $flag['dqf_code'], 'level' => $severity];
                if ($rank[$severity] > $rank[$ruleLevel]) {
                    $ruleLevel = $severity;
                }
            }
        }
        $eligible = [];
        $fleetLookup = array_fill_keys($fleetIds, true);
        foreach ($records as $record) {
            if ($date !== '' && $record['record_status'] === 'ACTIVE' && $record['record_date'] < $date
                && isset($fleetLookup[(int) $record['vessel_master_id']])) {
                $eligible[(int) $record['vessel_master_id']][] = $record;
            }
        }
        foreach (self::PARAMETERS as $code => [$feature, $months, $signal, $reason]) {
            $item = [
                'code' => $code, 'feature' => $feature, 'lookback_months' => $months,
                'source' => $months !== null ? 'vessel_compliance_records' : null,
                'direction' => $months !== null ? 'HIGHER_IS_RISKIER' : null,
                'value' => null, 'score' => null, 'level' => null, 'reason' => $reason,
                'reference_values' => [],
            ];
            if ($reason === null) {
                if ($date === '' || !in_array($feature, $contract['features'] ?? [], true)) {
                    $item['reason'] = $date === '' ? 'notification_date_missing' : 'published_feature_unavailable';
                } elseif (!isset($eligible[$vesselId])) {
                    $item['reason'] = 'no_history';
                } else {
                    // MySQL DATE_SUB clamps month-end dates; preserve that definition without PHP month overflow.
                    $day = new DateTimeImmutable($date);
                    $start = $day->modify('first day of this month')->modify('-' . $months . ' months');
                    $start = $start->setDate((int) $start->format('Y'), (int) $start->format('m'), min((int) $day->format('d'), (int) $start->format('t')))->format('Y-m-d');
                    foreach ($eligible as $id => $history) {
                        $count = 0;
                        foreach ($history as $record) {
                            if ($record['record_date'] >= $start) {
                                $count += str_ends_with($signal, '_flag')
                                    ? ((int) $record[$signal] === 1 ? 1 : 0)
                                    : ($record['record_group'] === $signal ? 1 : 0);
                            }
                        }
                        $item['reference_values'][] = ['vessel_id' => $id, 'value' => $count];
                        if ($id === $vesselId) {
                            $item['value'] = $count;
                        }
                    }
                    $item['score'] = self::percentile((float) $item['value'], array_column($item['reference_values'], 'value'));
                    $item['level'] = self::level($item['score']);
                    $item['reason'] = null;
                    $scores[] = $item['score'];
                }
            }
            $parameters[] = $item;
        }
        $overall = $scores !== [] ? array_sum($scores) / count($scores) : null;
        $percentileLevel = $overall === null ? 'INSUFFICIENT_DATA' : self::level($overall);
        $final = $rank[$ruleLevel] > $rank[$percentileLevel] ? $ruleLevel : $percentileLevel;
        return [
            'version' => self::VERSION, 'notification_id' => (int) $notification['id'],
            'vessel_master_id' => $vesselId > 0 ? $vesselId : null,
            'assessment_datetime' => trim($date . ' ' . ($notification['notification_time'] ?? '00:00:00')),
            'published_contract' => $contract, 'parameters' => $parameters,
            'overall_score' => $overall, 'percentile_level' => $percentileLevel,
            'rule_level' => $ruleLevel, 'rules' => $rules, 'final_level' => $final,
            'available_parameters' => count($scores), 'total_parameters' => count(self::PARAMETERS),
            'completeness_percent' => 100 * count($scores) / count(self::PARAMETERS),
            'fleet_size' => count($fleetIds),
        ];
    }

    public function markPending(int $notificationId): string
    {
        if (VesselRiskFeature::LIVE_ENABLED) {
            throw new LogicException('V2 requests must not freeze in the Notification transaction.');
        }
        if (!$this->database->inTransaction()) {
            throw new LogicException('Vessel Risk pending status requires a notification transaction.');
        }
        $token = bin2hex(random_bytes(16));
        $statement = $this->database->prepare('UPDATE notifications SET vessel_risk_revision=?,updated_at=updated_at WHERE id=?');
        $statement->execute([$token, $notificationId]);
        if ($statement->rowCount() !== 1) {
            throw new OutOfBoundsException('Notification not found for Vessel Risk.');
        }
        return $token;
    }

    public function attempt(int $notificationId, ?int $userId, string $token): void
    {
        if (VesselRiskFeature::LIVE_ENABLED) {
            (new VesselRiskAssessmentV2Service($this->database))->attempt($notificationId,$userId,$token);
            return;
        }
        if ($this->database->inTransaction()) {
            throw new LogicException('Vessel Risk assessment requires a separate transaction.');
        }
        try {
            $this->assessAndStore($notificationId, $userId, $token);
        } catch (Throwable $exception) {
            error_log('Vessel Risk assessment failed for notification ' . $notificationId . ': ' . $exception);
            try {
                $this->database->beginTransaction();
                $statement = $this->database->prepare('SELECT vessel_risk_revision FROM notifications WHERE id=? FOR UPDATE');
                $statement->execute([$notificationId]);
                if ($statement->fetchColumn() === $token) {
                    $this->storeStatus($notificationId, $token, 'FAILED', null);
                }
                $this->database->commit();
            } catch (Throwable $statusException) {
                if ($this->database->inTransaction()) {
                    $this->database->rollBack();
                }
                error_log('Unable to record Vessel Risk failure for notification ' . $notificationId . ': ' . $statusException);
            }
        }
    }

    public function assessAndStore(int $notificationId, ?int $userId, string $token): ?array
    {
        if ($this->database->inTransaction()) {
            throw new LogicException('Vessel Risk assessment requires a separate transaction.');
        }
        $this->database->beginTransaction();
        try {
            $query = $this->database->prepare('SELECT id,vessel_master_id,notification_date,notification_time,vessel_risk_revision FROM notifications WHERE id=? FOR UPDATE');
            $query->execute([$notificationId]);
            $notification = $query->fetch(PDO::FETCH_ASSOC);
            if (!$notification) {
                throw new OutOfBoundsException('Notification not found for Vessel Risk.');
            }
            if ($notification['vessel_risk_revision'] !== $token) {
                $this->database->commit();
                return null;
            }
            $query = $this->database->prepare('SELECT assessment_status FROM vessel_risk_status WHERE notification_id=? AND request_token=?');
            $query->execute([$notificationId, $token]);
            if ($query->fetchColumn() === 'READY') {
                $this->database->commit();
                return null;
            }
            $fleetIds = array_map('intval', $this->database->query('SELECT id FROM vessel_master WHERE deleted_at IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
            $query = $this->database->prepare('SELECT id,vessel_master_id,record_group,record_date,record_status,vessel_detained_flag,license_revoked_flag FROM vessel_compliance_records WHERE record_status="ACTIVE" AND record_date < ? ORDER BY id');
            $query->execute([$notification['notification_date']]);
            $records = $query->fetchAll(PDO::FETCH_ASSOC);
            $query = $this->database->prepare('SELECT id,vessel_id,dqf_code,severity,is_active FROM vessel_dqf_flag WHERE vessel_id=? AND is_active=1 ORDER BY id');
            $query->execute([(int) ($notification['vessel_master_id'] ?? 0)]);
            $result = self::calculate($notification, $fleetIds, $records, $query->fetchAll(PDO::FETCH_ASSOC), $this->publishedContract());
            $result['assessed_at'] = (new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok')))->format('Y-m-d H:i:s');
            $statement = $this->database->prepare('INSERT INTO vessel_risk_assessments (notification_id,vessel_master_id,assessment_version,assessed_at,assessed_by,final_level,overall_score,result_json) VALUES (?,?,?,?,?,?,?,?)');
            $statement->execute([$notificationId, $result['vessel_master_id'], self::VERSION, $result['assessed_at'], $userId, $result['final_level'], $result['overall_score'], json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            $assessmentId = (int) $this->database->lastInsertId();
            if (!Audit::log('VESSEL_RISK_ASSESSED', 'vessel_risk_assessments', $assessmentId, json_encode(['notification_id' => $notificationId, 'final_level' => $result['final_level']], JSON_THROW_ON_ERROR))) {
                throw new RuntimeException('Unable to write Vessel Risk audit.');
            }
            $this->storeStatus($notificationId, $token, 'READY', $assessmentId);
            $this->database->commit();
            return $result;
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function current(int $notificationId): array
    {
        $v2Columns = VesselRiskFeature::LIVE_ENABLED
            ? ',s.engine_version,s.failure_code,s.request_snapshot_json,n.vessel_risk_reference_at' : '';
        $statement = $this->database->prepare('
            SELECT n.vessel_risk_revision,s.assessment_status,a.result_json' . $v2Columns . '
            FROM notifications n
            LEFT JOIN vessel_risk_status s ON s.notification_id=n.id AND s.request_token=n.vessel_risk_revision
            LEFT JOIN vessel_risk_assessments a ON a.id=s.assessment_id AND a.notification_id=n.id
            WHERE n.id=?
        ');
        $statement->execute([$notificationId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new OutOfBoundsException('Notification not found for Vessel Risk.');
        }
        if ($row['vessel_risk_revision'] === null) {
            return ['status' => 'NOT_ASSESSED', 'result' => null];
        }
        if ($row['assessment_status'] === null) {
            if (VesselRiskFeature::LIVE_ENABLED && $row['vessel_risk_reference_at'] !== null) {
                return ['status' => 'UNAVAILABLE', 'result' => null,
                    'failure_code' => 'REQUEST_NOT_RECORDED', 'retryable' => false];
            }
            return ['status' => 'PENDING', 'result' => null];
        }
        if (VesselRiskFeature::LIVE_ENABLED && ($row['engine_version'] ?? null) === 'VESSEL_WEIGHTED_V2'
            && $row['assessment_status'] === 'PENDING' && $row['request_snapshot_json'] === null) {
            return ['status' => 'UNAVAILABLE', 'result' => null,
                'failure_code' => 'FREEZE_INCOMPLETE', 'retryable' => false];
        }
        if ($row['assessment_status'] === 'READY' && $row['result_json'] !== null) {
            return ['status' => 'READY', 'result' => json_decode($row['result_json'], true, 512, JSON_THROW_ON_ERROR)];
        }
        if (!in_array($row['assessment_status'], ['PENDING', 'FAILED'], true)) {
            error_log('Invalid Vessel Risk status or missing assessment for notification ' . $notificationId);
            return ['status' => 'UNAVAILABLE', 'result' => null];
        }
        $state = ['status' => $row['assessment_status'], 'result' => null];
        if (VesselRiskFeature::LIVE_ENABLED && ($row['engine_version'] ?? null) === 'VESSEL_WEIGHTED_V2') {
            $state['failure_code'] = $row['failure_code'];
            $state['retryable'] = $row['request_snapshot_json'] !== null;
        }
        return $state;
    }

    private function storeStatus(int $notificationId, string $token, string $status, ?int $assessmentId): void
    {
        $statement = $this->database->prepare('
            INSERT INTO vessel_risk_status (notification_id,request_token,assessment_status,assessment_id,updated_at)
            VALUES (?,?,?,?,NOW())
            ON DUPLICATE KEY UPDATE request_token=VALUES(request_token),assessment_status=VALUES(assessment_status),
                assessment_id=VALUES(assessment_id),updated_at=NOW()
        ');
        $statement->execute([$notificationId, $token, $status, $assessmentId]);
    }

    private function publishedContract(): array
    {
        $rows = $this->database->query('SELECT model_run_id,artifact_path FROM ml_models WHERE is_active=1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            return ['features' => [], 'reason' => 'published_model_unavailable'];
        }
        $model = $rows[0];
        $path = rtrim($model['artifact_path'], '/\\') . DIRECTORY_SEPARATOR . 'model_metadata.json';
        if (!is_file($path)) {
            return ['features' => [], 'model_run_id' => $model['model_run_id'], 'reason' => 'published_metadata_unavailable'];
        }
        $metadata = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($metadata['trained_feature_list'] ?? null)) {
            throw new RuntimeException('Invalid published Vessel Risk feature contract.');
        }
        return ['features' => $metadata['trained_feature_list'], 'model_run_id' => $model['model_run_id'], 'sha256' => hash_file('sha256', $path), 'reason' => null];
    }
}
