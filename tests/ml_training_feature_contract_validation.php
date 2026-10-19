<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function contract_result(array &$results, string $name, bool $pass, array $context = []): void
{
    $results[$name] = ['pass' => $pass, 'context' => $context];
}

function latest_ready_model_run(PDO $database, string $algorithm): ?array
{
    $statement = $database->prepare('SELECT model_run_id, algorithm, artifact_path FROM ml_model_runs WHERE algorithm = :algorithm AND status IN ("READY", "READY_WITH_WARNING") ORDER BY created_at DESC, id DESC LIMIT 1');
    $statement->execute([':algorithm' => $algorithm]);
    $row = $statement->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

function model_metadata(array $run): array
{
    $path = rtrim((string)$run['artifact_path'], "\\/") . DIRECTORY_SEPARATOR . 'model_metadata.json';
    $decoded = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
    return is_array($decoded) ? $decoded : [];
}

function find_historical_52_feature_run(PDO $database, array $latestRunIds): ?string
{
    $rows = $database->query('SELECT model_run_id, artifact_path FROM ml_model_runs WHERE status IN ("READY", "READY_WITH_WARNING") ORDER BY created_at DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($rows as $row) {
        $runId = (string)($row['model_run_id'] ?? '');
        if ($runId === '' || in_array($runId, $latestRunIds, true)) {
            continue;
        }
        $metadata = model_metadata($row);
        $trained = is_array($metadata['trained_feature_list'] ?? null) ? $metadata['trained_feature_list'] : [];
        if (in_array('completeness_percent', $trained, true) && count($trained) === 52) {
            return $runId;
        }
    }

    return null;
}

$database = Database::connect();
$builder = new NotificationFeatureBuilder($database);
$canonical = array_values(array_diff($builder->supportedFeatureCodes(), $builder->labelLeakageFeatureCodes()));
$leakage = $builder->labelLeakageFeatureCodes();
$dtRun = latest_ready_model_run($database, 'DecisionTreeClassifier');
$rfRun = latest_ready_model_run($database, 'RandomForestClassifier');
$dtMetadata = $dtRun ? model_metadata($dtRun) : [];
$rfMetadata = $rfRun ? model_metadata($rfRun) : [];
$dtFeatures = is_array($dtMetadata['trained_feature_list'] ?? null) ? $dtMetadata['trained_feature_list'] : [];
$rfFeatures = is_array($rfMetadata['trained_feature_list'] ?? null) ? $rfMetadata['trained_feature_list'] : [];
$results = [];

contract_result($results, 'A_canonical_predictive_feature_count_is_51', count($canonical) === 51, ['count' => count($canonical)]);
contract_result($results, 'B_dt_actual_trained_features_is_51', count($dtFeatures) === 51, ['model_run_id' => $dtRun['model_run_id'] ?? null, 'count' => count($dtFeatures)]);
contract_result($results, 'C_rf_actual_trained_features_is_51', count($rfFeatures) === 51, ['model_run_id' => $rfRun['model_run_id'] ?? null, 'count' => count($rfFeatures)]);
contract_result($results, 'D_dt_feature_order_matches_canonical_contract', $dtFeatures === $canonical, ['extra' => array_values(array_diff($dtFeatures, $canonical)), 'missing' => array_values(array_diff($canonical, $dtFeatures))]);
contract_result($results, 'E_rf_feature_order_matches_canonical_contract', $rfFeatures === $canonical, ['extra' => array_values(array_diff($rfFeatures, $canonical)), 'missing' => array_values(array_diff($canonical, $rfFeatures))]);
contract_result($results, 'F_completeness_percent_absent_from_trained_feature_lists', !in_array('completeness_percent', $dtFeatures, true) && !in_array('completeness_percent', $rfFeatures, true));
contract_result($results, 'G_no_canonical_feature_missing', empty(array_diff($canonical, $dtFeatures)) && empty(array_diff($canonical, $rfFeatures)));
contract_result($results, 'H_leakage_unsafe_features_still_excluded', empty(array_intersect($dtFeatures, $leakage)) && empty(array_intersect($rfFeatures, $leakage)), ['leakage' => $leakage]);

$service = new DecisionTreeTrainingService($database);
$historicalRunId = find_historical_52_feature_run($database, array_filter([$dtRun['model_run_id'] ?? '', $rfRun['model_run_id'] ?? '']));
$historicalReadable = false;
if ($historicalRunId !== null) {
    try {
        $bundle = $service->getModelResultBundle($historicalRunId, 0);
        $historicalReadable = ($bundle['summary']['model_run_id'] ?? null) === $historicalRunId;
    } catch (Throwable $exception) {
        $historicalReadable = false;
    }
}
contract_result($results, 'I_historical_52_feature_artifact_remains_readable', $historicalReadable, ['historical_model_run_id' => $historicalRunId]);

$source = file_get_contents(ROOT_PATH . '/private/classes/DecisionTreeTrainingService.php');
contract_result($results, 'J_prediction_contract_uses_trained_features_without_completeness_for_new_models', strpos($source, "'metadata_fields' => ['notification_id', 'vessel_master_id', 'assessment_datetime', 'completeness_percent']") !== false && !in_array('completeness_percent', $dtFeatures, true) && !in_array('completeness_percent', $rfFeatures, true));

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode([
    'overall_pass' => $overallPass,
    'latest_dt_run_id' => $dtRun['model_run_id'] ?? null,
    'latest_rf_run_id' => $rfRun['model_run_id'] ?? null,
    'results' => $results,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit($overallPass ? 0 : 1);