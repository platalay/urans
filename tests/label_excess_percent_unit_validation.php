<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

class ControlledRiskLabelBuilder extends RuleBasedRiskLabelBuilder
{
    private float $excessPercent;
    private array $complianceSignals;
    private array $controlSignal;

    public function __construct(PDO $database, float $excessPercent, array $complianceSignals = [], array $controlSignal = [])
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

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode([
    'overall_pass' => $overallPass,
    'results' => $results,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;

exit($overallPass ? 0 : 1);