<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function ml_rule_definition_result(array &$results, string $name, bool $pass, array $details = []): void
{
    $results[$name] = array_merge(['pass' => $pass], $details);
}

$results = [];
$definitions = require CONFIG_PATH . '/ml_rule_definitions.php';

ml_rule_definition_result(
    $results,
    'A_base_v1_resolves',
    isset($definitions['BASE:v1.0'])
        && ($definitions['BASE:v1.0']['rule_code'] ?? '') === 'BASE'
        && ($definitions['BASE:v1.0']['rule_version'] ?? '') === 'v1.0'
);

ml_rule_definition_result(
    $results,
    'B_rb006_v1_resolves',
    isset($definitions['RB-006:v1.0'])
        && ($definitions['RB-006:v1.0']['rule_code'] ?? '') === 'RB-006'
        && ($definitions['RB-006:v1.0']['rule_version'] ?? '') === 'v1.0'
);

ml_rule_definition_result(
    $results,
    'C_rb006_parameters',
    ($definitions['RB-006:v1.0']['parameters']['medium_threshold_percent'] ?? null) === 5
        && ($definitions['RB-006:v1.0']['parameters']['high_threshold_percent'] ?? null) === 10
);

ml_rule_definition_result(
    $results,
    'D_rb006_value_semantics',
    ($definitions['RB-006:v1.0']['parameters']['value_semantics'] ?? '') === 'percentage_points'
);

ml_rule_definition_result(
    $results,
    'E_unknown_rule_rejected',
    !isset($definitions['NOT_A_RULE:v1.0'])
);

$allKeysMatch = true;
foreach ($definitions as $definitionKey => $definition) {
    $expectedKey = (string)($definition['rule_code'] ?? '') . ':' . (string)($definition['rule_version'] ?? '');
    if ($expectedKey !== $definitionKey) {
        $allKeysMatch = false;
        break;
    }
}
ml_rule_definition_result(
    $results,
    'F_definition_key_matches_code_version',
    $allKeysMatch
);

$deterministicPayloadA = json_encode($definitions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
$deterministicPayloadB = json_encode(require CONFIG_PATH . '/ml_rule_definitions.php', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
ml_rule_definition_result(
    $results,
    'G_definition_payload_deterministic',
    $deterministicPayloadA === $deterministicPayloadB
);

ml_rule_definition_result(
    $results,
    'H_no_runtime_registry_hook_present',
    !function_exists('getRuleDefinition')
        || !class_exists('MLRuleDefinitionRegistry')
);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
exit($overallPass ? 0 : 1);
