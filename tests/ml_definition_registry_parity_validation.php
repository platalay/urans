<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

function registry_result(array &$results, string $name, bool $pass): void
{
    $results[$name] = ['pass' => $pass];
}

function registry_count(PDO $database, string $table): int
{
    return (int)$database->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
}

function has_unique_index(PDO $database, string $table, string $indexName): bool
{
    $statement = $database->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = :table_name AND index_name = :index_name AND non_unique = 0');
    $statement->execute([':table_name' => $table, ':index_name' => $indexName]);
    return (int)$statement->fetchColumn() > 0;
}

function has_foreign_key(PDO $database, string $table, string $constraintName): bool
{
    $statement = $database->prepare('SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() AND table_name = :table_name AND constraint_name = :constraint_name AND constraint_type = "FOREIGN KEY"');
    $statement->execute([':table_name' => $table, ':constraint_name' => $constraintName]);
    return (int)$statement->fetchColumn() === 1;
}

$database = Database::connect();
$results = [];
$historicalManifest = ROOT_PATH . '/storage/ml/datasets/DS-20260909-130111-9ACF/manifest.json';
$historicalHash = is_file($historicalManifest) ? hash_file('sha256', $historicalManifest) : null;
$builderPath = ROOT_PATH . '/private/classes/RuleBasedRiskLabelBuilder.php';
$builderHash = hash_file('sha256', $builderPath);
$bootstrap = new MLDefinitionRegistryBootstrap($database);
$first = $bootstrap->seedCurrentBaseline();
$countsAfterFirst = ['rules' => registry_count($database, 'ml_rule_definitions'), 'labels' => registry_count($database, 'ml_label_definitions'), 'relations' => registry_count($database, 'ml_label_definition_rules')];
$second = $bootstrap->seedCurrentBaseline();
$countsAfterSecond = ['rules' => registry_count($database, 'ml_rule_definitions'), 'labels' => registry_count($database, 'ml_label_definitions'), 'relations' => registry_count($database, 'ml_label_definition_rules')];
$resolver = new MLLabelDefinitionResolver();
$expectedRules = ['BASE:v1.0', 'RB-006:v1.0'];
$ruleRows = $first['rules'];
$rulePayloads = [];
foreach ($ruleRows as $rule) {
    $reference = $rule['rule_code'] . ':' . $rule['rule_version'];
    $rulePayloads[$reference] = $rule;
}
$label = $first['label'] ?? [];
$ordered = array_map(static fn(array $row): string => $row['rule_code'] . ':' . $row['rule_version'], $first['ordered_rules'] ?? []);

foreach (['ml_rule_definitions', 'ml_label_definitions', 'ml_label_definition_rules'] as $table) {
    $statement = $database->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table_name');
    $statement->execute([':table_name' => $table]);
    registry_result($results, 'A_table_exists_' . $table, (int)$statement->fetchColumn() === 1);
}
registry_result($results, 'B_unique_rule_version', has_unique_index($database, 'ml_rule_definitions', 'uq_ml_rule_definitions_code_version'));
registry_result($results, 'C_unique_label_version', has_unique_index($database, 'ml_label_definitions', 'uq_ml_label_definitions_code_version'));
registry_result($results, 'D_unique_ordered_position', has_unique_index($database, 'ml_label_definition_rules', 'uq_ml_label_definition_rules_position'));
registry_result($results, 'E_foreign_keys_exist', has_foreign_key($database, 'ml_label_definition_rules', 'fk_ml_label_definition_rules_label') && has_foreign_key($database, 'ml_label_definition_rules', 'fk_ml_label_definition_rules_rule'));
registry_result($results, 'F_exact_seed_counts', $countsAfterFirst === ['rules' => 2, 'labels' => 1, 'relations' => 2]);
registry_result($results, 'G_seed_is_idempotent', $countsAfterFirst === $countsAfterSecond && $first === $second);
registry_result($results, 'H_no_hold_or_candidate_seeded', (int)$database->query("SELECT COUNT(*) FROM ml_rule_definitions WHERE status IN ('HOLD', 'CANDIDATE')")->fetchColumn() === 0 && (int)$database->query("SELECT COUNT(*) FROM ml_label_definitions WHERE status IN ('HOLD', 'CANDIDATE')")->fetchColumn() === 0);
registry_result($results, 'I_rule_statuses_approved', array_column($ruleRows, 'status') === ['APPROVED', 'APPROVED'] && ($label['status'] ?? null) === 'APPROVED');
registry_result($results, 'J_base_payload_hash_parity', ($rulePayloads['BASE:v1.0']['semantic_payload_json'] ?? null) === $resolver->canonicalSerializeRule('BASE:v1.0') && ($rulePayloads['BASE:v1.0']['canonical_hash'] ?? null) === $resolver->canonicalHashRule('BASE:v1.0'));
registry_result($results, 'K_rb006_payload_hash_and_parameters_parity', ($rulePayloads['RB-006:v1.0']['semantic_payload_json'] ?? null) === $resolver->canonicalSerializeRule('RB-006:v1.0') && ($rulePayloads['RB-006:v1.0']['canonical_hash'] ?? null) === $resolver->canonicalHashRule('RB-006:v1.0') && json_decode($rulePayloads['RB-006:v1.0']['semantic_payload_json'] ?? '', true)['parameters'] === ['high_threshold_percent' => 10, 'medium_threshold_percent' => 5, 'value_semantics' => 'percentage_points']);
registry_result($results, 'L_ordered_rules_preserved', $ordered === $expectedRules);
registry_result($results, 'M_label_snapshot_hash_parity', ($label['canonical_snapshot_json'] ?? null) === $resolver->canonicalSerialize('LD-RISK-001:v1.0') && ($label['canonical_hash'] ?? null) === $resolver->canonicalHash('LD-RISK-001:v1.0') && ($label['canonical_hash'] ?? null) === '8d57b9acfc576ba7a79ee5407a94566b265d7f0b71320ca99f0bc6f51f2c6cd8');
registry_result($results, 'N_hash_algorithm_version_v1', ($label['hash_algorithm_version'] ?? null) === 'v1' && ($rulePayloads['BASE:v1.0']['hash_algorithm_version'] ?? null) === 'v1' && ($rulePayloads['RB-006:v1.0']['hash_algorithm_version'] ?? null) === 'v1');
registry_result($results, 'O_current_resolver_remains_config_backed', strpos(file_get_contents(ROOT_PATH . '/private/classes/MLLabelDefinitionResolver.php'), "DEFAULT_LABEL_DEFINITIONS_PATH = 'private/config/ml_label_definitions.php'") !== false);
registry_result($results, 'P_prepare_dataset_remains_config_backed', strpos(file_get_contents(ROOT_PATH . '/public/admin/models/train.php'), "require CONFIG_PATH . '/ml_label_definitions.php'") !== false);
registry_result($results, 'Q_builder_unchanged', hash_file('sha256', $builderPath) === $builderHash);
registry_result($results, 'R_historical_artifact_untouched', $historicalHash !== null && hash_file('sha256', $historicalManifest) === $historicalHash);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode(['overall_pass' => $overallPass, 'row_counts' => $countsAfterSecond, 'canonical_hash' => $label['canonical_hash'] ?? null, 'results' => $results], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($overallPass ? 0 : 1);
