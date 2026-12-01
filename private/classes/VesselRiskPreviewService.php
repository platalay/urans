<?php
declare(strict_types=1);
require_once __DIR__ . '/VesselRiskConfigurationService.php';
require_once __DIR__ . '/VesselRiskSourceAdapter.php';

final class VesselRiskPreviewFailure extends RuntimeException
{
    public function __construct(public int $runId, Throwable $cause)
    {
        parent::__construct('Vessel Risk preview failed; run #' . $runId,0,$cause);
    }
}

final class VesselRiskPreviewService
{
    private string $inputDirectory;

    public function __construct(private PDO $database, private ?VesselRiskInputProvider $provider = null, ?string $inputDirectory = null)
    {
        $this->provider ??= new VesselRiskSourceAdapter($database);
        $configured = getenv('VESSEL_RISK_PREVIEW_STORAGE');
        $this->inputDirectory = $inputDirectory ?? (is_string($configured) ? $configured : '');
    }

    private function storeInputs(array $lines): array
    {
        if ($this->inputDirectory === '') {
            throw new RuntimeException('VESSEL_RISK_PREVIEW_STORAGE must name private storage outside the web/project roots.');
        }
        $configuredRoots = getenv('VESSEL_RISK_PREVIEW_WEB_ROOTS');
        if (!is_string($configuredRoots) || trim($configuredRoots) === '') {
            throw new RuntimeException('VESSEL_RISK_PREVIEW_WEB_ROOTS must list all web-exposed filesystem roots.');
        }
        $roots = [dirname(__DIR__,2)];
        foreach (explode(PATH_SEPARATOR, $configuredRoots) as $root) {
            $root = trim($root);
            if ($root === '' || !preg_match('~^(?:[A-Za-z]:[\\\\/]|[\\\\/]{2}|/)~', $root)
                || !is_dir($root) || realpath($root) === false) {
                throw new RuntimeException('Invalid VESSEL_RISK_PREVIEW_WEB_ROOTS entry.');
            }
            $roots[] = $root;
        }
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            if (!is_dir($_SERVER['DOCUMENT_ROOT']) || realpath($_SERVER['DOCUMENT_ROOT']) === false) {
                throw new RuntimeException('Unable to verify the current web document root.');
            }
            $roots[] = $_SERVER['DOCUMENT_ROOT'];
        }
        $bytes = gzencode(implode("\n",$lines),6);
        if ($bytes === false) {
            throw new RuntimeException('Unable to compress frozen preview inputs.');
        }
        $digest = hash('sha256',$bytes);
        if (!is_dir($this->inputDirectory) && !mkdir($this->inputDirectory,0700,true)) {
            throw new RuntimeException('Private preview storage is not writable.');
        }
        $resolvedStorage = realpath($this->inputDirectory);
        if ($resolvedStorage === false) {
            throw new RuntimeException('Unable to resolve private preview storage.');
        }
        $storage = rtrim($resolvedStorage,'/\\') . DIRECTORY_SEPARATOR;
        foreach ($roots as $root) {
            $public = rtrim(realpath($root),'/\\') . DIRECTORY_SEPARATOR;
            if (strncasecmp($storage,$public,strlen($public)) === 0) {
                throw new RuntimeException('Preview evidence storage must be outside the web and project roots.');
            }
        }
        $filename = $digest . '.ndjson.gz';
        $path = $this->inputDirectory . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path) && file_put_contents($path,$bytes,LOCK_EX) !== strlen($bytes)) {
            throw new RuntimeException('Unable to persist frozen preview inputs.');
        }
        if (!hash_equals($digest,hash_file('sha256',$path))) {
            throw new RuntimeException('Frozen preview file content mismatch.');
        }
        return ['filename'=>$filename,'sha256'=>$digest,'bytes'=>strlen($bytes),'encoding'=>'GZIP_NDJSON'];
    }

    public static function quantile(array $values, float $percentile): ?float
    {
        if (!is_finite($percentile) || $percentile < 0 || $percentile > 100) {
            throw new InvalidArgumentException('Invalid percentile selector.');
        }
        if ($values === []) {
            return null;
        }
        foreach ($values as $value) {
            if (!is_numeric($value) || !is_finite((float) $value)) {
                throw new InvalidArgumentException('Invalid deviation sample.');
            }
        }
        sort($values, SORT_NUMERIC);
        $position = (count($values) - 1) * $percentile / 100;
        $lower = (int) floor($position);
        $upper = (int) ceil($position);
        return (float) $values[$lower] + ($values[$upper] - $values[$lower]) * ($position - $lower);
    }

    public function calculatePercentiles(int $id, string $mode, string $referenceAt, int $actorId, string $reason): array
    {
        return $this->execute('PERCENTILE', $id, $mode, $referenceAt, $actorId, $reason);
    }

    public function simulate(int $id, string $mode, string $referenceAt, int $actorId, string $reason): array
    {
        return $this->execute('SIMULATION', $id, $mode, $referenceAt, $actorId, $reason);
    }

    private function execute(string $kind, int $id, string $mode, string $referenceAt, int $actorId, string $reason): array
    {
        if ($this->database->inTransaction()) {
            throw new LogicException('Preview requires a separate transaction.');
        }
        $time = VesselRiskEvaluatorV2::time($referenceAt);
        if (!preg_match('/(?:Z|[+-]\d{2}:\d{2})\z/', $referenceAt)
            || !in_array($mode, ['STRICT_PIT','EXPLORATORY_ASOF'], true) || trim($reason) === '') {
            throw new InvalidArgumentException('Preview mode, explicit timezone and change reason are required.');
        }
        if ($time > new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok'))) {
            throw new InvalidArgumentException('Future assessment reference is not permitted.');
        }
        $contextReady = false;
        $this->database->beginTransaction();
        try {
            $actorQuery = $this->database->prepare("SELECT id,username FROM users WHERE id=? AND role='superuser' AND is_active=1");
            $actorQuery->execute([$actorId]);
            $actor = $actorQuery->fetch(PDO::FETCH_ASSOC);
            if (!$actor) {
                throw new DomainException('Active superuser required.');
            }
            $configurations = new VesselRiskConfigurationService($this->database);
            $draft = $configurations->getVersion($id);
            if ($draft['status'] !== 'DRAFT') {
                throw new DomainException('Preview requires a Draft configuration.');
            }
            $requestedAt = (string) $this->database->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
            $contextReady = true;
            $baseline = $configurations->effectiveAt($time->format(DATE_ATOM));
            $vessels = $this->database->query('SELECT id FROM vessel_master WHERE deleted_at IS NULL ORDER BY id LIMIT 501')->fetchAll(PDO::FETCH_COLUMN);
            if (count($vessels) > 500) {
                throw new DomainException('Preview limit is 500 vessels; a bounded batch workflow is required for larger fleets.');
            }
            $started = microtime(true);
            $hashes = [];
            $deviations = ['P07'=>[],'P08'=>[],'P09'=>[]];
            $distributions = [];
            $excluded = [];
            $rows = [];
            $changed = 0;
            $compared = 0;
            $draftDistribution = [];
            $baselineDistribution = [];
            $transitions = [];
            $limitations = [];
            $operationalEligible = 0;
            $frozenInputLines = [];
            foreach ($vessels as $vessel) {
                if (microtime(true) - $started > 20) {
                    throw new RuntimeException('Preview exceeded the 20-second computation limit.');
                }
                $bundle = $this->provider->bundle((int) $vessel, $time->format('Y-m-d H:i:s.u'), $mode);
                if ((int) $bundle['vessel_id'] !== (int) $vessel || $bundle['mode'] !== $mode
                    || VesselRiskEvaluatorV2::time($bundle['reference_at']) != $time) {
                    throw new RuntimeException('Source provider changed the requested identity, mode or reference time.');
                }
                $inputLine = json_encode($bundle, JSON_THROW_ON_ERROR);
                $frozenInputLines[] = $inputLine;
                $hashes[$vessel] = hash('sha256', $inputLine);
                $draftResult = VesselRiskEvaluatorV2::evaluate($draft['payload'], $bundle);
                $operationalEligible += $draftResult['operational_eligible'] ? 1 : 0;
                $limitations = array_unique(array_merge($limitations, $draftResult['limitations']));
                $draftDistribution[$draftResult['final_level']] = ($draftDistribution[$draftResult['final_level']] ?? 0) + 1;
                foreach (['P07','P08','P09'] as $code) {
                    $p = $draftResult['parameters'][$code];
                    $level = $p['level'] ?? 'N/A';
                    $distributions[$code][$level] = ($distributions[$code][$level] ?? 0) + 1;
                    if ($p['absolute_deviation'] !== null) {
                        $deviations[$code][] = $p['absolute_deviation'];
                    } else {
                        $excluded[$code][$p['reason_code']] = ($excluded[$code][$p['reason_code']] ?? 0) + 1;
                    }
                }
                if ($kind === 'SIMULATION') {
                    $baseResult = $baseline ? VesselRiskEvaluatorV2::evaluate($baseline['payload'], $bundle) : null;
                    if ($baseResult !== null) {
                        $compared++;
                        $changed += $baseResult['final_level'] !== $draftResult['final_level'] ? 1 : 0;
                        $baselineDistribution[$baseResult['final_level']] = ($baselineDistribution[$baseResult['final_level']] ?? 0) + 1;
                        $key = $baseResult['final_level'] . ' -> ' . $draftResult['final_level'];
                        $transitions[$key] = ($transitions[$key] ?? 0) + 1;
                    }
                    $compact = static fn(array $r): array => [
                        'score'=>$r['overall_score'],'level'=>$r['final_level'],'coverage'=>$r['weighted_coverage'],
                        'available'=>$r['available_parameters'],'na'=>$r['na_parameters'],
                        'parameter_levels'=>array_map(static fn(array $p): string => $p['level'] ?? 'N/A', $r['parameters']),
                        'override_reasons'=>array_column($r['override_reasons'],'code'),'provisional'=>$r['provisional'],
                        'reason_codes'=>array_filter(array_column($r['parameters'], 'reason_code', 'code')),
                    ];
                    $rows[] = ['vessel_id'=>(int)$vessel,'draft'=>$compact($draftResult),
                        'baseline'=>$baseResult ? $compact($baseResult) : 'NO_PUBLISHED_CONFIGURATION',
                        'input_sha256'=>$hashes[$vessel]];
                }
            }
            $total = count($vessels);
            $manifest = ['reference_at'=>$time->format(DATE_ATOM),'mode'=>$mode,'vessel_input_sha256'=>$hashes,
                'sample_policy'=>'ONE_LATEST_SAMPLE_PER_VESSEL','operational_validation'=>$mode === 'STRICT_PIT',
                'configuration_snapshots'=>['draft'=>$draft,'baseline'=>$baseline],
                'frozen_inputs'=>$this->storeInputs($frozenInputLines)];
            $summary = ['kind'=>$kind,'mode'=>$mode,'reference_at'=>$time->format(DATE_ATOM),
                'candidate_vessels'=>$total,'candidate_samples'=>$total,'limitations'=>array_values($limitations),
                'operational_eligible_vessels'=>$operationalEligible,'parameters'=>[]];
            foreach (['P07','P08','P09'] as $code) {
                $p = $draft['payload']['parameters'][$code];
                $count = count($deviations[$code]);
                $distribution = [];
                foreach (['LOW','MEDIUM','HIGH','N/A'] as $level) {
                    $n = $distributions[$code][$level] ?? 0;
                    $distribution[$level] = ['count'=>$n,'percent_all'=>$total ? 100*$n/$total : null,
                        'percent_eligible'=>$level !== 'N/A' && $count ? 100*$n/$count : null];
                }
                $summary['parameters'][$code] = ['lower_percentile'=>(float)$p['percentile_lower'],
                    'upper_percentile'=>(float)$p['percentile_upper'],
                    'lower_threshold'=>self::quantile($deviations[$code],(float)$p['percentile_lower']),
                    'upper_threshold'=>self::quantile($deviations[$code],(float)$p['percentile_upper']),
                    'vessels'=>$count,'samples'=>$count,'excluded_primary_reasons'=>$excluded[$code] ?? [],
                    'distribution'=>$distribution,'thresholds_automatically_applied'=>false];
            }
            if ($kind === 'SIMULATION') {
                $withPercentages = static function (array $counts) use ($total): array {
                    $distribution = [];
                    foreach (['LOW','MEDIUM','HIGH','INSUFFICIENT_DATA'] as $level) {
                        $n = $counts[$level] ?? 0;
                        $distribution[$level] = ['count'=>$n,'percent'=>$total ? 100*$n/$total : null];
                    }
                    return $distribution;
                };
                $summary += ['baseline_version_id'=>$baseline['id'] ?? null,
                    'baseline_status'=>$baseline ? 'PUBLISHED_AT_REFERENCE' : 'NO_PUBLISHED_CONFIGURATION',
                    'draft_distribution'=>$withPercentages($draftDistribution),
                    'baseline_distribution'=>$baseline ? $withPercentages($baselineDistribution) : null,
                    'compared_samples'=>$compared,'changed_levels'=>$changed,
                    'changed_percent'=>$compared ? 100*$changed/$compared : null,'transitions'=>$transitions];
            }
            $insert = $this->database->prepare("INSERT INTO vessel_risk_preview_runs
                (run_kind,draft_version_id,draft_revision,draft_hash,baseline_version_id,mode,status,requested_by,requested_at,completed_at,
                 input_manifest_json,input_manifest_hash,result_summary_json,detail_manifest_json)
                VALUES (?,?,?,?,?,?,'COMPLETED',?,?,UTC_TIMESTAMP(6),?,?,?,?)");
            $inputJson = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            $insert->execute([$kind,$id,$draft['revision'],$draft['hash'],$baseline['id'] ?? null,$mode,$actorId,$requestedAt,
                $inputJson,hash('sha256',$inputJson),json_encode($summary,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                json_encode($rows,JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
            $runId = (int) $this->database->lastInsertId();
            $audit = $this->database->prepare("INSERT INTO audit_logs(user_id,username,role,action,target_table,record_id,description)
                VALUES (?,?,'superuser','VR_PREVIEW_CREATED','vessel_risk_preview_runs',?,?)");
            $audit->execute([$actorId <= 2147483647 ? $actorId : null,$actor['username'],$runId,$reason]);
            $auditId = (int) $this->database->lastInsertId();
            $detail = $this->database->prepare('INSERT INTO vessel_risk_config_audit_details
                (audit_log_id,config_version_id,actor_id,field_path,old_json,new_json,change_reason,before_hash,after_hash)
                VALUES (?,?,?, ?,NULL,?,?,?,?)');
            $detail->execute([$auditId,$id,$actorId,'preview_run',$runId,$reason,$draft['hash'],$draft['hash']]);
            $this->database->commit();
            return ['id'=>$runId,'result'=>$summary];
        } catch (Throwable $e) {
            if ($this->database->inTransaction()) {
                try {
                    $this->database->rollBack();
                } catch (PDOException $rollbackError) {
                    error_log('Preview rollback failed: ' . $rollbackError);
                }
            }
            if ($contextReady) {
                error_log('Vessel Risk preview execution failed: ' . $e);
                $runId = $this->recordFailure($kind,$draft,$actor,$mode,$time->format(DATE_ATOM),$reason,$requestedAt);
                throw new VesselRiskPreviewFailure($runId,$e);
            }
            throw $e;
        }
    }

    private function recordFailure(string $kind,array $draft,array $actor,string $mode,string $referenceAt,string $reason,string $requestedAt): int
    {
        $manifest=json_encode(['reference_at'=>$referenceAt,'mode'=>$mode,'configuration_snapshot'=>$draft,
            'inputs_complete'=>false],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $summary=json_encode(['kind'=>$kind,'mode'=>$mode,'reference_at'=>$referenceAt,
            'status'=>'FAILED','failure_code'=>'PREVIEW_EXECUTION_FAILED','parameters'=>[],
            'limitations'=>['INCOMPLETE_INPUTS_NOT_REPLAYABLE']],JSON_THROW_ON_ERROR);
        $this->database->beginTransaction();
        try {
            $statement=$this->database->prepare("INSERT INTO vessel_risk_preview_runs
                (run_kind,draft_version_id,draft_revision,draft_hash,mode,status,requested_by,requested_at,completed_at,
                 input_manifest_json,input_manifest_hash,result_summary_json,detail_manifest_json,failure_code)
                VALUES (?,?,?,?,?,'FAILED',?,?,UTC_TIMESTAMP(6),?,?,?,'[]','PREVIEW_EXECUTION_FAILED')");
            $statement->execute([$kind,$draft['id'],$draft['revision'],$draft['hash'],$mode,$actor['id'],$requestedAt,
                $manifest,hash('sha256',$manifest),$summary]);
            $id=(int)$this->database->lastInsertId();
            $audit=$this->database->prepare("INSERT INTO audit_logs(user_id,username,role,action,target_table,record_id,description)
                VALUES (?,?,'superuser','VR_PREVIEW_FAILED','vessel_risk_preview_runs',?,?)");
            $audit->execute([(int)$actor['id']<=2147483647?$actor['id']:null,$actor['username'],$id,$reason]);
            $auditId=(int)$this->database->lastInsertId();
            $detail=$this->database->prepare("INSERT INTO vessel_risk_config_audit_details
                (audit_log_id,config_version_id,actor_id,field_path,old_json,new_json,change_reason,before_hash,after_hash)
                VALUES (?,?,?,'preview_failure',NULL,?,?,?,?)");
            $detail->execute([$auditId,$draft['id'],$actor['id'],json_encode(['run_id'=>$id,'status'=>'FAILED'],JSON_THROW_ON_ERROR),
                $reason,$draft['hash'],$draft['hash']]);
            $this->database->commit();
            return $id;
        } catch (Throwable $failureAuditError) {
            if ($this->database->inTransaction()) $this->database->rollBack();
            error_log('Unable to persist Vessel Risk preview failure: ' . $failureAuditError);
            throw $failureAuditError;
        }
    }

    public function getRun(int $id): array
    {
        $query = $this->database->prepare('SELECT * FROM vessel_risk_preview_runs WHERE id=?');
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new OutOfBoundsException('Preview run not found.');
        }
        $row['draft_id'] = (int) $row['draft_version_id'];
        $row['result'] = json_decode($row['result_summary_json'], true, 512, JSON_THROW_ON_ERROR);
        $row['rows'] = json_decode($row['detail_manifest_json'], true, 512, JSON_THROW_ON_ERROR);
        $row['input_manifest'] = json_decode($row['input_manifest_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!hash_equals($row['input_manifest_hash'], hash('sha256', $row['input_manifest_json']))) {
            throw new RuntimeException('Preview input manifest hash mismatch.');
        }
        $file = $row['input_manifest']['frozen_inputs'] ?? [];
        if ($row['status'] === 'FAILED') {
            if (($row['input_manifest']['inputs_complete'] ?? null) !== false) {
                throw new RuntimeException('Invalid failed preview manifest.');
            }
        } elseif (is_string($file) && ($row['input_manifest']['frozen_inputs_encoding'] ?? '') === 'GZIP_BASE64_NDJSON') {
            $compressed = base64_decode($file,true);
            if ($compressed === false || gzdecode($compressed) === false) {
                throw new RuntimeException('Invalid inline frozen preview inputs.');
            }
        } else {
            if (!is_array($file) || !is_string($file['filename'] ?? null)
                || !preg_match('/\A[a-f0-9]{64}\.ndjson\.gz\z/', $file['filename'])
                || !is_string($file['sha256'] ?? null)
                || !hash_equals($file['sha256'], substr($file['filename'], 0, 64))
                || ($file['encoding'] ?? null) !== 'GZIP_NDJSON' || !is_int($file['bytes'] ?? null)) {
                throw new RuntimeException('Invalid frozen preview input manifest.');
            }
            $bytes = @file_get_contents($this->inputDirectory . DIRECTORY_SEPARATOR . $file['filename']);
            if ($bytes === false || strlen($bytes) !== $file['bytes']
                || !hash_equals($file['sha256'], hash('sha256', $bytes))) {
                throw new RuntimeException('Frozen preview inputs missing or damaged.');
            }
            $lines = @gzdecode($bytes);
            if ($lines === false) {
                throw new RuntimeException('Frozen preview inputs have invalid gzip encoding.');
            }
            if ($lines !== '') {
                foreach (explode("\n", $lines) as $line) {
                    try {
                        $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                    } catch (JsonException $e) {
                        throw new RuntimeException('Frozen preview inputs contain invalid NDJSON.', 0, $e);
                    }
                    if (!is_array($input)) {
                        throw new RuntimeException('Frozen preview inputs contain invalid NDJSON.');
                    }
                }
            }
        }
        unset($row['result_summary_json'],$row['detail_manifest_json'],$row['input_manifest_json']);
        return $row;
    }

    public function applyThresholds(int $runId, int $id, int $revision, int $actorId, string $reason): void
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A change reason is required.');
        }
        $run = $this->getRun($runId);
        $service = new VesselRiskConfigurationService($this->database);
        $draft = $service->getVersion($id);
        if ($run['run_kind'] !== 'PERCENTILE' || $run['status'] !== 'COMPLETED' || $run['draft_id'] !== $id
            || $draft['revision'] !== $revision || (int)$run['draft_revision'] !== $revision
            || !hash_equals($draft['hash'],$run['draft_hash'])) {
            throw new DomainException('Preview is stale or does not belong to this Draft.');
        }
        $applied = [];
        foreach ($run['result']['parameters'] as $code => $computed) {
            if ($computed['lower_threshold'] === null || $computed['upper_threshold'] === null) {
                continue;
            }
            if ($computed['lower_threshold'] >= $computed['upper_threshold']) {
                throw new DomainException('Collapsed percentile cutpoints cannot be applied.');
            }
            $draft['payload']['parameters'][$code]['abs_lower'] = round($computed['lower_threshold'],8);
            $draft['payload']['parameters'][$code]['abs_upper'] = round($computed['upper_threshold'],8);
            $applied[] = $code;
        }
        if ($applied === []) {
            throw new DomainException('No eligible percentile thresholds to apply.');
        }
        $service->saveDraft($id,$revision,$draft['payload'],$actorId,
            $reason . ' [preview_run=' . $runId . '; mode=' . $run['mode'] . '; applied=' . implode(',',$applied) . ']', true);
    }
}
