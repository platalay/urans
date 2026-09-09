<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function evaluator_result(array &$results, string $name, bool $pass, array $details = []): void
{
    $results[$name] = array_merge(['pass' => $pass], $details);
}

function current_label_result(PDO $database, float $excessPercent, array $labelRules = [], int $weightRowCount = 1): array
{
    return (new ControlledRiskLabelBuilder($database, $excessPercent, [], [], $weightRowCount))->build(
        1,
        $labelRules,
        'EXCLUDE_FROM_LABELLED_DATASET',
        'EXCLUDE_FROM_LABELLED_DATASET'
    );
}

class ControlledRiskLabelBuilder extends RuleBasedRiskLabelBuilder
{
    private float $excessPercent;
    private int $weightRowCount;

    public function __construct(PDO $database, float $excessPercent, array $complianceSignals = [], array $controlSignal = [], int $weightRowCount = 1)
    {
        parent::__construct($database);
        $this->excessPercent = $excessPercent;
        $this->weightRowCount = $weightRowCount;
    }

    protected function fetchNotification(int $notificationId): ?array
    {
        return ['id' => $notificationId, 'vessel_master_id' => 1, 'activity_type' => 'TRANSSHIPMENT', 'notification_date' => '2026-01-01', 'notification_time' => '00:00:00', 'assessment_datetime' => '2026-01-01 00:00:00'];
    }

    protected function fetchMlWeightSignal(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        if ($this->weightRowCount !== 1) {
            return ['row_count' => $this->weightRowCount, 'has_source' => false, 'raw_value' => null, 'normalized_value' => null, 'unit_hint' => 'percent', 'weight_evidence' => []];
        }
        return array_merge($this->weightSignalFromStoredPercent($this->excessPercent), ['row_count' => 1, 'weight_evidence' => ['source_fields' => ['excess_percent' => $this->excessPercent]]]);
    }

    protected function fetchConfiguredRuleSignals(array $notification, string $notificationDate, string $assessmentDateTime): array
    {
        return ['activity_type' => 'TRANSSHIPMENT', 'has_vessel_master' => 1, 'dqf_high_count' => 0, 'dqf_warn_count' => 0, 'cc_count' => 0, 'species_count' => 0, 'declared_port_count' => 1];
    }
}

$database = Database::connect();
$results = [];
$ruleDefinitions = require CONFIG_PATH . '/ml_rule_definitions.php';
$labelDefinitions = require CONFIG_PATH . '/ml_label_definitions.php';
$resolver = new MLLabelDefinitionResolver($labelDefinitions, $ruleDefinitions);
$definition = $resolver->resolve('LD-RISK-001:v1.0');
$evaluator = new MLLabelDefinitionEvaluator();

function shadow_result(array $definition, float $excessPercent, int $weightRowCount = 1): array
{
    return (new MLLabelDefinitionEvaluator())->evaluate($definition, ['weight_row_count' => $weightRowCount, 'excess_percent' => $excessPercent]);
}

function compare_result(array $current, array $shadow): bool
{
    return ($current['label_value'] ?? null) === ($shadow['label_value'] ?? null)
        && ($current['matched_rule'] ?? null) === ($shadow['matched_rule'] ?? null)
        && ($current['exclusion_reason'] ?? null) === ($shadow['exclusion_reason'] ?? null)
        && array_values($current['rule_reasons'] ?? []) === array_values($shadow['rule_reasons'] ?? []);
}

$fixtures = [
    ['name' => 'below_5', 'excess' => 4.99, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 1],
    ['name' => 'exact_5', 'excess' => 5.0, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 1],
    ['name' => 'just_above_5', 'excess' => 5.01, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 1],
    ['name' => 'between_5_and_10', 'excess' => 9.99, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 1],
    ['name' => 'exact_10', 'excess' => 10.0, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 1],
    ['name' => 'just_above_10', 'excess' => 10.01, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 1],
    ['name' => 'above_10', 'excess' => 12.0, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 1],
    ['name' => 'missing_weight', 'excess' => 0.0, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 0],
    ['name' => 'ambiguous_weight', 'excess' => 12.0, 'rules' => ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true], 'weight_rows' => 2],
];

foreach ($fixtures as $fixture) {
    $current = current_label_result($database, $fixture['excess'], $fixture['rules'], $fixture['weight_rows']);
    $shadow = shadow_result($definition, $fixture['excess'], $fixture['weight_rows']);
    evaluator_result($results, $fixture['name'], compare_result($current, $shadow), ['current' => $current, 'shadow' => $shadow]);
}

evaluator_result($results, 'uses_resolved_thresholds', $definition['ordered_rules'][1]['parameters']['medium_threshold_percent'] === 5 && $definition['ordered_rules'][1]['parameters']['high_threshold_percent'] === 10);
evaluator_result($results, 'value_semantics_percentage_points', $definition['ordered_rules'][1]['parameters']['value_semantics'] === 'percentage_points');
evaluator_result($results, 'deterministic_result', shadow_result($definition, 8.0) === shadow_result($definition, 8.0));

$mutatedDefinition = $definition;
$mutatedDefinition['ordered_rules'][1]['parameters']['high_threshold_percent'] = 15;
evaluator_result($results, 'test_fixture_threshold_override_changes_shadow_only', shadow_result($mutatedDefinition, 12.0)['label_value'] === 'MEDIUM' && shadow_result($definition, 12.0)['label_value'] === 'HIGH');
evaluator_result($results, 'snapshot_not_mutated', $definition === $resolver->resolve('LD-RISK-001:v1.0'));

$negativeDefinitions = [
    'missing_medium_threshold' => array_replace_recursive($definition, ['ordered_rules' => [1 => ['parameters' => ['medium_threshold_percent' => null]]]]),
    'missing_high_threshold' => array_replace_recursive($definition, ['ordered_rules' => [1 => ['parameters' => ['high_threshold_percent' => null]]]]),
    'non_numeric_medium' => array_replace_recursive($definition, ['ordered_rules' => [1 => ['parameters' => ['medium_threshold_percent' => 'abc']]]]),
    'non_numeric_high' => array_replace_recursive($definition, ['ordered_rules' => [1 => ['parameters' => ['high_threshold_percent' => 'abc']]]]),
    'medium_equals_high' => array_replace_recursive($definition, ['ordered_rules' => [1 => ['parameters' => ['medium_threshold_percent' => 10]]]]),
    'medium_greater_than_high' => array_replace_recursive($definition, ['ordered_rules' => [1 => ['parameters' => ['medium_threshold_percent' => 12]]]]),
    'unsupported_value_semantics' => array_replace_recursive($definition, ['ordered_rules' => [1 => ['parameters' => ['value_semantics' => 'ratio']]]]),
];
foreach ($negativeDefinitions as $name => $negativeDefinition) {
    $rejected = false;
    try {
        shadow_result($negativeDefinition, 8.0);
    } catch (InvalidArgumentException $exception) {
        $rejected = true;
    }
    evaluator_result($results, $name, $rejected);
}

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'results' => $results], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
exit($overallPass ? 0 : 1);
