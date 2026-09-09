<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

class FailingProvenanceResolver extends MLLabelDefinitionResolver
{
    public function resolve(string $definitionReference): array
    {
        throw new RuntimeException('TEST_PROVENANCE_RESOLVER_FAILURE');
    }
}

function provenance_result(array &$results, string $name, bool $pass): void
{
    $results[$name] = ['pass' => $pass];
}

function provenance_criteria(): array
{
    return [
        'dataset_source' => 'notification_records',
        'date_from' => '2026-01-01',
        'date_to' => '2026-01-01',
        'country_ids' => [1, 2],
        'activity_types' => ['TRANSSHIPMENT', 'LANDING'],
        'selected_feature_codes' => ['activity_type'],
        'minimum_completeness' => 0,
        'missing_policy' => 'KEEP_NULL',
        'preview_limit' => 1,
    ];
}

function findHistoricalManifestWithoutProvenance(): ?string
{
    foreach (glob(ROOT_PATH . '/storage/ml/datasets/DS-*/manifest.json') as $path) {
        $manifest = json_decode((string)file_get_contents($path), true);
        if (is_array($manifest) && !array_key_exists('label_definition_ref', $manifest)) {
            return $path;
        }
    }

    return null;
}

$database = Database::connect();
$results = [];
$labelDefinitions = require CONFIG_PATH . '/ml_label_definitions.php';
$ruleDefinitions = require CONFIG_PATH . '/ml_rule_definitions.php';
$resolver = new MLLabelDefinitionResolver($labelDefinitions, $ruleDefinitions);
$expectedSnapshot = $resolver->canonicalSerialize('LD-RISK-001:v1.0');
$expectedHash = $resolver->canonicalHash('LD-RISK-001:v1.0');
$expectedResolved = $resolver->resolve('LD-RISK-001:v1.0');
$historicalManifestPath = findHistoricalManifestWithoutProvenance();
$historicalBefore = $historicalManifestPath === null ? null : hash_file('sha256', $historicalManifestPath);

$service = new MLDatasetPackageService($database, null, null, $resolver);
$created = $service->createRun(provenance_criteria(), 0);
$runId = (string)$created['summary']['dataset_run_id'];
$runDir = ROOT_PATH . '/storage/ml/datasets/' . $runId;
$manifest = json_decode((string)file_get_contents($runDir . '/manifest.json.part'), true);
$labelMetadata = json_decode((string)file_get_contents($runDir . '/label.json.part'), true);
$storedSnapshot = (string)($manifest['label_definition_snapshot'] ?? '');
$storedResolved = json_decode($storedSnapshot, true);

provenance_result($results, 'A_new_run_persists_definition_reference', ($manifest['label_definition_ref'] ?? null) === 'LD-RISK-001:v1.0');
provenance_result($results, 'B_new_run_persists_definition_code_and_version', ($manifest['label_definition_code'] ?? null) === 'LD-RISK-001' && ($manifest['label_definition_version'] ?? null) === 'v1.0');
provenance_result($results, 'C_canonical_hash_comes_from_resolver', ($manifest['governance_definition_hash'] ?? null) === $expectedHash);
provenance_result($results, 'D_hash_algorithm_version_is_persisted', ($manifest['governance_definition_hash_algorithm_version'] ?? null) === 'v1');
provenance_result($results, 'E_snapshot_is_canonical_resolved_definition', $storedSnapshot === $expectedSnapshot);
provenance_result($results, 'F_rb006_parameters_and_percentage_points_are_persisted', ($storedResolved['ordered_rules'][1]['parameters'] ?? null) === ['high_threshold_percent' => 10, 'medium_threshold_percent' => 5, 'value_semantics' => 'percentage_points']);
provenance_result($results, 'G_base_and_rb006_order_is_preserved', array_map(static fn(array $rule): string => $rule['rule_code'] . ':' . $rule['rule_version'], $storedResolved['ordered_rules'] ?? []) === ['BASE:v1.0', 'RB-006:v1.0']);
provenance_result($results, 'H_legacy_hash_is_retained_with_legacy_semantics', isset($manifest['label_definition_hash']) && $manifest['label_definition_hash'] === ($labelMetadata['label_definition_hash'] ?? null) && $manifest['label_definition_hash'] !== $expectedHash);
provenance_result($results, 'I_label_json_matches_manifest_provenance', ($labelMetadata['label_definition_ref'] ?? null) === ($manifest['label_definition_ref'] ?? null) && ($labelMetadata['governance_definition_hash'] ?? null) === $expectedHash && ($labelMetadata['governance_definition_hash_algorithm_version'] ?? null) === 'v1' && ($labelMetadata['governance_definition_snapshot'] ?? null) === $storedSnapshot && ($labelMetadata['governance_resolved_rules'] ?? null) === $expectedResolved['ordered_rules']);
provenance_result($results, 'J_shadow_defaults_off_without_shadow_artifact', ($manifest['shadow_parity_enabled'] ?? true) === false && !is_file($runDir . '/label_shadow_parity.csv'));

$mutatedDefinitions = $labelDefinitions;
$mutatedDefinitions['LD-RISK-001:v1.0']['ordered_rules'] = array_reverse($mutatedDefinitions['LD-RISK-001:v1.0']['ordered_rules']);
$mutatedDefinitions['LD-RISK-001:v1.0']['source_policies']['missing_weight_policy'] = 'ASSIGN_LOW';
$readbackService = new MLDatasetPackageService($database, null, null, new MLLabelDefinitionResolver($mutatedDefinitions, $ruleDefinitions));
$readback = $readbackService->getRunStatus($runId)['summary'];
provenance_result($results, 'K_readback_uses_persisted_snapshot_not_live_config', ($readback['label_definition_snapshot'] ?? null) === $expectedSnapshot && ($readback['governance_definition_hash'] ?? null) === $expectedHash);

$historicalReadable = false;
if ($historicalManifestPath !== null) {
    $historicalRunId = basename(dirname($historicalManifestPath));
    $historicalReadable = ($readbackService->getRunStatus($historicalRunId)['summary']['dataset_run_id'] ?? null) === $historicalRunId;
}
provenance_result($results, 'L_historical_run_without_provenance_remains_readable', $historicalReadable);
provenance_result($results, 'M_historical_manifest_is_not_rewritten', $historicalManifestPath !== null && hash_file('sha256', $historicalManifestPath) === $historicalBefore);

$failedClosed = false;
try {
    (new MLDatasetPackageService($database, null, null, null, null, new FailingProvenanceResolver()))->createRun(provenance_criteria(), 0);
} catch (RuntimeException $exception) {
    $failedClosed = $exception->getMessage() === 'TEST_PROVENANCE_RESOLVER_FAILURE';
}
provenance_result($results, 'N_new_run_creation_fails_closed_without_provenance', $failedClosed);
provenance_result($results, 'O_canonical_serialization_is_deterministic', $resolver->canonicalSerialize('LD-RISK-001:v1.0') === $expectedSnapshot && $resolver->canonicalHash('LD-RISK-001:v1.0') === $expectedHash);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'run_id' => $runId, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($overallPass ? 0 : 1);
