<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function audit_result(array &$results, string $name, bool $pass, array $details = []): void
{
    $results[$name] = array_merge(['pass' => $pass], $details);
}

$results = [];
$serviceSource = file_get_contents(ROOT_PATH . '/private/classes/MLDatasetPackageService.php');
$endpointSource = file_get_contents(ROOT_PATH . '/public/admin/models/label_audit.php');
$builderSource = file_get_contents(ROOT_PATH . '/private/classes/RuleBasedRiskLabelBuilder.php');
$readAuditStart = strpos($serviceSource, 'public function readLabelAudit');
$readAuditEnd = strpos($serviceSource, 'private function processDayRows', $readAuditStart);
$readAuditSource = substr($serviceSource, $readAuditStart, $readAuditEnd - $readAuditStart);

$requiredColumns = [
    'notification_id', 'vessel_master_id', 'vessel_name_snapshot', 'assessment_datetime', 'final_label',
    'winning_rule', 'winning_severity', 'triggered_rules', 'rule_severities', 'rule_evidence', 'label_definition_hash',
];
$header = (new ReflectionMethod(MLDatasetPackageService::class, 'labelAuditCsvHeader'));
$header->setAccessible(true);
$service = new MLDatasetPackageService(Database::connect());
$actualHeader = $header->invoke($service);
audit_result($results, 'A_audit_schema_has_required_fields', $actualHeader === $requiredColumns, ['header' => $actualHeader]);

audit_result(
    $results,
    'B_audit_artifact_lifecycle_is_persisted',
    strpos($serviceSource, "'label_audit_file' => 'label_audit.csv'") !== false
        && strpos($serviceSource, "'label_audit.csv.part' => 'label_audit.csv'") !== false
        && strpos($serviceSource, 'mergeDailyLabelAuditFiles') !== false,
    []
);

audit_result(
    $results,
    'C_audit_final_label_comes_from_dataset_label_value',
    strpos($serviceSource, 'buildLabelAuditRow(') !== false
        && strpos($serviceSource, '$labelValue,') !== false
        && strpos($serviceSource, "'final_label'") !== false,
    []
);

audit_result(
    $results,
    'D_high_precedence_remains_high',
    strpos($builderSource, "'severity' => 'HIGH'") !== false
        && strpos($builderSource, '$severityRank') !== false,
    []
);

audit_result(
    $results,
    'E_old_run_audit_is_unavailable_without_recompute',
    strpos($readAuditSource, "if (!is_file(\$auditPath))") !== false
        && strpos($readAuditSource, "'available' => false") !== false
        && strpos($readAuditSource, '->build(') === false,
    []
);

audit_result(
    $results,
    'F_endpoint_is_read_only',
    strpos($endpointSource, 'if (!is_post_request())') !== false
        && strpos($endpointSource, 'readLabelAudit(') !== false
        && strpos($endpointSource, 'createRun(') === false
        && strpos($endpointSource, 'processDay(') === false
        && strpos($endpointSource, 'finalizeRun(') === false,
    []
);

$auditRuleDetails = new ReflectionMethod(MLDatasetPackageService::class, 'auditRuleDetails');
$auditRuleDetails->setAccessible(true);
$weightEvidence = [
    'source_table' => 'notification_preliminary_weight',
    'source_fields' => [
        'cc_weight_kg' => 6400.0,
        'estimated_weight_kg' => 7200.0,
        'excess_weight_kg' => 800.0,
        'excess_percent' => 11.1111,
    ],
];
$highEvidence = $auditRuleDetails->invoke($service, [
    'rule_reasons' => ['confirmed_weight_difference_gt_10_percent'],
    'normalized_source_value' => 11.1111,
    'weight_evidence' => $weightEvidence,
]);
$highDetail = $highEvidence[0]['evidence'] ?? [];
audit_result(
    $results,
    'G_rb006_high_evidence_is_self_contained',
    ($highDetail['source_fields'] ?? []) === $weightEvidence['source_fields']
        && ($highDetail['formula'] ?? '') === '(estimated_weight_kg - cc_weight_kg) / estimated_weight_kg * 100'
        && ($highDetail['threshold'] ?? '') === '> 10%'
        && ($highDetail['comparison'] ?? '') === '11.1111 > 10'
        && ($highDetail['result'] ?? false) === true,
    ['evidence' => $highDetail]
);

$mediumEvidence = $auditRuleDetails->invoke($service, [
    'rule_reasons' => ['confirmed_weight_difference_gt_5_to_10_percent'],
    'normalized_source_value' => 8.0,
    'weight_evidence' => array_replace_recursive($weightEvidence, ['source_fields' => ['excess_percent' => 8.0]]),
]);
$mediumDetail = $mediumEvidence[0]['evidence'] ?? [];
audit_result(
    $results,
    'H_rb006_medium_evidence_uses_equivalent_structure',
    isset($mediumDetail['source_fields']['cc_weight_kg'], $mediumDetail['source_fields']['estimated_weight_kg'], $mediumDetail['source_fields']['excess_weight_kg'], $mediumDetail['source_fields']['excess_percent'])
        && ($mediumDetail['threshold'] ?? '') === '> 5% AND <= 10%'
        && ($mediumDetail['comparison'] ?? '') === '8 > 5 AND 8 <= 10'
        && ($mediumDetail['result'] ?? false) === true,
    ['evidence' => $mediumDetail]
);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
exit($overallPass ? 0 : 1);
