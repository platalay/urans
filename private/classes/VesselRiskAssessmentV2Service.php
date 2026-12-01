<?php
declare(strict_types=1);
require_once __DIR__ . '/VesselRiskFeature.php';
require_once __DIR__ . '/VesselRiskConfigurationService.php';
require_once __DIR__ . '/VesselRiskSourceAdapter.php';

final class VesselRiskAssessmentV2Service
{
    private string $failureStage = 'ASSESSMENT_PREPARATION_FAILED';

    public function __construct(private PDO $database, private ?VesselRiskInputProvider $provider = null)
    {
        $this->provider ??= new VesselRiskSourceAdapter($database);
    }

    private function bangkokNow(): string
    {
        $utc = (string) $this->database->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
        return VesselRiskEvaluatorV2::time($utc . 'Z')->format('Y-m-d H:i:s.u');
    }

    public function startAfterCommit(int $notificationId, ?int $actorId): void
    {
        if ($this->database->inTransaction()) {
            throw new LogicException('V2 processing requires a committed Notification.');
        }
        $claimed = false;
        $token = null;
        $clock = null;
        $configurationId = null;
        $stage = 'FREEZE_CLAIM_FAILED';
        try {
            $this->database->beginTransaction();
            $query = $this->database->prepare('SELECT vessel_risk_revision,vessel_risk_reference_at FROM notifications WHERE id=? FOR UPDATE');
            $query->execute([$notificationId]);
            $notification = $query->fetch(PDO::FETCH_ASSOC);
            if (!$notification || $notification['vessel_risk_revision'] === null
                || $notification['vessel_risk_reference_at'] === null) {
                throw new RuntimeException('Committed V2 Notification marker missing.');
            }
            $token = $notification['vessel_risk_revision'];
            $query = $this->database->prepare('SELECT request_token FROM vessel_risk_status WHERE notification_id=? FOR UPDATE');
            $query->execute([$notificationId]);
            if ($query->fetchColumn() === $token) {
                $this->database->commit();
                return;
            }
            $statement = $this->database->prepare("INSERT INTO vessel_risk_status
                (notification_id,request_token,assessment_status,assessment_id,updated_at,assessment_reference_at,
                 configuration_version_id,engine_version,request_snapshot_json,request_hash,failure_code)
                VALUES (?,?,'PENDING',NULL,NOW(),NULL,NULL,?,NULL,NULL,'FREEZE_IN_PROGRESS')
                ON DUPLICATE KEY UPDATE request_token=VALUES(request_token),assessment_status='PENDING',assessment_id=NULL,
                updated_at=NOW(),assessment_reference_at=NULL,configuration_version_id=NULL,engine_version=VALUES(engine_version),
                request_snapshot_json=NULL,request_hash=NULL,failure_code=VALUES(failure_code)");
            $statement->execute([$notificationId,$token,VesselRiskConfiguration::ENGINE]);
            $this->database->commit();
            $claimed = true;

            $stage = 'FREEZE_CONTEXT_FAILED';
            $this->database->beginTransaction();
            $query = $this->database->prepare('SELECT id,vessel_master_id,notification_date,notification_time,vessel_risk_revision
                FROM notifications WHERE id=? FOR UPDATE');
            $query->execute([$notificationId]);
            $notification = $query->fetch(PDO::FETCH_ASSOC);
            if (!$notification || $notification['vessel_risk_revision'] !== $token) {
                $this->database->commit();
                return;
            }
            $query = $this->database->prepare('SELECT assessment_status,request_snapshot_json FROM vessel_risk_status
                WHERE notification_id=? AND request_token=? FOR UPDATE');
            $query->execute([$notificationId,$token]);
            $status = $query->fetch(PDO::FETCH_ASSOC);
            if (!$status || $status['assessment_status'] !== 'PENDING' || $status['request_snapshot_json'] !== null) {
                $this->database->commit();
                return;
            }
            $configurations = new VesselRiskConfigurationService($this->database);
            $hasMaster = $configurations->lockForAssessment();
            $vesselId = (int) $notification['vessel_master_id'];
            if ($hasMaster && $vesselId > 0 && $this->provider instanceof VesselRiskSourceAdapter) {
                $stage = 'SOURCE_PREPARATION_FAILED';
                $this->provider->prepareCurrent($vesselId);
            }
            $clock = $this->bangkokNow();
            $time = VesselRiskEvaluatorV2::time($clock);
            $stage = 'CONFIGURATION_FAILED';
            $configuration = $hasMaster ? $configurations->effectiveAt($time->format('Y-m-d\TH:i:s.uP')) : null;
            if ($configuration === null) {
                $stage = 'NO_PUBLISHED_CONFIGURATION';
                throw new DomainException($stage);
            }
            $configurationId = (int) $configuration['id'];
            $stage = 'VESSEL_IDENTITY_UNCONFIRMED';
            if ($vesselId < 1) {
                if (!isset($configuration['payload']['baseline_date'])) {
                    throw new DomainException($stage);
                }
                $parameters = [];
                foreach (VesselRiskConfiguration::CODES as $code) {
                    $parameters[$code] = ['status'=>'BLOCKED','reason_code'=>$stage];
                }
                $bundle = ['vessel_id'=>null,'reference_at'=>$clock,'mode'=>'STRICT_PIT',
                    'parameters'=>$parameters,'limitations'=>[$stage]];
            } else {
                $stage = 'SOURCE_PREPARATION_FAILED';
                $bundle = isset($configuration['payload']['baseline_date']) && $this->provider instanceof VesselRiskSourceAdapter
                    ? $this->provider->preparedBundle($vesselId, $clock)
                    : $this->provider->bundle($vesselId, $clock, 'STRICT_PIT');
            }
            if (($bundle['mode'] ?? null) !== 'STRICT_PIT' || (int) ($bundle['vessel_id'] ?? 0) !== $vesselId
                || !isset($bundle['reference_at']) || VesselRiskEvaluatorV2::time($bundle['reference_at']) != $time) {
                throw new RuntimeException('Invalid intake source bundle.');
            }
            $bundleKeys = array_keys($bundle);
            sort($bundleKeys);
            $parameters = $bundle['parameters'] ?? null;
            $codes = is_array($parameters) ? array_keys($parameters) : [];
            sort($codes);
            $stage = 'SOURCE_SNAPSHOT_UNCONFIRMED';
            if ($bundleKeys !== ['limitations','mode','parameters','reference_at','vessel_id']
                || $codes !== VesselRiskConfiguration::CODES) {
                throw new DomainException($stage);
            }
            foreach ($parameters as $code => $parameter) {
                if (!is_array($parameter)) {
                    throw new DomainException($stage);
                }
                if (($parameter['status'] ?? null) === 'READY' && $code <= 'P06'
                    && isset($configuration['payload']['baseline_date']) && $this->provider instanceof VesselRiskSourceAdapter) {
                    $state = $parameter['state'] ?? null;
                    $overrideStatus = $code === 'P04' ? 'DETAINED' : 'REVOKED_NO_VALID_REPLACEMENT';
                    $override = in_array($code, ['P04','P05'], true) && is_array($state)
                        && ($state['status'] ?? null) === $overrideStatus
                        && ($state['verified'] ?? false) === true && ($state['confirmed_current'] ?? false) === true
                        && (int) ($state['vessel_id'] ?? 0) === $vesselId
                        && !empty($state['evidence_id']) && !empty($state['source_id']) && !empty($state['source_revision'])
                        && isset($state['known_at'], $state['valid_from'], $state['valid_to'])
                        && VesselRiskEvaluatorV2::time($state['known_at']) < $time
                        && VesselRiskEvaluatorV2::time($state['valid_from']) <= $time
                        && VesselRiskEvaluatorV2::time($state['valid_to']) > $time;
                    if (($parameter['contract_confirmed'] ?? false) !== true
                        || (($parameter['history_check']['completed'] ?? false) !== true && !$override)
                        || ($parameter['history_check']['scope'] ?? null) !== 'ALL_RECORDED_HISTORY'
                        || !isset($parameter['history_check']['reference_at'])
                        || VesselRiskEvaluatorV2::time($parameter['history_check']['reference_at']) != $time
                        || !isset($parameter['events']) || !is_array($parameter['events'])) {
                        throw new DomainException($stage);
                    }
                    foreach ($parameter['events'] as $event) {
                        if ((int) ($event['vessel_id'] ?? 0) !== $vesselId
                            || ($event['verified'] ?? false) !== true || ($event['record_status'] ?? null) !== 'ACTIVE'
                            || empty($event['id']) || empty($event['source_revision'])
                            || !isset($event['known_at'], $event['event_at'])
                            || VesselRiskEvaluatorV2::time($event['known_at']) >= $time
                            || VesselRiskEvaluatorV2::time($event['event_at']) >= $time) {
                            throw new DomainException($stage);
                        }
                    }
                    if (isset($parameter['state'])
                        && (!isset($parameter['state']['known_at'])
                            || VesselRiskEvaluatorV2::time($parameter['state']['known_at']) >= $time)) {
                        throw new DomainException($stage);
                    }
                    continue;
                }
                $fields = array_keys($parameter);
                sort($fields);
                if ($fields !== ['reason_code','status'] || $parameter['status'] !== 'BLOCKED'
                    || !is_string($parameter['reason_code']) || $parameter['reason_code'] === '') {
                    $stage = 'SOURCE_SNAPSHOT_UNCONFIRMED';
                    throw new DomainException($stage);
                }
            }
            $snapshot = ['notification'=>$notification,'request_token'=>$token,'configuration'=>$configuration,'bundle'=>$bundle];
            $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $stage = 'FREEZE_PERSISTENCE_FAILED';
            $statement = $this->database->prepare("UPDATE vessel_risk_status
                SET assessment_reference_at=?,configuration_version_id=?,request_snapshot_json=?,request_hash=?,
                    failure_code=NULL,updated_at=NOW()
                WHERE notification_id=? AND request_token=?");
            $statement->execute([$clock,$configurationId,$json,hash('sha256',$json),$notificationId,$token]);
            $this->database->commit();
        } catch (Throwable $e) {
            if ($this->database->inTransaction()) {
                try {
                    $this->database->rollBack();
                } catch (Throwable $rollbackException) {
                    error_log('Unable to roll back Vessel Risk V2 transaction: ' . $rollbackException);
                }
            }
            error_log('Vessel Risk V2 freeze failed for Notification ' . $notificationId . ' (' . $stage . '): ' . $e);
            if ($claimed && $token !== null) {
                try {
                    $statement = $this->database->prepare("UPDATE vessel_risk_status s JOIN notifications n ON n.id=s.notification_id
                        SET s.assessment_status='FAILED',s.failure_code=?,s.assessment_reference_at=?,
                            s.configuration_version_id=?,s.updated_at=NOW()
                        WHERE s.notification_id=? AND s.request_token=? AND n.vessel_risk_revision=?
                            AND s.assessment_status='PENDING' AND s.request_snapshot_json IS NULL");
                    $statement->execute([$stage,$clock,$configurationId,$notificationId,$token,$token]);
                } catch (Throwable $statusException) {
                    error_log('Unable to record Vessel Risk V2 freeze failure for Notification ' . $notificationId . ': ' . $statusException);
                }
            }
            return;
        }
        $this->attempt($notificationId, $actorId, $token);
    }

    public function retryToken(int $notificationId): string
    {
        if (!$this->database->inTransaction()) {
            throw new LogicException('Retry requires a Notification transaction.');
        }
        $query = $this->database->prepare('SELECT request_token,engine_version,request_snapshot_json FROM vessel_risk_status WHERE notification_id=? FOR UPDATE');
        $query->execute([$notificationId]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row || $row['engine_version'] !== VesselRiskConfiguration::ENGINE
            || $row['request_snapshot_json'] === null) {
            throw new DomainException('No frozen V2 request to retry.');
        }
        return $row['request_token'];
    }

    public function attempt(int $notificationId, ?int $actorId, string $token): void
    {
        if ($this->database->inTransaction()) {
            throw new LogicException('Assessment requires a separate transaction.');
        }
        $this->failureStage = 'ASSESSMENT_PREPARATION_FAILED';
        try {
            $query = $this->database->prepare('SELECT request_snapshot_json FROM vessel_risk_status WHERE notification_id=? AND request_token=?');
            $query->execute([$notificationId, $token]);
            $snapshot = $query->fetch(PDO::FETCH_ASSOC);
            if ($snapshot && $snapshot['request_snapshot_json'] === null) {
                return;
            }
            $this->assessAndStore($notificationId,$actorId,$token);
        } catch (Throwable $e) {
            error_log('Vessel Risk V2 failed for Notification ' . $notificationId . ': ' . $e);
            try {
                $statement = $this->database->prepare("UPDATE vessel_risk_status s JOIN notifications n ON n.id=s.notification_id
                    SET s.assessment_status='FAILED',s.failure_code=?,s.updated_at=NOW() WHERE s.notification_id=? AND s.request_token=?
                    AND n.vessel_risk_revision=? AND s.assessment_status<>'READY'");
                $statement->execute([$this->failureStage,$notificationId,$token,$token]);
            } catch (Throwable $statusException) {
                error_log('Unable to record Vessel Risk V2 failure for Notification ' . $notificationId . ': ' . $statusException);
            }
        }
    }

    public function assessAndStore(int $notificationId, ?int $actorId, string $token): ?array
    {
        if ($this->database->inTransaction()) {
            throw new LogicException('Assessment requires a separate transaction.');
        }
        $this->database->beginTransaction();
        try {
            $query = $this->database->prepare('SELECT vessel_risk_revision FROM notifications WHERE id=? FOR UPDATE');
            $query->execute([$notificationId]);
            if ($query->fetchColumn() !== $token) {
                $this->database->commit();
                return null;
            }
            $query = $this->database->prepare('SELECT * FROM vessel_risk_status WHERE notification_id=? AND request_token=? FOR UPDATE');
            $query->execute([$notificationId,$token]);
            $status = $query->fetch(PDO::FETCH_ASSOC);
            if (!$status || $status['engine_version'] !== VesselRiskConfiguration::ENGINE) {
                throw new RuntimeException('Frozen V2 request missing.');
            }
            if ($status['assessment_status'] === 'READY') {
                $this->database->commit();
                return null;
            }
            if (!hash_equals($status['request_hash'], hash('sha256',$status['request_snapshot_json']))) {
                throw new RuntimeException('Frozen request hash mismatch.');
            }
            $snapshot = json_decode($status['request_snapshot_json'],true,512,JSON_THROW_ON_ERROR);
            $configuration = $snapshot['configuration'];
            if ($snapshot['bundle']['mode'] !== 'STRICT_PIT' || (int)$snapshot['notification']['id'] !== $notificationId
                || $snapshot['request_token'] !== $token || (int)$configuration['id'] !== (int)$status['configuration_version_id']
                || !hash_equals($configuration['hash'],VesselRiskConfiguration::hash($configuration['payload']))) {
                throw new RuntimeException('Invalid frozen assessment context.');
            }
            $this->failureStage = 'ASSESSMENT_EVALUATION_FAILED';
            $result = VesselRiskEvaluatorV2::evaluate($configuration['payload'],$snapshot['bundle']);
            $result['configuration'] = $configuration;
            $result['notification_id'] = $notificationId;
            $result['request_token'] = $token;
            $result['input_manifest_sha256'] = $status['request_hash'];
            $result['assessed_at'] = $this->bangkokNow();
            $json = json_encode($result,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $this->failureStage = 'ASSESSMENT_PERSISTENCE_FAILED';
            $insert = $this->database->prepare('INSERT INTO vessel_risk_assessments
                (notification_id,vessel_master_id,assessment_version,assessed_at,assessed_by,final_level,overall_score,result_json,
                 configuration_version_id,assessment_reference_at,request_token,weighted_coverage,available_parameters,
                 na_parameters,input_manifest_sha256,result_schema_version) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $insert->execute([$notificationId,$result['vessel_master_id'],VesselRiskConfiguration::ENGINE,$result['assessed_at'],
                $actorId !== null && $actorId <= 2147483647 ? $actorId : null,$result['final_level'],$result['overall_score'],$json,
                $configuration['id'],$result['assessment_reference_at'],$token,$result['weighted_coverage'],$result['available_parameters'],
                $result['na_parameters'],$status['request_hash'],'2']);
            $assessmentId = (int)$this->database->lastInsertId();
            $detail = $this->database->prepare('INSERT INTO vessel_risk_assessment_parameters
                (assessment_id,parameter_code,level,score,weight_bp,raw_contribution,normalized_contribution,observed,
                 reference_mean,history_count,reference_from,reference_to,signed_deviation,absolute_deviation,reason_code,detail_json)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($result['parameters'] as $p) {
                $date = static fn(?string $value): ?string => $value === null ? null : VesselRiskEvaluatorV2::time($value)->format('Y-m-d H:i:s.u');
                $detail->execute([$assessmentId,$p['code'],$p['level'],$p['score'],(int)round($p['weight']*100),
                    $p['raw_contribution'],$p['normalized_contribution'],is_numeric($p['observed_value']) ? $p['observed_value'] : null,
                    $p['reference_mean'],$p['history_count'],$date($p['reference_from']),$date($p['reference_to']),
                    $p['signed_deviation'],$p['absolute_deviation'],$p['reason_code'],json_encode($p,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            }
            $this->failureStage = 'ASSESSMENT_AUDIT_FAILED';
            $audit = $this->database->prepare("INSERT INTO audit_logs(user_id,action,target_table,record_id,description)
                VALUES (?,'VESSEL_RISK_V2_ASSESSED','vessel_risk_assessments',?,?)");
            $audit->execute([$actorId !== null && $actorId <= 2147483647 ? $actorId : null,
                $assessmentId <= 2147483647 ? $assessmentId : null,
                json_encode(['assessment_id'=>(string)$assessmentId,'actor_id'=>$actorId,'notification_id'=>$notificationId,
                    'config_version_id'=>$configuration['id'],'final_level'=>$result['final_level']],JSON_THROW_ON_ERROR)]);
            $auditId = (int) $this->database->lastInsertId();
            $reference = $this->database->prepare('INSERT INTO vessel_risk_assessment_audit_refs (audit_log_id,assessment_id) VALUES (?,?)');
            $reference->execute([$auditId, $assessmentId]);
            $this->failureStage = 'ASSESSMENT_PERSISTENCE_FAILED';
            $pointer = $this->database->prepare("UPDATE vessel_risk_status SET assessment_status='READY',assessment_id=?,failure_code=NULL,updated_at=NOW()
                WHERE notification_id=? AND request_token=?");
            $pointer->execute([$assessmentId,$notificationId,$token]);
            $this->database->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $e;
        }
    }
}
