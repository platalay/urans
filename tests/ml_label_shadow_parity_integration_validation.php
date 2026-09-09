<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

class ShadowFeatureBuilder extends NotificationFeatureBuilder { public function build(int $id, array $codes): array { $features = array_fill_keys($codes, 1); if (isset($features['activity_type'])) { $features['activity_type'] = 'LANDING'; } return ['assessment_datetime' => '2026-09-01 12:00:00', 'features' => $features, 'metadata' => ['warnings' => []]]; } }
class ShadowLabelBuilder extends RuleBasedRiskLabelBuilder {
    public function __construct(PDO $db, private array $row) { parent::__construct($db); }
    public function build(int $id, ?array $rules = null, ?string $missing = null, ?string $ambiguous = null): array { return $this->row; }
}
class ShadowResolver extends MLLabelDefinitionResolver {
    public int $calls = 0; public bool $fail = false;
    public function resolve(string $ref): array { $this->calls++; if ($this->fail) { throw new RuntimeException('RESOLVER_FAILURE'); } return parent::resolve($ref); }
}
class ShadowEvaluator extends MLLabelDefinitionEvaluator {
    public int $calls = 0; public bool $fail = false; public bool $mismatch = false;
    public function evaluate(array $definition, array $input): array { $this->calls++; if ($this->fail) { throw new RuntimeException('EVALUATOR_FAILURE'); } $result = parent::evaluate($definition, $input); if ($this->mismatch) { $result['matched_rule'] = 'TEST_MISMATCH'; } return $result; }
}
class ArtifactFailService extends MLDatasetPackageService { protected function writeShadowParityDayArtifact(string $run, string $day, array $rows): void { throw new RuntimeException('ARTIFACT_FAILURE'); } }
function result(array &$all, string $name, bool $pass): void { $all[$name] = ['pass' => $pass]; }
function currentLabel(): array {
    $evaluated = (new MLLabelDefinitionEvaluator())->evaluate((new MLLabelDefinitionResolver())->resolve('LD-RISK-001:v1.0'), ['weight_row_count' => 1, 'excess_percent' => 8]);
    return array_merge($evaluated, ['label_code' => 'RISK_LEVEL', 'label_source_value' => 8, 'label_source_field' => 'event_outcome_score', 'label_source_table' => 'test', 'label_source_service' => 'test', 'raw_label_source_value' => 8, 'normalized_source_value' => 8, 'source_value_type' => 'numeric', 'source_bucket' => 'CONTROL_WEIGHT', 'thresholds' => [], 'unit_hint' => 'percent', 'label_source_found' => true]);
}
function newRun(MLDatasetPackageService $service, bool $on, string $from, string $to): array {
    $created = $service->createRun(['dataset_source' => 'notification_records', 'date_from' => $from, 'date_to' => $to, 'country_ids' => [], 'activity_types' => [], 'selected_feature_codes' => ['dqf_high_count'], 'minimum_completeness' => 0, 'missing_policy' => 'KEEP_NULL', 'shadow_parity_enabled' => $on, 'shadow_definition_ref' => 'LD-RISK-001:v1.0'], 0);
    $run = $created['summary']['dataset_run_id'];
    return [$run, json_decode(file_get_contents(ROOT_PATH . '/storage/ml/datasets/' . $run . '/manifest.json.part'), true)];
}
function execute(MLDatasetPackageService $service, string $run, array $manifest, string $day, int $id): array {
    $manifest['current_processing_date'] = $day;
    $method = new ReflectionMethod(MLDatasetPackageService::class, 'processDayRows'); $method->setAccessible(true);
    return $method->invoke($service, ROOT_PATH . '/storage/ml/tmp/' . $run . '/' . $day . '.csv.part', [$id], $manifest);
}
function service(PDO $db, array $label, ShadowResolver $resolver, ShadowEvaluator $evaluator, bool $artifactFailure = false): MLDatasetPackageService {
    $class = $artifactFailure ? ArtifactFailService::class : MLDatasetPackageService::class;
    return new $class($db, new ShadowFeatureBuilder($db), new ShadowLabelBuilder($db, $label), $resolver, $evaluator);
}

$db = Database::connect(); $label = currentLabel(); $results = [];
$offR = new ShadowResolver(); $offE = new ShadowEvaluator(); $off = service($db, $label, $offR, $offE); [$offRun, $offManifest] = newRun($off, false, '2026-09-01', '2026-09-01'); $offSummary = execute($off, $offRun, $offManifest, '2026-09-01', 1);
result($results, 'off_no_invocation_and_legacy_output', $offR->calls === 0 && $offE->calls === 0 && $offSummary['rows_built'] === 1 && $offSummary['shadow_match_count'] === 0 && !isset($offSummary['shadow_parity_status']));

$matchR = new ShadowResolver(); $matchE = new ShadowEvaluator(); $match = service($db, $label, $matchR, $matchE); [$matchRun, $matchManifest] = newRun($match, true, '2026-09-02', '2026-09-03'); $matchOne = execute($match, $matchRun, $matchManifest, '2026-09-02', 2); $matchTwo = execute($match, $matchRun, $matchManifest, '2026-09-03', 3);
result($results, 'on_actual_match_and_current_unchanged', $matchE->calls === 2 && $matchOne['shadow_match_count'] === 1 && $matchOne['shadow_parity_status'] === 'MATCH' && $label['label_value'] === 'MEDIUM');
$merge = new ReflectionMethod(MLDatasetPackageService::class, 'mergeDailyShadowParityArtifacts'); $merge->setAccessible(true); $merge->invoke($match, $matchRun, $matchManifest); $rows = file(ROOT_PATH . '/storage/ml/datasets/' . $matchRun . '/label_shadow_parity.csv', FILE_IGNORE_NEW_LINES);
result($results, 'multi_day_artifact_preservation', $matchTwo['shadow_match_count'] === 1 && count($rows) === 3 && str_contains($rows[1], ',2,') && str_contains($rows[2], ',3,'));

$misE = new ShadowEvaluator(); $misE->mismatch = true; $mis = service($db, $label, new ShadowResolver(), $misE); [$run, $manifest] = newRun($mis, true, '2026-09-04', '2026-09-04'); $summary = execute($mis, $run, $manifest, '2026-09-04', 4);
result($results, 'actual_mismatch_does_not_mutate_current', $summary['shadow_mismatch_count'] === 1 && $summary['shadow_parity_status'] === 'MISMATCH' && $label['matched_rule'] !== 'TEST_MISMATCH');

$failR = new ShadowResolver(); $failR->fail = true; $resolverFailure = service($db, $label, $failR, new ShadowEvaluator()); [$run, $manifest] = newRun($resolverFailure, true, '2026-09-05', '2026-09-05'); $summary = execute($resolverFailure, $run, $manifest, '2026-09-05', 5);
result($results, 'resolver_failure_does_not_fail_or_mutate', $summary['rows_built'] === 1 && $summary['shadow_error_count'] === 1 && $label['label_value'] === 'MEDIUM');

$failE = new ShadowEvaluator(); $failE->fail = true; $evaluatorFailure = service($db, $label, new ShadowResolver(), $failE); [$run, $manifest] = newRun($evaluatorFailure, true, '2026-09-06', '2026-09-06'); $summary = execute($evaluatorFailure, $run, $manifest, '2026-09-06', 6);
result($results, 'evaluator_failure_does_not_fail_or_mutate', $summary['rows_built'] === 1 && $summary['shadow_error_count'] === 1 && $label['label_value'] === 'MEDIUM');

$artifactFailure = service($db, $label, new ShadowResolver(), new ShadowEvaluator(), true); [$run, $manifest] = newRun($artifactFailure, true, '2026-09-07', '2026-09-07'); $summary = execute($artifactFailure, $run, $manifest, '2026-09-07', 7);
result($results, 'artifact_failure_does_not_fail_or_mutate', $summary['rows_built'] === 1 && $summary['shadow_error_count'] === 1 && $summary['shadow_parity_status'] === 'SHADOW_ERROR' && $label['label_value'] === 'MEDIUM');

$pass = !in_array(false, array_column($results, 'pass'), true); echo json_encode(['overall_pass' => $pass, 'results' => $results], JSON_PRETTY_PRINT) . PHP_EOL; exit($pass ? 0 : 1);
