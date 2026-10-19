<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function importance_result(array &$results, string $name, bool $pass, array $context = []): void
{
    $results[$name] = ['pass' => $pass, 'context' => $context];
}

function run_python_importance_contract(): array
{
    $code = <<<'PY'
import importlib.util, json, pathlib
root = pathlib.Path(r'''ROOT_PLACEHOLDER''')
def load(name, rel):
    spec = importlib.util.spec_from_file_location(name, root / rel)
    mod = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(mod)
    return mod
dt = load('dt_training_contract', 'private/python/decision_tree_training.py')
rf = load('rf_training_contract', 'private/python/random_forest_training.py')
features = ['activity_type', 'notification_month', 'zero_signal']
metadata = [
    {'code': 'activity_type', 'display_name': 'Activity Type', 'group': 'notification'},
    {'code': 'notification_month', 'display_name': 'Notification Month', 'group': 'notification'},
    {'code': 'zero_signal', 'display_name': 'Zero Signal', 'group': 'test'},
]
dt_warnings = []
rf_warnings = []
dt_rows = dt.build_feature_importance_rows(features, ['cat__activity_type_TRANSSHIPMENT', 'cat__activity_type_LANDING', 'num__notification_month', 'num__zero_signal'], [0.25, 0.15, 0.60, 0.0], ['notification_month', 'zero_signal'], ['activity_type'], metadata, dt_warnings)
rf_rows = rf.build_feature_importance_rows(features, ['cat__activity_type_TRANSSHIPMENT', 'cat__activity_type_LANDING', 'num__notification_month', 'num__zero_signal'], [0.40, 0.20, 0.40, 0.0], ['notification_month', 'zero_signal'], ['activity_type'], metadata, rf_warnings)
mismatch_warnings = []
dt.build_feature_importance_rows(features, ['num__notification_month', 'num__zero_signal'], [1.0], ['notification_month', 'zero_signal'], [], metadata, mismatch_warnings)
print(json.dumps({
    'dt_rows': dt_rows,
    'rf_rows': rf_rows,
    'dt_warnings': dt_warnings,
    'rf_warnings': rf_warnings,
    'mismatch_warnings': mismatch_warnings,
}, sort_keys=True))
PY;
    $code = str_replace('ROOT_PLACEHOLDER', str_replace('\\', '/', ROOT_PATH), $code);
    $scriptPath = tempnam(sys_get_temp_dir(), 'urans_feature_importance_');
    if ($scriptPath === false || file_put_contents($scriptPath, $code) === false) {
        return ['error' => 'PYTHON_CONTRACT_SCRIPT_CREATE_FAILED'];
    }

    $command = 'python ' . escapeshellarg($scriptPath);
    $output = [];
    $exitCode = 0;
    exec($command . ' 2>&1', $output, $exitCode);
    @unlink($scriptPath);
    if ($exitCode !== 0 || empty($output)) {
        return ['error' => 'PYTHON_CONTRACT_FAILED', 'exit_code' => $exitCode, 'output' => $output];
    }

    $decoded = json_decode(implode("\n", $output), true);
    return is_array($decoded) ? $decoded : ['error' => 'PYTHON_CONTRACT_JSON_INVALID', 'output' => $output];
}

$results = [];
$contract = run_python_importance_contract();
$dtRows = $contract['dt_rows'] ?? [];
$rfRows = $contract['rf_rows'] ?? [];
$dtByCode = [];
$rfByCode = [];
foreach ($dtRows as $row) {
    $dtByCode[$row['feature_code']] = $row;
}
foreach ($rfRows as $row) {
    $rfByCode[$row['feature_code']] = $row;
}

importance_result($results, 'A_dt_importance_length_matches_feature_count', count($dtRows) === 3, ['rows' => $dtRows]);
importance_result($results, 'B_rf_importance_length_matches_feature_count', count($rfRows) === 3, ['rows' => $rfRows]);
importance_result($results, 'C_mapping_uses_training_feature_order', ($dtByCode['activity_type']['training_feature_order'] ?? null) === 1 && ($dtByCode['notification_month']['training_feature_order'] ?? null) === 2 && ($dtByCode['zero_signal']['training_feature_order'] ?? null) === 3, ['rows' => $dtRows]);
importance_result($results, 'D_values_are_non_negative', array_reduce(array_merge($dtRows, $rfRows), static fn(bool $ok, array $row): bool => $ok && (float)$row['raw_importance'] >= 0 && (float)$row['normalized_percent'] >= 0, true));
importance_result($results, 'E_normalized_importance_sum_is_approximately_100_when_nonzero', abs(array_sum(array_column($dtRows, 'normalized_percent')) - 100.0) < 0.0001 && abs(array_sum(array_column($rfRows, 'normalized_percent')) - 100.0) < 0.0001);
importance_result($results, 'F_rank_is_deterministic_by_importance_then_training_order', array_column($dtRows, 'feature_code') === ['notification_month', 'activity_type', 'zero_signal'] && array_column($rfRows, 'feature_code') === ['activity_type', 'notification_month', 'zero_signal'], ['dt' => $dtRows, 'rf' => $rfRows]);
importance_result($results, 'G_dt_rf_stored_independently', ($dtByCode['activity_type']['normalized_percent'] ?? null) !== ($rfByCode['activity_type']['normalized_percent'] ?? null), ['dt' => $dtByCode['activity_type'] ?? null, 'rf' => $rfByCode['activity_type'] ?? null]);
importance_result($results, 'H_zero_importance_features_preserved_in_full_list', isset($dtByCode['zero_signal'], $rfByCode['zero_signal']) && (float)$dtByCode['zero_signal']['raw_importance'] === 0.0 && (float)$rfByCode['zero_signal']['raw_importance'] === 0.0);
importance_result($results, 'I_length_mismatch_warns_clearly', !empty($contract['mismatch_warnings']) && str_starts_with((string)$contract['mismatch_warnings'][0], 'FEATURE_IMPORTANCE_LENGTH_MISMATCH'), ['warnings' => $contract['mismatch_warnings'] ?? []]);

$service = new DecisionTreeTrainingService(Database::connect());
$leakageMethod = new ReflectionMethod(DecisionTreeTrainingService::class, 'featureImportanceLeakageWarnings');
$leakageMethod->setAccessible(true);
$leakageWarnings = $leakageMethod->invoke($service, ['trained_feature_list' => ['activity_type', 'excess_percent']]);
importance_result($results, 'J_leakage_warning_works', $leakageWarnings === ['LEAKAGE_UNSAFE_FEATURE_IN_TRAINED_LIST:excess_percent'], ['warnings' => $leakageWarnings]);

$normalizeMethod = new ReflectionMethod(DecisionTreeTrainingService::class, 'normalizeFeatureImportanceRows');
$normalizeMethod->setAccessible(true);
$historicalRows = $normalizeMethod->invoke($service, [], ['trained_feature_list' => ['activity_type']]);
importance_result($results, 'K_historical_model_without_importance_does_not_fatal', $historicalRows === [], ['rows' => $historicalRows]);

$dtSource = file_get_contents(ROOT_PATH . '/private/python/decision_tree_training.py');
$rfSource = file_get_contents(ROOT_PATH . '/private/python/random_forest_training.py');
$serviceSource = file_get_contents(ROOT_PATH . '/private/classes/DecisionTreeTrainingService.php');
$uiSource = file_get_contents(ROOT_PATH . '/public/admin/models/train.php');
importance_result($results, 'L_trainers_persist_expected_artifact_schema', strpos($dtSource, 'feature_importance_encoded.json') !== false && strpos($rfSource, 'feature_importance_encoded.json') !== false && strpos($dtSource, 'feature_importance_count') !== false && strpos($rfSource, 'feature_importance_count') !== false);
importance_result($results, 'M_bundle_and_ui_expose_feature_importance', strpos($serviceSource, 'feature_importance_leakage_warnings') !== false && strpos($uiSource, 'Feature Importance') !== false && strpos($uiSource, 'View all ') !== false && strpos($uiSource, 'Feature Importance Comparison') !== false);
importance_result($results, 'N_interpretation_text_is_bilingual', strpos($uiSource, 'Feature Importance shows how much the model used each feature when making splits') !== false && strpos($uiSource, 'Feature Importance แสดงว่าโมเดลพึ่งพาตัวแปรนั้นมากน้อยเพียงใดในการแบ่งข้อมูล') !== false);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL;
exit($overallPass ? 0 : 1);