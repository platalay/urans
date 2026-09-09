<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function resolver_result(array &$results, string $name, bool $pass, array $details = []): void
{
    $results[$name] = array_merge(['pass' => $pass], $details);
}

$results = [];
$ruleDefinitions = require CONFIG_PATH . '/ml_rule_definitions.php';
$labelDefinitions = require CONFIG_PATH . '/ml_label_definitions.php';
$ruleDefinitionsBefore = $ruleDefinitions;
$labelDefinitionsBefore = $labelDefinitions;
$resolver = new MLLabelDefinitionResolver($labelDefinitions, $ruleDefinitions);

function expect_resolver_exception(callable $callback, string $expectedCode): bool
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return $exception->getMessage() === $expectedCode;
    }
    return false;
}

$baseline = $resolver->resolve('LD-RISK-001:v1.0');
resolver_result($results, 'A_resolve_baseline', ($baseline['label_definition_code'] ?? '') === 'LD-RISK-001' && ($baseline['label_definition_version'] ?? '') === 'v1.0');
resolver_result($results, 'B_unknown_label_reject', expect_resolver_exception(static fn() => $resolver->resolve('LD-UNKNOWN:v1.0'), 'UNKNOWN_LABEL_DEFINITION'));
resolver_result($results, 'C_unversioned_label_reject', expect_resolver_exception(static fn() => $resolver->resolve('LD-RISK-001'), 'LABEL_DEFINITION_REFERENCE'));
resolver_result($results, 'D_malformed_label_reject', expect_resolver_exception(static fn() => $resolver->resolve('LD-RISK-001:'), 'LABEL_DEFINITION_REFERENCE'));
resolver_result($results, 'E_unknown_rule_reject', expect_resolver_exception(static fn() => (new MLLabelDefinitionResolver(['LD-RISK-001:v1.0' => ['label_definition_code' => 'LD-RISK-001', 'label_definition_version' => 'v1.0', 'label_code' => 'RISK_LEVEL', 'allowed_values' => ['LOW'], 'source_policies' => [], 'escalation_semantics' => 'x', 'output_mapping' => [], 'hash_algorithm_version' => 'v1', 'ordered_rules' => ['NOT_A_RULE:v1.0']]], $ruleDefinitions))->resolve('LD-RISK-001:v1.0'), 'UNKNOWN_RULE_REFERENCE'));
resolver_result($results, 'F_unversioned_rule_reject', expect_resolver_exception(static fn() => (new MLLabelDefinitionResolver(['LD-RISK-001:v1.0' => ['label_definition_code' => 'LD-RISK-001', 'label_definition_version' => 'v1.0', 'label_code' => 'RISK_LEVEL', 'allowed_values' => ['LOW'], 'source_policies' => [], 'escalation_semantics' => 'x', 'output_mapping' => [], 'hash_algorithm_version' => 'v1', 'ordered_rules' => ['BASE']]], $ruleDefinitions))->resolve('LD-RISK-001:v1.0'), 'RULE_REFERENCE'));
resolver_result($results, 'G_duplicate_rule_reject', expect_resolver_exception(static fn() => (new MLLabelDefinitionResolver(['LD-RISK-001:v1.0' => ['label_definition_code' => 'LD-RISK-001', 'label_definition_version' => 'v1.0', 'label_code' => 'RISK_LEVEL', 'allowed_values' => ['LOW'], 'source_policies' => [], 'escalation_semantics' => 'x', 'output_mapping' => [], 'hash_algorithm_version' => 'v1', 'ordered_rules' => ['BASE:v1.0', 'BASE:v1.0']]], $ruleDefinitions))->resolve('LD-RISK-001:v1.0'), 'DUPLICATE_RULE_REFERENCE'));
resolver_result($results, 'H_nonvalidated_rule_reject', expect_resolver_exception(static fn() => (new MLLabelDefinitionResolver(['LD-RISK-001:v1.0' => ['label_definition_code' => 'LD-RISK-001', 'label_definition_version' => 'v1.0', 'label_code' => 'RISK_LEVEL', 'allowed_values' => ['LOW'], 'source_policies' => [], 'escalation_semantics' => 'x', 'output_mapping' => [], 'hash_algorithm_version' => 'v1', 'ordered_rules' => ['RB-006:v1.0']]], array_replace_recursive($ruleDefinitions, ['RB-006:v1.0' => ['status' => 'HOLD']])))->resolve('LD-RISK-001:v1.0'), 'RULE_STATUS_NOT_VALIDATED'));
resolver_result($results, 'I_key_mismatch_reject', expect_resolver_exception(static fn() => (new MLLabelDefinitionResolver(['LD-RISK-001:v1.0' => ['label_definition_code' => 'LD-RISK-002', 'label_definition_version' => 'v1.0', 'label_code' => 'RISK_LEVEL', 'allowed_values' => ['LOW'], 'source_policies' => [], 'escalation_semantics' => 'x', 'output_mapping' => [], 'hash_algorithm_version' => 'v1', 'ordered_rules' => ['BASE:v1.0']]], $ruleDefinitions))->resolve('LD-RISK-001:v1.0'), 'LABEL_DEFINITION_KEY_MISMATCH'));
resolver_result($results, 'J_missing_semantic_field_reject', expect_resolver_exception(static fn() => (new MLLabelDefinitionResolver(['LD-RISK-001:v1.0' => ['label_definition_code' => 'LD-RISK-001', 'label_definition_version' => 'v1.0', 'label_code' => 'RISK_LEVEL', 'allowed_values' => ['LOW'], 'source_policies' => [], 'output_mapping' => [], 'hash_algorithm_version' => 'v1', 'ordered_rules' => ['BASE:v1.0']]], $ruleDefinitions))->resolve('LD-RISK-001:v1.0'), 'MISSING_REQUIRED_SEMANTIC_FIELD:escalation_semantics'));
resolver_result($results, 'K_unsupported_hash_version_reject', expect_resolver_exception(static fn() => (new MLLabelDefinitionResolver(['LD-RISK-001:v1.0' => ['label_definition_code' => 'LD-RISK-001', 'label_definition_version' => 'v1.0', 'label_code' => 'RISK_LEVEL', 'allowed_values' => ['LOW'], 'source_policies' => [], 'escalation_semantics' => 'x', 'output_mapping' => [], 'hash_algorithm_version' => 'v2', 'ordered_rules' => ['BASE:v1.0']]], $ruleDefinitions))->resolve('LD-RISK-001:v1.0'), 'UNSUPPORTED_HASH_ALGORITHM_VERSION'));

resolver_result($results, 'L_ordered_rules', ($baseline['ordered_rules'] ?? []) === [['rule_code' => 'BASE', 'rule_version' => 'v1.0', 'parameters' => [], 'output_mapping' => ['base_label' => 'LOW'], 'escalation_semantics' => 'baseline_low_then_escalate_only'], ['rule_code' => 'RB-006', 'rule_version' => 'v1.0', 'parameters' => ['medium_threshold_percent' => 5, 'high_threshold_percent' => 10, 'value_semantics' => 'percentage_points'], 'output_mapping' => ['medium_condition' => 'excess_percent > 5 AND excess_percent <= 10', 'medium_label' => 'MEDIUM', 'high_condition' => 'excess_percent > 10', 'high_label' => 'HIGH'], 'escalation_semantics' => 'highest_severity_wins']]);
resolver_result($results, 'M_rb006_parameters', ($baseline['ordered_rules'][1]['parameters']['medium_threshold_percent'] ?? null) === 5 && ($baseline['ordered_rules'][1]['parameters']['high_threshold_percent'] ?? null) === 10);
resolver_result($results, 'N_value_semantics', ($baseline['ordered_rules'][1]['parameters']['value_semantics'] ?? '') === 'percentage_points');
resolver_result($results, 'O_output_mapping', ($baseline['output_mapping'] ?? []) === ['low' => 'LOW', 'medium' => 'MEDIUM', 'high' => 'HIGH']);
$serializedA = $resolver->canonicalSerialize('LD-RISK-001:v1.0');
$serializedB = $resolver->canonicalSerialize('LD-RISK-001:v1.0');
$hashA = $resolver->canonicalHash('LD-RISK-001:v1.0');
$hashB = $resolver->canonicalHash('LD-RISK-001:v1.0');
resolver_result($results, 'P_semantic_snapshot_deterministic', $baseline === $resolver->resolve('LD-RISK-001:v1.0'));
resolver_result($results, 'Q_canonical_serialization_deterministic', $serializedA === $serializedB);
resolver_result($results, 'R_canonical_hash_deterministic', $hashA === $hashB);
resolver_result($results, 'S_notes_not_in_hash_payload', strpos($serializedA, 'description') === false && strpos($serializedA, 'notes') === false);
resolver_result($results, 'T_source_configs_unmutated', $ruleDefinitions === $ruleDefinitionsBefore && $labelDefinitions === $labelDefinitionsBefore);

$mutatedLabelDefinitions = $labelDefinitions;
$mutatedLabelDefinitions['LD-RISK-001:v1.0']['source_policies'] = array_reverse($mutatedLabelDefinitions['LD-RISK-001:v1.0']['source_policies'], true);
$mutatedLabelDefinitions['LD-RISK-001:v1.0']['output_mapping'] = array_reverse($mutatedLabelDefinitions['LD-RISK-001:v1.0']['output_mapping'], true);
$mutatedRuleDefinitions = $ruleDefinitions;
$mutatedRuleDefinitions['RB-006:v1.0']['parameters'] = array_reverse($mutatedRuleDefinitions['RB-006:v1.0']['parameters'], true);
$resolverCanonicalA = new MLLabelDefinitionResolver($mutatedLabelDefinitions, $ruleDefinitions);
$resolverCanonicalB = new MLLabelDefinitionResolver($labelDefinitions, $mutatedRuleDefinitions);
resolver_result($results, 'U_canonical_equivalence_reordered_assoc_maps', $resolverCanonicalA->canonicalSerialize('LD-RISK-001:v1.0') === $resolverCanonicalB->canonicalSerialize('LD-RISK-001:v1.0') && $resolverCanonicalA->canonicalHash('LD-RISK-001:v1.0') === $resolverCanonicalB->canonicalHash('LD-RISK-001:v1.0'));

$reorderedRuleLabelDefinitions = $labelDefinitions;
$reorderedRuleLabelDefinitions['LD-RISK-001:v1.0']['ordered_rules'] = array_reverse($reorderedRuleLabelDefinitions['LD-RISK-001:v1.0']['ordered_rules']);
$resolverOrderedChanged = new MLLabelDefinitionResolver($reorderedRuleLabelDefinitions, $ruleDefinitions);
resolver_result($results, 'V_ordered_rules_list_order_preserved', $resolverOrderedChanged->canonicalSerialize('LD-RISK-001:v1.0') !== $serializedA);

resolver_result($results, 'W_malformed_label_reference_empty_code', expect_resolver_exception(static fn() => $resolver->resolve(':v1.0'), 'LABEL_DEFINITION_REFERENCE'));
resolver_result($results, 'X_malformed_label_reference_missing_minor', expect_resolver_exception(static fn() => $resolver->resolve('LD-RISK-001:v1'), 'LABEL_DEFINITION_REFERENCE'));
resolver_result($results, 'Y_malformed_label_reference_missing_v', expect_resolver_exception(static fn() => $resolver->resolve('LD-RISK-001:1.0'), 'LABEL_DEFINITION_REFERENCE'));
resolver_result($results, 'Z_malformed_label_reference_extra_separator', expect_resolver_exception(static fn() => $resolver->resolve('LD-RISK-001:v1.0:extra'), 'LABEL_DEFINITION_REFERENCE'));

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'results' => $results, 'canonical_hash' => $hashA], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
exit($overallPass ? 0 : 1);
