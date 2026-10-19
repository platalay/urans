<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

class ControlledRiskLabelBuilder extends RuleBasedRiskLabelBuilder
{
    private float $excessPercent;
    private array $complianceSignals;
    private array $controlSignal;
    private int $weightRowCount;
    private array $configuredRuleSignals;

    public function __construct(PDO $database, float $excessPercent, array $complianceSignals = [], array $controlSignal = [], int $weightRowCount = 1, array $configuredRuleSignals = [])
    {
        parent::__construct($database);
        $this->excessPercent = $excessPercent;
        $this->complianceSignals = array_merge([
            'total_records' => 0,
            'legal_violation_count' => 0,
            'abnormal_event_count' => 0,
            'administrative_action_count' => 0,
            'inspection_refused_count' => 0,
            'license_revoked_count' => 0,
            'vessel_detained_count' => 0,
            'warning_like_count' => 0,
        ], $complianceSignals);
        $this->controlSignal = array_merge([
            'total_count' => 0,
            'completed_count' => 0,
        ], $controlSignal);
        $this->weightRowCount = $weightRowCount;
        $this->configuredRuleSignals = array_merge([
            'activity_type' => 'TRANSSHIPMENT',
            'has_vessel_master' => 1,
            'dqf_high_count' => 0,
            'dqf_warn_count' => 0,
            'cc_count' => 0,
            'species_count' => 0,
            'declared_port_count' => 1,
        ], $configuredRuleSignals);
    }

    protected function fetchNotification(int $notificationId): ?array
    {
        return [
            'id' => $notificationId,
            'vessel_master_id' => 1,
            'activity_type' => 'TRANSSHIPMENT',
            'notification_date' => '2026-01-01',
            'notification_time' => '00:00:00',
            'assessment_datetime' => '2026-01-01 00:00:00',
        ];
    }

    protected function fetchComplianceSignals(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        return $this->complianceSignals;
    }

    protected function fetchControlSignal(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        return $this->controlSignal;
    }

    protected function fetchWeightSignal(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        return $this->weightSignalFromStoredPercent($this->excessPercent);
    }

    protected function fetchMlWeightSignal(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        if ($this->weightRowCount !== 1) {
            return ['row_count' => $this->weightRowCount, 'has_source' => false, 'raw_value' => null, 'normalized_value' => null, 'unit_hint' => 'percent'];
        }
        return array_merge($this->weightSignalFromStoredPercent($this->excessPercent), [
            'row_count' => 1,
            'weight_evidence' => [
                'source_table' => 'notification_preliminary_weight',
                'source_fields' => [
                    'cc_weight_kg' => 6400.0,
                    'estimated_weight_kg' => 7200.0,
                    'excess_weight_kg' => 800.0,
                    'excess_percent' => $this->excessPercent,
                ],
            ],
        ]);
    }

    protected function fetchConfiguredRuleSignals(array $notification, string $notificationDate, string $assessmentDateTime): array
    {
        return $this->configuredRuleSignals;
    }
}

function build_label(PDO $database, float $excessPercent, array $complianceSignals = [], array $controlSignal = []): array
{
    return (new ControlledRiskLabelBuilder(
        $database,
        $excessPercent,
        $complianceSignals,
        $controlSignal
    ))->build(1);
}

function build_configured_label(PDO $database, float $excessPercent, array $labelRules, int $weightRowCount = 1, array $signals = []): array
{
    return (new ControlledRiskLabelBuilder($database, $excessPercent, [], [], $weightRowCount, $signals))->build(
        1,
        $labelRules,
        'EXCLUDE_FROM_LABELLED_DATASET',
        'EXCLUDE_FROM_LABELLED_DATASET'
    );
}

function add_result(array &$results, string $name, bool $pass, array $actual): void
{
    $results[$name] = [
        'pass' => $pass,
        'actual' => $actual,
    ];
}

$database = Database::connect();
$results = [];

$subOnePercent = build_label($database, 0.8);
add_result(
    $results,
    'A_sub_one_remains_percentage_points',
    (float)$subOnePercent['raw_label_source_value'] === 0.8
        && (float)$subOnePercent['normalized_source_value'] === 0.8
        && (string)$subOnePercent['unit_hint'] === 'percent',
    $subOnePercent
);

$completedLow = build_label($database, 0.8, [], ['total_count' => 1, 'completed_count' => 1]);
add_result($results, 'B_sub_one_completed_control_is_low', $completedLow['label_value'] === 'LOW', $completedLow);

add_result(
    $results,
    'C_sub_one_without_matching_signal_is_unmatched',
    $subOnePercent['label_value'] === null && $subOnePercent['exclusion_reason'] === 'LABEL_RULE_UNMATCHED',
    $subOnePercent
);

$medium = build_label($database, 8.0);
add_result($results, 'D_eight_percent_is_medium', $medium['label_value'] === 'MEDIUM', $medium);

$high = build_label($database, 12.0);
add_result($results, 'E_twelve_percent_is_high', $high['label_value'] === 'HIGH', $high);

$severe = build_label($database, 8.0, ['total_records' => 1, 'legal_violation_count' => 1]);
add_result(
    $results,
    'F_severe_outcome_precedes_weight',
    $severe['label_value'] === 'HIGH' && $severe['matched_rule'] === 'CONFIRMED_SEVERE_OUTCOME',
    $severe
);

$warning = build_label($database, 0.8, ['total_records' => 1, 'warning_like_count' => 1]);
add_result(
    $results,
    'G_warning_behavior_unchanged',
    $warning['label_value'] === 'MEDIUM' && $warning['matched_rule'] === 'CONFIRMED_WARNING_OR_ADMIN_ACTION',
    $warning
);

$zero = build_label($database, 0.0);
add_result(
    $results,
    'H_zero_without_matching_signal_is_unmatched',
    $zero['label_value'] === null && $zero['exclusion_reason'] === 'LABEL_RULE_UNMATCHED',
    $zero
);

$negative = build_label($database, -8.0);
add_result(
    $results,
    'I_negative_without_matching_signal_is_unmatched',
    $negative['label_value'] === null && $negative['exclusion_reason'] === 'LABEL_RULE_UNMATCHED',
    $negative
);

$defaultRules = ['base' => true, 'rb_006_medium' => true, 'rb_006_high' => true];
$configuredLow = build_configured_label($database, 0.8, $defaultRules);
$configuredMedium = build_configured_label($database, 8.0, $defaultRules);
$configuredHigh = build_configured_label($database, 12.0, $defaultRules);
add_result($results, 'J_configured_default_thresholds', $configuredLow['label_value'] === 'LOW' && $configuredMedium['label_value'] === 'MEDIUM' && $configuredHigh['label_value'] === 'HIGH', compact('configuredLow', 'configuredMedium', 'configuredHigh'));

$mediumDisabled = build_configured_label($database, 8.0, ['base' => true, 'rb_006_high' => true]);
add_result($results, 'K_disabled_medium_rule_has_zero_effect', $mediumDisabled['label_value'] === 'LOW', $mediumDisabled);

$highDisabled = build_configured_label($database, 12.0, ['base' => true, 'rb_006_medium' => true]);
add_result($results, 'L_disabled_high_rule_has_zero_effect', $highDisabled['label_value'] === 'LOW', $highDisabled);

$allDisabledSignals = build_configured_label($database, 0.8, ['base' => true], 1, ['dqf_high_count' => 1, 'dqf_warn_count' => 1, 'cc_count' => 2, 'species_count' => 0, 'declared_port_count' => 0]);
add_result($results, 'M_disabled_dqf_cc_species_and_port_rules_have_zero_effect', $allDisabledSignals['label_value'] === 'LOW', $allDisabledSignals);

$missingWeight = build_configured_label($database, 0.8, $defaultRules, 0);
add_result($results, 'N_missing_weight_is_explicitly_excluded', $missingWeight['label_value'] === null && $missingWeight['exclusion_reason'] === 'LABEL_MISSING_WEIGHT_EXCLUDED', $missingWeight);

$ambiguousWeight = build_configured_label($database, 12.0, $defaultRules, 2);
add_result($results, 'O_ambiguous_weight_is_explicitly_excluded', $ambiguousWeight['label_value'] === null && $ambiguousWeight['exclusion_reason'] === 'LABEL_AMBIGUOUS_WEIGHT_EXCLUDED', $ambiguousWeight);

$rb004Only = build_configured_label($database, 0.8, ['base' => true, 'rb_004_context_only' => true]);
add_result($results, 'P_context_only_rule_never_changes_label', $rb004Only['label_value'] === 'LOW' && $rb004Only['matched_rule'] === 'BASE', $rb004Only);

$dqfWarnAndWeightHigh = build_configured_label($database, 12.0, ['base' => true, 'dqf_warn' => true, 'rb_006_high' => true], 1, ['dqf_warn_count' => 1]);
add_result($results, 'Q_dqf_warn_cannot_block_weight_high', $dqfWarnAndWeightHigh['label_value'] === 'HIGH' && $dqfWarnAndWeightHigh['matched_rule'] === 'RB-006_HIGH' && in_array('dqf_warn_detected', $dqfWarnAndWeightHigh['rule_reasons'], true), $dqfWarnAndWeightHigh);

$rb002AndWeightHigh = build_configured_label($database, 12.0, ['base' => true, 'rb_002' => true, 'rb_006_high' => true], 1, ['cc_count' => 2]);
add_result($results, 'R_rb002_cannot_block_weight_high', $rb002AndWeightHigh['label_value'] === 'HIGH' && $rb002AndWeightHigh['matched_rule'] === 'RB-006_HIGH' && in_array('multiple_validated_carriers', $rb002AndWeightHigh['rule_reasons'], true), $rb002AndWeightHigh);

$weightMediumAndDqfHigh = build_configured_label($database, 8.0, ['base' => true, 'rb_006_medium' => true, 'dqf_high' => true], 1, ['dqf_high_count' => 1]);
add_result($results, 'S_dqf_high_wins_over_weight_medium', $weightMediumAndDqfHigh['label_value'] === 'HIGH' && $weightMediumAndDqfHigh['matched_rule'] === 'DQF_HIGH' && in_array('confirmed_weight_difference_gt_5_to_10_percent', $weightMediumAndDqfHigh['rule_reasons'], true), $weightMediumAndDqfHigh);

$multipleMedium = build_configured_label($database, 8.0, ['base' => true, 'dqf_warn' => true, 'rb_002' => true, 'rb_006_medium' => true], 1, ['dqf_warn_count' => 1, 'cc_count' => 2]);
add_result($results, 'T_multiple_medium_rules_remain_medium', $multipleMedium['label_value'] === 'MEDIUM' && $multipleMedium['matched_rule'] === 'DQF_WARN' && count($multipleMedium['rule_reasons']) === 4, $multipleMedium);

$baseOnly = build_configured_label($database, 0.8, ['base' => true]);
add_result($results, 'U_base_only_is_low', $baseOnly['label_value'] === 'LOW' && $baseOnly['matched_rule'] === 'BASE', $baseOnly);

$mediumWithHighDisabled = build_configured_label($database, 12.0, ['base' => true, 'rb_002' => true, 'rb_006_high' => false], 1, ['cc_count' => 2]);
add_result($results, 'V_disabled_high_with_enabled_medium_is_medium', $mediumWithHighDisabled['label_value'] === 'MEDIUM' && $mediumWithHighDisabled['matched_rule'] === 'RB-002', $mediumWithHighDisabled);

$evidenceHigh = build_configured_label($database, 11.1111, $defaultRules);
$highEvidenceFields = $evidenceHigh['weight_evidence']['source_fields'] ?? [];
add_result($results, 'W_high_weight_evidence_preserves_label_and_source_fields', $evidenceHigh['label_value'] === 'HIGH'
    && $evidenceHigh['matched_rule'] === 'RB-006_HIGH'
    && ($highEvidenceFields['cc_weight_kg'] ?? null) === 6400.0
    && ($highEvidenceFields['estimated_weight_kg'] ?? null) === 7200.0
    && ($highEvidenceFields['excess_weight_kg'] ?? null) === 800.0
    && ($highEvidenceFields['excess_percent'] ?? null) === 11.1111, $evidenceHigh);

$evidenceMedium = build_configured_label($database, 8.0, $defaultRules);
$mediumEvidenceFields = $evidenceMedium['weight_evidence']['source_fields'] ?? [];
add_result($results, 'X_medium_weight_evidence_uses_same_structure', $evidenceMedium['label_value'] === 'MEDIUM'
    && $evidenceMedium['matched_rule'] === 'RB-006_MEDIUM'
    && ($mediumEvidenceFields['excess_percent'] ?? null) === 8.0
    && isset($mediumEvidenceFields['cc_weight_kg'], $mediumEvidenceFields['estimated_weight_kg'], $mediumEvidenceFields['excess_weight_kg']), $evidenceMedium);

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode([
    'overall_pass' => $overallPass,
    'results' => $results,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;

exit($overallPass ? 0 : 1);