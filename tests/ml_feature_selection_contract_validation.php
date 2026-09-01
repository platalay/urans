<?php

define('ROOT_PATH', dirname(__DIR__));
require ROOT_PATH . '/private/initialize.php';

class FeatureAvailabilityTestBuilder extends NotificationFeatureBuilder
{
    private array $overrides;

    public function __construct(PDO $database, array $overrides)
    {
        parent::__construct($database);
        $this->overrides = $overrides;
    }

    public function describeFeatures(array $selectedFeatureCodes): array
    {
        $definitions = parent::describeFeatures($selectedFeatureCodes);
        foreach ($definitions as &$definition) {
            $code = (string)($definition['code'] ?? '');
            if (isset($this->overrides[$code])) {
                $definition = array_merge($definition, $this->overrides[$code]);
            }
        }
        unset($definition);

        return $definitions;
    }
}

function normalize_criteria(MLDatasetPackageService $service, array $criteria): array
{
    $method = new ReflectionMethod(MLDatasetPackageService::class, 'normalizeCriteria');
    $method->setAccessible(true);
    return $method->invoke($service, $criteria);
}

function expect_exception(callable $callback, string $expectedCode): bool
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return $exception->getMessage() === $expectedCode;
    }

    return false;
}

function record_result(array &$results, string $name, bool $pass, array $details = []): void
{
    $results[$name] = array_merge(['pass' => $pass], $details);
}

$database = Database::connect();
$service = new MLDatasetPackageService($database);
$baseCriteria = [
    'dataset_source' => 'notification_records',
    'date_from' => '2026-04-10',
    'date_to' => '2026-04-10',
    'country_ids' => [],
    'activity_types' => ['TRANSSHIPMENT'],
    'selected_feature_groups' => ['notification'],
    'minimum_completeness' => 0,
    'missing_policy' => 'KEEP_NULL',
    'preview_limit' => 5,
];

$results = [];

$fullGroupCodes = [
    'activity_type',
    'notification_month',
    'day_of_year',
    'day_of_month',
    'notification_day_of_week',
    'notification_hour',
    'has_vessel_master',
];
$fullGroup = normalize_criteria($service, array_merge($baseCriteria, [
    'selected_feature_codes' => $fullGroupCodes,
]));
record_result($results, 'A_full_group', $fullGroup['selected_feature_codes'] === $fullGroupCodes, [
    'actual' => $fullGroup['selected_feature_codes'],
]);

$partialCodes = ['activity_type', 'day_of_year'];
$partial = normalize_criteria($service, array_merge($baseCriteria, [
    'selected_feature_codes' => $partialCodes,
]));
record_result(
    $results,
    'B_partial_group',
    $partial['selected_feature_codes'] === $partialCodes
        && !in_array('notification_month', $partial['selected_feature_codes'], true),
    ['actual' => $partial['selected_feature_codes']]
);

$multipleGroupCodes = ['activity_type', 'cc_count'];
$multipleGroups = normalize_criteria($service, array_merge($baseCriteria, [
    'selected_feature_groups' => ['notification', 'cc'],
    'selected_feature_codes' => $multipleGroupCodes,
]));
record_result($results, 'C_multiple_groups', $multipleGroups['selected_feature_codes'] === $multipleGroupCodes, [
    'actual' => $multipleGroups['selected_feature_codes'],
]);

record_result($results, 'D_empty_selection', expect_exception(
    static fn() => normalize_criteria($service, array_merge($baseCriteria, ['selected_feature_codes' => []])),
    'ML_FEATURE_SELECTION_REQUIRED'
));

record_result($results, 'E_unknown_feature', expect_exception(
    static fn() => normalize_criteria($service, array_merge($baseCriteria, ['selected_feature_codes' => ['not_in_catalog']])),
    'ML_FEATURE_CODE_UNKNOWN'
));

$inactiveService = new MLDatasetPackageService(
    $database,
    new FeatureAvailabilityTestBuilder($database, ['activity_type' => ['is_active' => false]])
);
record_result($results, 'F_inactive_feature', expect_exception(
    static fn() => normalize_criteria($inactiveService, array_merge($baseCriteria, ['selected_feature_codes' => ['activity_type']])),
    'ML_FEATURE_CODE_UNAVAILABLE'
));

$unavailableService = new MLDatasetPackageService(
    $database,
    new FeatureAvailabilityTestBuilder($database, ['activity_type' => ['unavailable_reason' => 'TEST_UNAVAILABLE']])
);
record_result($results, 'F_unavailable_feature', expect_exception(
    static fn() => normalize_criteria($unavailableService, array_merge($baseCriteria, ['selected_feature_codes' => ['activity_type']])),
    'ML_FEATURE_CODE_UNAVAILABLE'
));

record_result($results, 'G_leakage_only', expect_exception(
    static fn() => normalize_criteria($service, array_merge($baseCriteria, [
        'selected_feature_groups' => ['preliminary_weight'],
        'selected_feature_codes' => ['excess_percent', 'weight_excess_over_5_flag'],
    ])),
    'ML_FEATURE_SELECTION_REQUIRED'
));

$preparationService = new MLDatasetPreparationService($database);
record_result($results, 'G_alternate_service_leakage_only', expect_exception(
    static fn() => $preparationService->prepare(array_merge($baseCriteria, [
        'selected_feature_groups' => ['preliminary_weight'],
        'selected_feature_codes' => ['excess_percent', 'weight_excess_over_5_flag'],
    ])),
    'ML_FEATURE_SELECTION_REQUIRED'
));

parse_str(
    'selected_feature_groups[]=notification&selected_feature_groups[]=cc'
        . '&selected_feature_codes[]=activity_type&selected_feature_codes[]=cc_count',
    $browserRequest
);
$trainSource = file_get_contents(ROOT_PATH . '/public/admin/models/train.php');
$browserEncodingPass = is_array($browserRequest['selected_feature_groups'] ?? null)
    && is_array($browserRequest['selected_feature_codes'] ?? null)
    && ($browserRequest['selected_feature_codes'] ?? []) === $multipleGroupCodes
    && strpos((string)$trainSource, 'traditional: true') === false;
record_result($results, 'H_browser_array_encoding', $browserEncodingPass, [
    'parsed' => $browserRequest,
]);

$legacy = normalize_criteria($service, array_merge($baseCriteria, [
    'selected_feature_groups' => ['cc'],
]));
$expectedLegacyCodes = ['cc_count', 'cc_multiple_flag'];
record_result($results, 'I_legacy_group_only', $legacy['selected_feature_codes'] === $expectedLegacyCodes, [
    'actual' => $legacy['selected_feature_codes'],
]);

record_result($results, 'explicit_scalar_rejected', expect_exception(
    static fn() => normalize_criteria($service, array_merge($baseCriteria, ['selected_feature_codes' => 'activity_type'])),
    'ML_FEATURE_SELECTION_INVALID'
));

$defaultLabelConfig = normalize_criteria($service, array_merge($baseCriteria, [
    'selected_feature_codes' => ['activity_type'],
]));
record_result(
    $results,
    'J_default_label_configuration',
    ($defaultLabelConfig['label_rules']['base'] ?? false) === true
        && ($defaultLabelConfig['label_rules']['rb_006_medium'] ?? false) === true
        && ($defaultLabelConfig['label_rules']['rb_006_high'] ?? false) === true
        && count(array_filter($defaultLabelConfig['label_rules'])) === 3
        && $defaultLabelConfig['missing_weight_policy'] === 'EXCLUDE_FROM_LABELLED_DATASET'
        && $defaultLabelConfig['ambiguous_weight_policy'] === 'EXCLUDE_FROM_LABELLED_DATASET',
    ['label_rules' => $defaultLabelConfig['label_rules']]
);

$customLabelConfig = normalize_criteria($service, array_merge($baseCriteria, [
    'selected_feature_codes' => ['dqf_warn_count', 'activity_type'],
    'label_rule_codes' => ['BASE', 'DQF_WARN'],
    'missing_weight_policy' => 'UNKNOWN',
    'ambiguous_weight_policy' => 'EXCLUDE_FROM_LABELLED_DATASET',
]));
record_result(
    $results,
    'K_custom_label_configuration_and_overlap',
    ($customLabelConfig['label_rules']['base'] ?? false) === true
        && ($customLabelConfig['label_rules']['dqf_warn'] ?? false) === true
        && ($customLabelConfig['label_rules']['rb_006_medium'] ?? true) === false
        && $customLabelConfig['missing_weight_policy'] === 'UNKNOWN'
        && in_array('LABEL_FEATURE_OVERLAP:DQF_WARN:dqf_warn_count', $customLabelConfig['label_feature_overlap_warnings'], true),
    ['warnings' => $customLabelConfig['label_feature_overlap_warnings']]
);

record_result($results, 'L_context_rule_not_selectable', expect_exception(
    static fn() => normalize_criteria($service, array_merge($baseCriteria, [
        'selected_feature_codes' => ['activity_type'],
        'label_rule_codes' => ['BASE', 'RB-004_CONTEXT_ONLY'],
    ])),
    'ML_LABEL_RULE_NOT_SELECTABLE'
));

record_result($results, 'M_unknown_label_rule_rejected', expect_exception(
    static fn() => normalize_criteria($service, array_merge($baseCriteria, [
        'selected_feature_codes' => ['activity_type'],
        'label_rule_codes' => ['BASE', 'NOT_A_RULE'],
    ])),
    'ML_LABEL_RULE_UNKNOWN'
));

record_result($results, 'N_invalid_missing_weight_policy_rejected', expect_exception(
    static fn() => normalize_criteria($service, array_merge($baseCriteria, [
        'selected_feature_codes' => ['activity_type'],
        'missing_weight_policy' => 'NOT_A_POLICY',
    ])),
    'ML_MISSING_WEIGHT_POLICY_INVALID'
));

$weightOverlapConfig = normalize_criteria($service, array_merge($baseCriteria, [
    'selected_feature_groups' => ['notification', 'preliminary_weight'],
    'selected_feature_codes' => ['activity_type', 'excess_percent'],
    'label_rule_codes' => ['BASE', 'RB-006_MEDIUM', 'RB-006_HIGH'],
]));
record_result(
    $results,
    'O_weight_overlap_warns_before_leakage_exclusion',
    !in_array('excess_percent', $weightOverlapConfig['selected_feature_codes'], true)
        && in_array('LABEL_FEATURE_OVERLAP:RB-006_MEDIUM:excess_percent', $weightOverlapConfig['label_feature_overlap_warnings'], true)
        && in_array('LABEL_FEATURE_OVERLAP:RB-006_HIGH:excess_percent', $weightOverlapConfig['label_feature_overlap_warnings'], true),
    ['warnings' => $weightOverlapConfig['label_feature_overlap_warnings']]
);

parse_str(
    'label_rule_codes[]=BASE&label_rule_codes[]=RB-006_MEDIUM&label_rule_codes[]=RB-006_HIGH'
        . '&missing_weight_policy=EXCLUDE_FROM_LABELLED_DATASET'
        . '&ambiguous_weight_policy=EXCLUDE_FROM_LABELLED_DATASET',
    $labelBrowserRequest
);
record_result(
    $results,
    'P_browser_label_rule_array_encoding',
    is_array($labelBrowserRequest['label_rule_codes'] ?? null)
        && count($labelBrowserRequest['label_rule_codes']) === 3,
    ['parsed' => $labelBrowserRequest]
);

record_result($results, 'Q_invalid_ambiguous_weight_policy_rejected', expect_exception(
    static fn() => normalize_criteria($service, array_merge($baseCriteria, [
        'selected_feature_codes' => ['activity_type'],
        'ambiguous_weight_policy' => 'ASSIGN_LOW',
    ])),
    'ML_AMBIGUOUS_WEIGHT_POLICY_INVALID'
));

$overallPass = !in_array(false, array_column($results, 'pass'), true);
echo json_encode([
    'overall_pass' => $overallPass,
    'results' => $results,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;

exit($overallPass ? 0 : 1);