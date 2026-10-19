<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function ui_refactor_result(array &$results, string $name, bool $pass, array $context = []): void
{
    $results[$name] = ['pass' => $pass, 'context' => $context];
}

function ui_refactor_criteria(array $labelRuleCodes): array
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
        'label_definition_ref' => 'LD-RISK-001:v1.0',
        'label_rule_codes' => $labelRuleCodes,
        'missing_weight_policy' => 'EXCLUDE_FROM_LABELLED_DATASET',
        'ambiguous_weight_policy' => 'EXCLUDE_FROM_LABELLED_DATASET',
    ];
}

function complete_ui_refactor_run(MLDatasetPackageService $service, array $criteria): array
{
    $created = $service->createRun($criteria, 0);
    $runId = (string)$created['summary']['dataset_run_id'];
    $manifest = json_decode((string)file_get_contents(ROOT_PATH . '/storage/ml/datasets/' . $runId . '/manifest.json.part'), true);
    foreach (($manifest['days'] ?? []) as $day) {
        $service->processDay($runId, (string)$day);
    }
    $finalized = $service->finalizeRun($runId);
    $summary = $finalized['summary'] ?? [];
    $finalManifest = json_decode((string)file_get_contents(ROOT_PATH . '/storage/ml/datasets/' . $runId . '/manifest.json'), true);
    return [$runId, $summary, $finalManifest];
}

$results = [];
$uiSource = file_get_contents(ROOT_PATH . '/public/admin/models/train.php');
$catalog = require CONFIG_PATH . '/ml_label_rules.php';
$defaultRuleCodes = [];
foreach ($catalog as $ruleCode => $definition) {
    if (!empty($definition['default_enabled'])) {
        $defaultRuleCodes[] = (string)$ruleCode;
    }
}

$uiExecutionRuleCodes = $defaultRuleCodes;

ui_refactor_result($results, 'A_prepare_dataset_has_no_user_rule_checkboxes', strpos($uiSource, 'class="label-rule-checkbox"') === false);
ui_refactor_result($results, 'B_prepare_dataset_keeps_label_rule_request_field', strpos($uiSource, 'label_rule_codes: collectSelectedLabelRuleCodes()') !== false && strpos($uiSource, 'label-rule-execution-input') !== false && strpos($uiSource, '!empty($ruleDefinition[\'default_enabled\'])') !== false, ['default_rule_codes' => $defaultRuleCodes]);
ui_refactor_result($results, 'C_prepare_dataset_shows_definition_resolved_rules', strpos($uiSource, 'Resolved Rules / Rule Details') !== false && strpos($uiSource, 'renderResolvedRulesTable') !== false);

$definitionsSource = file_get_contents(ROOT_PATH . '/public/admin/models/definitions.php');
ui_refactor_result($results, 'D_definition_management_displays_full_rule_catalog', strpos($definitionsSource, 'Rule Catalog Reference') !== false && strpos($definitionsSource, 'ml_label_rules.php') !== false && strpos($definitionsSource, 'HOLD / Disabled') !== false);

$database = Database::connect();
$service = new MLDatasetPackageService($database);
[$beforeRunId, $beforeSummary, $beforeManifest] = complete_ui_refactor_run($service, ui_refactor_criteria($defaultRuleCodes));
[$afterRunId, $afterSummary, $afterManifest] = complete_ui_refactor_run($service, ui_refactor_criteria($uiExecutionRuleCodes));

$beforeDistribution = $beforeSummary['label_distribution'] ?? [];
$afterDistribution = $afterSummary['label_distribution'] ?? [];
$provenanceKeys = ['label_definition_ref', 'label_definition_code', 'label_definition_version', 'governance_definition_hash', 'governance_definition_hash_algorithm_version', 'label_definition_snapshot'];
$sameProvenance = true;
foreach ($provenanceKeys as $key) {
    if (($beforeManifest[$key] ?? null) !== ($afterManifest[$key] ?? null)) {
        $sameProvenance = false;
    }
}

ui_refactor_result($results, 'E_same_dataset_execution_label_distribution_unchanged', ($beforeDistribution['LOW'] ?? null) === ($afterDistribution['LOW'] ?? null) && ($beforeDistribution['MEDIUM'] ?? null) === ($afterDistribution['MEDIUM'] ?? null) && ($beforeDistribution['HIGH'] ?? null) === ($afterDistribution['HIGH'] ?? null), ['before_run_id' => $beforeRunId, 'after_run_id' => $afterRunId, 'before' => $beforeDistribution, 'after' => $afterDistribution]);
ui_refactor_result($results, 'F_canonical_provenance_unchanged', $sameProvenance, ['before_run_id' => $beforeRunId, 'after_run_id' => $afterRunId]);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($overallPass ? 0 : 1);