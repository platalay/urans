<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function selection_result(array &$results, string $name, bool $pass): void
{
    $results[$name] = ['pass' => $pass];
}

function selection_criteria(?string $reference = 'LD-RISK-001:v1.0'): array
{
    $criteria = [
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
    if ($reference !== null) {
        $criteria['label_definition_ref'] = $reference;
    }
    return $criteria;
}

function expect_selection_exception(MLDatasetPackageService $service, array $criteria, string $expectedCode): bool
{
    try {
        $service->createRun($criteria, 0);
    } catch (InvalidArgumentException $exception) {
        return $exception->getMessage() === $expectedCode;
    }
    return false;
}

$database = Database::connect();
$results = [];
$uiSource = file_get_contents(ROOT_PATH . '/public/admin/models/train.php');
$endpointSource = file_get_contents(ROOT_PATH . '/public/admin/models/create_dataset_run.php');
$definitions = require CONFIG_PATH . '/ml_label_definitions.php';
$rules = require CONFIG_PATH . '/ml_rule_definitions.php';
$resolver = new MLLabelDefinitionResolver($definitions, $rules);
$service = new MLDatasetPackageService($database);
$registryService = new MLDefinitionRegistryService($database);

$approved = array_column($registryService->approvedLabelOptions(), 'ref');
selection_result($results, 'A_approved_options_include_baseline_only_when_v2_is_not_approved', in_array('LD-RISK-001:v1.0', $approved, true) && array_reduce($registryService->approvedLabelOptions(), static fn(bool $valid, array $option): bool => $valid && $option['status'] === 'APPROVED', true));
selection_result($results, 'B_ui_derives_options_from_approved_registry', strpos($uiSource, 'MLDefinitionRegistryService') !== false && strpos($uiSource, 'approvedLabelOptions()') !== false);
selection_result($results, 'C_ui_exposes_version_and_status_from_approved_registry', strpos(file_get_contents(ROOT_PATH . '/private/classes/MLDefinitionRegistryService.php'), "'status' => \$label['status']") !== false && strpos(file_get_contents(ROOT_PATH . '/private/classes/MLDefinitionRegistryService.php'), "!== 'APPROVED'") !== false);
selection_result($results, 'C2_backend_rejects_non_approved_definition_status', strpos(file_get_contents(ROOT_PATH . '/private/classes/MLDefinitionRegistryService.php'), "LABEL_DEFINITION_NOT_APPROVED") !== false && strpos(file_get_contents(ROOT_PATH . '/private/classes/MLDefinitionRegistryService.php'), 'resolveApprovedLabel') !== false);
selection_result($results, 'D_ui_uses_select_without_threshold_input', strpos($uiSource, 'id="labelDefinitionRef"') !== false && strpos($uiSource, 'name="label_definition_ref"') !== false && strpos($uiSource, 'name="label_definition_threshold"') === false);
selection_result($results, 'E_request_sends_explicit_definition_ref', strpos($uiSource, "label_definition_ref: \$('#labelDefinitionRef').val()") !== false && strpos($endpointSource, "'label_definition_ref' => \$_POST['label_definition_ref'] ?? null") !== false);
selection_result($results, 'F_rule_selector_is_read_only_and_execution_fields_remain', strpos($uiSource, 'Resolved Rules / Rule Details') !== false && strpos($uiSource, 'label-rule-checkbox') === false && strpos($uiSource, 'label-rule-execution-input') !== false && strpos($uiSource, 'label_rule_codes: collectSelectedLabelRuleCodes()') !== false);

$created = $service->createRun(selection_criteria(), 0);
$runId = (string)$created['summary']['dataset_run_id'];
$runDir = ROOT_PATH . '/storage/ml/datasets/' . $runId;
$manifest = json_decode((string)file_get_contents($runDir . '/manifest.json.part'), true);
$label = json_decode((string)file_get_contents($runDir . '/label.json.part'), true);
selection_result($results, 'G_valid_explicit_reference_is_accepted', ($manifest['dataset_run_id'] ?? null) === $runId);
selection_result($results, 'H_selected_reference_persists_in_manifest_and_label_json', ($manifest['label_definition_ref'] ?? null) === 'LD-RISK-001:v1.0' && ($label['label_definition_ref'] ?? null) === 'LD-RISK-001:v1.0');
selection_result($results, 'I_persisted_hash_comes_from_resolver', ($manifest['governance_definition_hash'] ?? null) === $resolver->canonicalHash('LD-RISK-001:v1.0') && ($label['governance_definition_hash'] ?? null) === $resolver->canonicalHash('LD-RISK-001:v1.0'));
selection_result($results, 'J_unknown_reference_is_rejected_without_fallback', expect_selection_exception($service, selection_criteria('LD-UNKNOWN:v1.0'), 'UNKNOWN_LABEL_DEFINITION'));
selection_result($results, 'K_unversioned_reference_is_rejected_without_fallback', expect_selection_exception($service, selection_criteria('LD-RISK-001'), 'LABEL_DEFINITION_REFERENCE'));
selection_result($results, 'L_empty_explicit_reference_is_rejected_without_fallback', expect_selection_exception($service, selection_criteria(''), 'LABEL_DEFINITION_REFERENCE'));

$historicalRun = 'DS-20260909-130111-9ACF';
$historicalManifestPath = ROOT_PATH . '/storage/ml/datasets/' . $historicalRun . '/manifest.json';
$historicalHash = is_file($historicalManifestPath) ? hash_file('sha256', $historicalManifestPath) : null;
$historicalStatus = $service->getRunStatus($historicalRun)['summary'] ?? [];
selection_result($results, 'M_historical_readback_remains_compatible', ($historicalStatus['dataset_run_id'] ?? null) === $historicalRun && hash_file('sha256', $historicalManifestPath) === $historicalHash);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'run_id' => $runId, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($overallPass ? 0 : 1);
