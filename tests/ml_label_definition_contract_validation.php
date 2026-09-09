<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function label_definition_result(array &$results, string $name, bool $pass, array $details = []): void
{
    $results[$name] = array_merge(['pass' => $pass], $details);
}

function canonical_label_definition_payload(array $definition, array $ruleDefinitions): array
{
    $resolvedRules = [];
    $seenRuleRefs = [];
    foreach (($definition['ordered_rules'] ?? []) as $ruleRef) {
        if (isset($seenRuleRefs[$ruleRef])) {
            throw new InvalidArgumentException('DUPLICATE_RULE_REFERENCE');
        }
        $seenRuleRefs[$ruleRef] = true;

        $rule = $ruleDefinitions[$ruleRef] ?? null;
        if ($rule === null) {
            throw new InvalidArgumentException('UNKNOWN_RULE_REFERENCE');
        }
        $resolvedRules[] = [
            'rule_code' => $rule['rule_code'] ?? null,
            'rule_version' => $rule['rule_version'] ?? null,
            'parameters' => $rule['parameters'] ?? [],
            'escalation_semantics' => $rule['escalation_semantics'] ?? null,
        ];
    }

    return [
        'label_definition_code' => $definition['label_definition_code'] ?? null,
        'label_definition_version' => $definition['label_definition_version'] ?? null,
        'label_code' => $definition['label_code'] ?? null,
        'allowed_values' => $definition['allowed_values'] ?? [],
        'ordered_rules' => $resolvedRules,
        'source_policies' => $definition['source_policies'] ?? [],
        'output_mapping' => $definition['output_mapping'] ?? [],
        'escalation_semantics' => $definition['escalation_semantics'] ?? null,
        'hash_algorithm_version' => $definition['hash_algorithm_version'] ?? null,
    ];
}

$results = [];
$ruleDefinitions = require CONFIG_PATH . '/ml_rule_definitions.php';
$labelDefinitions = require CONFIG_PATH . '/ml_label_definitions.php';
$definition = $labelDefinitions['LD-RISK-001:v1.0'] ?? null;

label_definition_result($results, 'A_baseline_definition_resolves', is_array($definition), ['definition' => $definition]);
label_definition_result($results, 'B_label_code', ($definition['label_code'] ?? '') === 'RISK_LEVEL', ['label_code' => $definition['label_code'] ?? null]);
label_definition_result($results, 'C_allowed_values', ($definition['allowed_values'] ?? []) === ['LOW', 'MEDIUM', 'HIGH'], ['allowed_values' => $definition['allowed_values'] ?? null]);
label_definition_result($results, 'D_ordered_rules', ($definition['ordered_rules'] ?? []) === ['BASE:v1.0', 'RB-006:v1.0'], ['ordered_rules' => $definition['ordered_rules'] ?? null]);
label_definition_result(
    $results,
    'E_source_policies',
    ($definition['source_policies']['missing_weight_policy'] ?? '') === 'EXCLUDE_FROM_LABELLED_DATASET'
        && ($definition['source_policies']['ambiguous_weight_policy'] ?? '') === 'EXCLUDE_FROM_LABELLED_DATASET'
);
label_definition_result($results, 'F_referenced_rules_exist', isset($ruleDefinitions['BASE:v1.0'], $ruleDefinitions['RB-006:v1.0']));

$unknownRuleDefinition = $definition;
$unknownRuleDefinition['ordered_rules'][] = 'NOT_A_RULE:v1.0';
$unknownRuleRejected = false;
try {
    canonical_label_definition_payload($unknownRuleDefinition, $ruleDefinitions);
} catch (InvalidArgumentException $exception) {
    $unknownRuleRejected = $exception->getMessage() === 'UNKNOWN_RULE_REFERENCE';
}
label_definition_result($results, 'G_unknown_rule_ref_rejected', $unknownRuleRejected);

$duplicateRuleDefinition = $definition;
$duplicateRuleDefinition['ordered_rules'][] = 'RB-006:v1.0';
$duplicateRuleRejected = false;
try {
    canonical_label_definition_payload($duplicateRuleDefinition, $ruleDefinitions);
} catch (InvalidArgumentException $exception) {
    $duplicateRuleRejected = $exception->getMessage() === 'DUPLICATE_RULE_REFERENCE';
}
label_definition_result($results, 'H_duplicate_rule_ref_rejected', $duplicateRuleRejected);

label_definition_result($results, 'I_hash_algorithm_version_explicit', ($definition['hash_algorithm_version'] ?? '') === 'v1');
label_definition_result(
    $results,
    'J_all_baseline_rule_refs_validated',
    array_reduce(
        $definition['ordered_rules'] ?? [],
        static fn($carry, $ruleRef) => $carry && (($ruleDefinitions[$ruleRef]['status'] ?? '') === 'VALIDATED'),
        true
    )
);

$canonical = canonical_label_definition_payload($definition, $ruleDefinitions);
$canonicalAgain = canonical_label_definition_payload($definition, $ruleDefinitions);
label_definition_result($results, 'K_canonical_payload_deterministic', $canonical === $canonicalAgain);
label_definition_result($results, 'L_canonical_hash_deterministic', hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) === hash('sha256', json_encode($canonicalAgain, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
label_definition_result(
    $results,
    'M_definition_does_not_embed_runtime_hash',
    !array_key_exists('label_definition_hash', $definition)
);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'results' => $results, 'canonical_payload' => $canonical], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
exit($overallPass ? 0 : 1);
