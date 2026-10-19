<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';

require_roles(['admin', 'superuser']);

function admin_training_algorithm_label(string $algorithm): string
{
    $normalized = strtolower(trim($algorithm));

    if (in_array($normalized, ['random_forest', 'random forest', 'randomforestclassifier'], true)) {
        return t('admin', 'algorithm_random_forest');
    }

    if (in_array($normalized, ['decision_tree', 'decision tree', 'decisiontreeclassifier'], true)) {
        return t('admin', 'algorithm_decision_tree');
    }

    return $algorithm;
}

function admin_feature_type_hint(string $type): string
{
    $normalized = strtolower(trim($type));

    if ($normalized === 'categorical') {
        return 'Categorical value';
    }

    if ($normalized === 'flag') {
        return 'Binary flag';
    }

    if ($normalized === 'percentage') {
        return 'Percentage value';
    }

    if ($normalized === 'amount') {
        return 'Amount value';
    }

    if ($normalized === 'days') {
        return 'Days-based value';
    }

    return 'Numeric count value';
}

$database = Database::connect();
$registryService = new MLModelRegistryService($database);
$featureBuilder = new NotificationFeatureBuilder($database);

$activeModel = null;
try {
    $activeModel = $registryService->getActiveModelSummary();
} catch (Throwable $e) {
    $activeModel = null;
}

$featureCatalog = require CONFIG_PATH . '/ml_feature_groups.php';
$labelRuleCatalog = require CONFIG_PATH . '/ml_label_rules.php';
$labelDefinitionOptions = (new MLDefinitionRegistryService($database))->approvedLabelOptions();
$supportedCodes = array_flip($featureBuilder->supportedFeatureCodes());
$featureGroups = [];
$totalFeatureCount = 0;

foreach ($featureCatalog as $groupKey => $groupDefinition) {
    $groupFeatures = [];
    foreach (($groupDefinition['features'] ?? []) as $feature) {
        $code = (string)($feature['code'] ?? '');
        if ($code === '' || !isset($supportedCodes[$code])) {
            continue;
        }

        $groupFeatures[] = [
            'code' => $code,
            'label' => t('admin', (string)($feature['label_key'] ?? $code)),
            'label_key' => (string)($feature['label_key'] ?? $code),
            'type' => (string)($feature['type'] ?? 'count'),
            'description' => admin_feature_type_hint((string)($feature['type'] ?? 'count')),
            'help_text' => trim((string)($feature['help_text'] ?? '')),
        ];
    }

    if (empty($groupFeatures)) {
        continue;
    }

    $totalFeatureCount += count($groupFeatures);

    $featureGroups[] = [
        'key' => (string)$groupKey,
        'label' => t('admin', (string)($groupDefinition['label_key'] ?? $groupKey)),
        'label_key' => (string)($groupDefinition['label_key'] ?? $groupKey),
        'description' => trim((string)($groupDefinition['description'] ?? '')),
        'features' => $groupFeatures,
    ];
}

$defaultFromDate = date('Y-01-01');
$defaultToDate = date('Y-m-d');

$page_title = t('admin', 'ml_training');
$show_top_search = false;
$show_notifications = true;
$extra_js = [
    url_for('/assets/sweetalert2/sweetalert2.all.min.js')
];

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>

<style>
.ml-workflow-page .workflow-progress {
    display: flex;
    gap: 0.75rem;
    overflow-x: auto;
    padding-bottom: 0.25rem;
}

.ml-workflow-page .workflow-step-indicator {
    border: 1px solid #dfe3ea;
    border-radius: 0.5rem;
    background: #ffffff;
    padding: 0.65rem;
    min-width: 0;
    flex: 1 1 0;
    min-width: 210px;
    text-align: left;
}

.ml-workflow-page .workflow-step-indicator.is-button {
    cursor: pointer;
}

.ml-workflow-page .workflow-step-indicator.current-step {
    border-color: #0d6efd;
    box-shadow: 0 0 0 0.15rem rgba(13, 110, 253, 0.2);
}

.ml-workflow-page .workflow-step-indicator.locked-step {
    opacity: 0.6;
    cursor: not-allowed;
}

.ml-workflow-page .workflow-step-indicator .state {
    font-size: 0.72rem;
    font-weight: 600;
}

.ml-workflow-page .state-not-started { color: #6c757d; }
.ml-workflow-page .state-in-progress { color: #0c63e4; }
.ml-workflow-page .state-complete { color: #198754; }
.ml-workflow-page .state-warning { color: #b26a00; }
.ml-workflow-page .state-failed { color: #dc3545; }

.ml-workflow-page .workflow-step-card.locked {
    opacity: 0.72;
}

.ml-workflow-page .workflow-step-card .card-body,
.ml-workflow-page .workflow-step-card .card-header,
.ml-workflow-page .workflow-step-card .row,
.ml-workflow-page .workflow-step-card [class*="col-"] {
    min-width: 0;
}

.ml-workflow-page .table-responsive {
    width: 100%;
}

.ml-workflow-page .ml-wrap-text,
.ml-workflow-page code,
.ml-workflow-page pre,
.ml-workflow-page .badge,
.ml-workflow-page .small,
.ml-workflow-page td,
.ml-workflow-page th {
    overflow-wrap: anywhere;
    word-break: break-word;
}

.ml-workflow-page pre {
    white-space: pre-wrap;
}

.ml-workflow-page .feature-group-card {
    border: 1px solid #e5e7eb;
    border-radius: 0.5rem;
}

.ml-workflow-page .feature-group-header {
    background: #f8f9fc;
    border-bottom: 1px solid #e5e7eb;
}

.ml-workflow-page .feature-group-body.collapsed {
    display: none;
}

.ml-workflow-page .feature-group-toggle-btn {
    border: 0;
    background: transparent;
    color: #4f5d75;
    padding: 0.125rem 0.25rem;
}

.ml-workflow-page .feature-group-toggle-icon {
    display: inline-block;
    transition: transform 0.18s ease;
}

.ml-workflow-page .feature-group-toggle-btn[aria-expanded="true"] .feature-group-toggle-icon {
    transform: rotate(180deg);
}

.ml-workflow-page .step1-summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.5rem;
}

.ml-workflow-page .step1-summary-item {
    border: 1px solid #e5e7eb;
    border-radius: 0.5rem;
    padding: 0.5rem 0.65rem;
    background: #fff;
}

.ml-workflow-page .step1-summary-item .label {
    color: #6c757d;
    font-size: 0.75rem;
}

.ml-workflow-page .step1-summary-item .value {
    font-weight: 700;
}

.ml-workflow-page .feature-item {
    border-bottom: 1px dashed #eceef2;
}

.ml-workflow-page .feature-item:last-child {
    border-bottom: 0;
}

.ml-workflow-page .model-compare-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.75rem;
}

.ml-workflow-page .feature-importance-comparison-card {
    grid-column: 1 / -1;
}

@media (max-width: 1199.98px) {
    .ml-workflow-page .workflow-step-indicator {
        min-width: 240px;
    }
}

@media (max-width: 991.98px) {
    .ml-workflow-page .model-compare-grid {
        grid-template-columns: 1fr;
    }

    .ml-workflow-page .step1-summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 575.98px) {
    .ml-workflow-page .step1-summary-grid {
        grid-template-columns: 1fr;
    }
}
</style>

<div class="container-fluid ml-workflow-page">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-0 text-gray-800">Machine Learning Workflow</h1>
            <div class="small text-muted mt-1">Feature Selection → Prepare Dataset → Train Models → Compare and Select Model → Publish and Activate → Validate Prediction</div>
        </div>
        <a href="<?php echo url_for('/admin/models/index.php'); ?>" class="btn btn-secondary btn-sm shadow-sm">Back to Models</a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-body">
            <div id="workflowProgress" class="workflow-progress"></div>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-9">

            <div id="step1Card" class="card shadow mb-4 workflow-step-card">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Step 1: Feature and Dataset Preparation</h6>
                    <span id="step1Badge" class="badge badge-secondary">Not Started</span>
                </div>
                <div class="card-body">
                    <div class="alert alert-info small mb-3" role="note">
                        <div class="font-weight-bold">ใช้หน้านี้เพื่อกำหนดขอบเขตข้อมูลและคุณลักษณะ (Features) สำหรับสร้าง Dataset สำหรับงาน Machine Learning</div>
                        <div class="mt-1">
                            เลือกช่วงข้อมูล ประเทศ ประเภทกิจกรรม และ Feature Groups ที่ระบบรองรับ ระบบจะสร้าง Dataset Run จาก criteria และ feature contract ที่เลือก เพื่อใช้ตรวจสอบและ Train Model ต่อไป
                        </div>
                        <div class="mt-1">
                            <strong>Feature</strong> = ข้อมูลที่ใช้เป็นตัวแปรให้ Model เรียนรู้
                            <strong class="ml-2">Label / Risk Level</strong> = ผล LOW / MEDIUM / HIGH ที่ใช้เป็นคำตอบเป้าหมายในการฝึก Model และมีกระบวนการกำหนดแยกจาก Feature
                        </div>
                    </div>
                    <form id="workflowForm" onsubmit="return false;">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="dataset_source" value="notification_records">

                        <div class="step1-summary-grid mb-3">
                            <div class="step1-summary-item">
                                <div class="label">Total Active Features</div>
                                <div class="value" id="step1TotalActiveFeatures"><?php echo h((string)$totalFeatureCount); ?></div>
                            </div>
                            <div class="step1-summary-item">
                                <div class="label">Selected Features</div>
                                <div class="value" id="step1SelectedFeatures">0</div>
                            </div>
                            <div class="step1-summary-item">
                                <div class="label">Feature Groups</div>
                                <div class="value" id="step1FeatureGroups"><?php echo h((string)count($featureGroups)); ?></div>
                            </div>
                            <div class="step1-summary-item">
                                <div class="label">Current Label</div>
                                <div class="value" id="step1CurrentLabel">RISK_LEVEL (RULE_BASED_RISK)</div>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-3">
                                <label>From Date</label>
                                <input type="date" id="fromDate" name="from_date" class="form-control form-control-sm" value="<?php echo h($defaultFromDate); ?>">
                            </div>
                            <div class="form-group col-md-3">
                                <label>To Date</label>
                                <input type="date" id="toDate" name="to_date" class="form-control form-control-sm" value="<?php echo h($defaultToDate); ?>">
                            </div>
                            <div class="form-group col-md-3">
                                <label>Minimum Completeness</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" name="minimum_completeness" class="form-control" min="0" max="100" step="0.01" value="90">
                                    <div class="input-group-append"><span class="input-group-text">%</span></div>
                                </div>
                            </div>
                            <div class="form-group col-md-3">
                                <label>Missing Data Policy</label>
                                <select name="missing_data_policy" class="form-control form-control-sm">
                                    <option value="KEEP_NULL">KEEP_NULL</option>
                                    <option value="DROP_INCOMPLETE_ROW">DROP_INCOMPLETE_ROW</option>
                                    <option value="ZERO_FOR_COUNT_FLAG">ZERO_FOR_COUNT_FLAG</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-row">
                            <div class="form-group col-md-8">
                                <label>Activity Types</label>
                                <div class="border rounded p-2 small">
                                    <div class="custom-control custom-checkbox custom-control-inline">
                                        <input type="checkbox" class="custom-control-input" name="activity_types[]" id="activityTypeTransshipment" value="TRANSSHIPMENT" checked>
                                        <label class="custom-control-label" for="activityTypeTransshipment">TRANSSHIPMENT</label>
                                    </div>
                                    <div class="custom-control custom-checkbox custom-control-inline">
                                        <input type="checkbox" class="custom-control-input" name="activity_types[]" id="activityTypeLanding" value="LANDING" checked>
                                        <label class="custom-control-label" for="activityTypeLanding">LANDING</label>
                                    </div>
                                    <div class="custom-control custom-checkbox custom-control-inline">
                                        <input type="checkbox" class="custom-control-input" name="activity_types[]" id="activityTypeIceSupply" value="ICE_SUPPLY" checked>
                                        <label class="custom-control-label" for="activityTypeIceSupply">ICE_SUPPLY</label>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group col-md-4">
                                <label>Preview Limit</label>
                                <input type="number" name="preview_limit" class="form-control form-control-sm" min="1" max="20" value="20">
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center mb-2">
                            <button type="button" id="selectAllFeaturesBtn" class="btn btn-outline-primary btn-sm mr-2 mb-2">Select All</button>
                            <button type="button" id="clearAllFeaturesBtn" class="btn btn-outline-secondary btn-sm mr-2 mb-2">Clear All</button>
                            <button type="button" id="expandAllGroupsBtn" class="btn btn-outline-info btn-sm mr-2 mb-2">Expand All</button>
                            <button type="button" id="collapseAllGroupsBtn" class="btn btn-outline-dark btn-sm mr-2 mb-2">Collapse All</button>
                            <div class="small text-muted mb-2">
                                Selected: <strong id="selectedFeatureCount">0</strong> /
                                Total Features: <strong id="totalFeatureCount"><?php echo h((string)$totalFeatureCount); ?></strong> /
                                Groups: <strong id="featureGroupCount"><?php echo h((string)count($featureGroups)); ?></strong>
                            </div>
                        </div>

                        <div id="featureCatalogContainer"></div>

                        <div class="mt-4">
                            <h6 class="font-weight-bold text-gray-800">Label Definition</h6>
                            <div class="border rounded p-3 small mb-3">
                                <div class="form-group mb-2">
                                    <label for="labelDefinitionRef" class="font-weight-bold">Approved version</label>
                                    <select id="labelDefinitionRef" name="label_definition_ref" class="form-control form-control-sm" <?php echo count($labelDefinitionOptions) <= 1 ? 'disabled' : ''; ?>>
                                        <?php foreach ($labelDefinitionOptions as $option) { ?>
                                            <option value="<?php echo h((string)$option['ref']); ?>"><?php echo h((string)$option['code'] . ' ' . (string)$option['version']); ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                                <div id="labelDefinitionSummary" class="text-muted"></div>
                                <div class="mt-2">
                                    <strong>Feature</strong> = variables the model learns from.
                                    <strong class="ml-2">Label Definition</strong> = rules that set LOW, MEDIUM, or HIGH.
                                    <strong class="ml-2">Version</strong> = changed criteria require a new version; existing datasets are unchanged.
                                </div>
                            </div>

                            <h6 class="font-weight-bold text-gray-800">Resolved Rules / Rule Details</h6>
                            <div class="small text-muted mb-2">Rules are resolved from the selected Approved Definition. Dataset preparation still sends the current execution fields for the existing builder path in this UI-only refactor.</div>
                            <div id="labelRuleExecutionInputs" class="d-none" aria-hidden="true">
                                <?php foreach ($labelRuleCatalog as $ruleCode => $ruleDefinition) { ?>
                                    <?php if (!empty($ruleDefinition['default_enabled'])) { ?>
                                        <input type="hidden" class="label-rule-execution-input" name="label_rule_codes[]" value="<?php echo h((string)$ruleCode); ?>" data-rule-key="<?php echo h((string)($ruleDefinition['key'] ?? strtolower(str_replace('-', '_', $ruleCode)))); ?>">
                                    <?php } ?>
                                <?php } ?>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm mb-2">
                                    <thead>
                                        <tr>
                                            <th style="width:180px;">Rule</th>
                                            <th style="width:130px;">Status</th>
                                            <th>Description</th>
                                            <th style="width:260px;">Parameters / Output</th>
                                        </tr>
                                    </thead>
                                    <tbody id="resolvedRulesTableBody"></tbody>
                                </table>
                            </div>

                            <div id="labelFeatureOverlapWarning" class="alert alert-warning small py-2 d-none"></div>

                            <div class="form-row">
                                <div class="form-group col-md-6">
                                    <label for="missingWeightPolicy">Missing Weight Policy</label>
                                    <select id="missingWeightPolicy" name="missing_weight_policy" class="form-control form-control-sm">
                                        <option value="EXCLUDE_FROM_LABELLED_DATASET" selected>EXCLUDE_FROM_LABELLED_DATASET</option>
                                        <option value="UNKNOWN">UNKNOWN</option>
                                        <option value="ASSIGN_LOW">ASSIGN_LOW</option>
                                    </select>
                                </div>
                                <div class="form-group col-md-6">
                                    <label for="ambiguousWeightPolicy">Ambiguous Weight Policy</label>
                                    <select id="ambiguousWeightPolicy" name="ambiguous_weight_policy" class="form-control form-control-sm">
                                        <option value="EXCLUDE_FROM_LABELLED_DATASET" selected>EXCLUDE_FROM_LABELLED_DATASET</option>
                                    </select>
                                    <div class="small text-muted mt-1">Notification 11575 remains quarantined for manual review.</div>
                                </div>
                            </div>
                        </div>

                        <div class="mt-3">
                            <button type="button" id="prepareDatasetBtn" class="btn btn-info btn-lg font-weight-bold px-4">
                                Prepare Dataset
                            </button>
                            <span id="datasetProgressText" class="small text-muted ml-2">Ready to prepare dataset.</span>
                        </div>
                    </form>

                    <div id="datasetSummaryPanel" class="mt-4"></div>
                </div>
            </div>

            <div id="step2Card" class="card shadow mb-4 workflow-step-card locked">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Step 2: Model Training</h6>
                    <span id="step2Badge" class="badge badge-secondary">Not Started</span>
                </div>
                <div class="card-body">
                    <div id="step2LockNotice" class="alert alert-warning small">Step 2 will be enabled when dataset status is READY.</div>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label>Training Mode</label>
                            <select id="trainingMode" class="form-control form-control-sm" disabled>
                                <option value="COMPARE_BOTH" selected>Compare Both Models (recommended)</option>
                                <option value="DECISION_TREE">Decision Tree</option>
                                <option value="RANDOM_FOREST">Random Forest</option>
                            </select>
                        </div>
                        <div class="form-group col-md-2">
                            <label>Train/Test Split</label>
                            <select id="trainSplit" class="form-control form-control-sm" disabled>
                                <option value="80/20">80/20</option>
                                <option value="75/25">75/25</option>
                                <option value="70/30">70/30</option>
                            </select>
                        </div>
                        <div class="form-group col-md-2">
                            <label>Random State</label>
                            <input type="number" id="randomState" class="form-control form-control-sm" value="42" disabled>
                        </div>
                        <div class="form-group col-md-2">
                            <label>Max Depth</label>
                            <input type="number" id="maxDepth" class="form-control form-control-sm" value="20" disabled>
                        </div>
                        <div class="form-group col-md-2">
                            <label>RF Trees</label>
                            <input type="number" id="rfTrees" class="form-control form-control-sm" value="100" min="10" disabled>
                        </div>
                    </div>

                    <div id="trainingDatasetSummary" class="mb-3 small text-muted">Dataset summary will appear here after Step 1 READY.</div>

                    <button type="button" id="startTrainingBtn" class="btn btn-success btn-sm" disabled>Train Models</button>
                    <span id="trainingStatusText" class="small text-muted ml-2">Waiting for dataset.</span>
                </div>
            </div>

            <div id="step3Card" class="card shadow mb-4 workflow-step-card locked">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Step 3: Model Evaluation and Selection</h6>
                    <span id="step3Badge" class="badge badge-secondary">Not Started</span>
                </div>
                <div class="card-body">
                    <div id="step3LockNotice" class="alert alert-warning small">Step 3 will be enabled after at least one model run finishes with READY or READY_WITH_WARNING.</div>
                    <div id="recommendationPanel" class="mb-3"></div>
                    <div id="modelEvaluationPanel" class="model-compare-grid"></div>
                </div>
            </div>

            <div id="step4Card" class="card shadow mb-4 workflow-step-card locked">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Step 4: Publish and Activate</h6>
                    <span id="step4Badge" class="badge badge-secondary">Not Started</span>
                </div>
                <div class="card-body">
                    <div id="step4LockNotice" class="alert alert-warning small">Step 4 will be enabled after selecting a model in Step 3.</div>

                    <div id="selectedModelSummary" class="mb-3"></div>

                    <div class="d-flex flex-wrap">
                        <button type="button" id="registerModelBtn" class="btn btn-outline-primary btn-sm mr-2 mb-2" disabled>Register</button>
                        <button type="button" id="publishModelBtn" class="btn btn-outline-info btn-sm mr-2 mb-2" disabled>Publish</button>
                        <button type="button" id="activateModelBtn" class="btn btn-primary btn-sm mb-2" disabled>Activate</button>
                    </div>

                    <div id="registryStatusPanel" class="small text-muted">Status: Draft</div>
                </div>
            </div>

            <div id="step5Card" class="card shadow mb-4 workflow-step-card locked">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Step 5: Prediction Validation</h6>
                    <span id="step5Badge" class="badge badge-secondary">Not Started</span>
                </div>
                <div class="card-body">
                    <div id="step5LockNotice" class="alert alert-warning small">Step 5 will be enabled when the selected model is active.</div>

                    <div class="form-row">
                        <div class="form-group col-md-3">
                            <label>Port Entry Notification ID</label>
                            <input type="number" id="predictNotificationId" class="form-control form-control-sm" placeholder="e.g. 8535" disabled>
                        </div>
                        <div class="form-group col-md-3">
                            <label>Vessel Name</label>
                            <input type="text" id="predictVesselName" class="form-control form-control-sm" disabled>
                        </div>
                        <div class="form-group col-md-3">
                            <label>Registry Number</label>
                            <input type="text" id="predictRegistryNumber" class="form-control form-control-sm" disabled>
                        </div>
                        <div class="form-group col-md-3">
                            <label>Notification Date</label>
                            <input type="date" id="predictNotificationDate" class="form-control form-control-sm" disabled>
                        </div>
                    </div>

                    <div class="mb-2">
                        <button type="button" id="searchNotificationBtn" class="btn btn-outline-secondary btn-sm" disabled>Search Notification</button>
                    </div>

                    <div id="notificationSearchPanel" class="mb-3"></div>
                    <div id="predictionValidationPanel"></div>
                </div>
            </div>

        </div>

        <div class="col-xl-3">
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Current Active Model</h6>
                </div>
                <div class="card-body" id="activeModelPanel">
                    <?php if ($activeModel !== null) { ?>
                        <div class="small text-muted">Model Run ID</div>
                        <div class="font-weight-bold ml-wrap-text"><?php echo h((string)($activeModel['model_run_id'] ?? '-')); ?></div>
                        <div class="small text-muted mt-2">Algorithm</div>
                        <div class="ml-wrap-text"><?php echo h(admin_training_algorithm_label((string)($activeModel['algorithm_code'] ?? ''))); ?></div>
                        <div class="small text-muted mt-2">Version</div>
                        <div class="ml-wrap-text"><?php echo h((string)($activeModel['version'] ?? '-')); ?></div>
                        <div class="small text-muted mt-2">Activated At</div>
                        <div class="ml-wrap-text"><?php echo h((string)($activeModel['activated_at'] ?? '-')); ?></div>
                    <?php } else { ?>
                        <div class="alert alert-warning mb-0 small">No active model found.</div>
                    <?php } ?>
                </div>
            </div>

            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Feature Availability</h6>
                </div>
                <div class="card-body small">
                    <div>Total implemented selectable features: <strong><?php echo h((string)$totalFeatureCount); ?></strong></div>
                    <div>Feature groups: <strong><?php echo h((string)count($featureGroups)); ?></strong></div>
                    <hr>
                    <div>Recently implemented features included:</div>
                    <ul class="mb-0 pl-3">
                        <li>day_of_year</li>
                        <li>day_of_month</li>
                        <li>is_first_entry</li>
                        <li>last_port_of_entry</li>
                        <li>rejected_count_12m</li>
                        <li>annual_species_diversity</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="labelAuditModal" tabindex="-1" role="dialog" aria-labelledby="labelAuditModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="labelAuditModalTitle">Label Audit</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="btn-group btn-group-sm mb-3" role="group" id="labelAuditFilters">
                    <button type="button" class="btn btn-outline-secondary" data-label="LOW">LOW</button>
                    <button type="button" class="btn btn-outline-secondary" data-label="MEDIUM">MEDIUM</button>
                    <button type="button" class="btn btn-outline-secondary" data-label="HIGH">HIGH</button>
                </div>
                <div id="labelAuditContent" class="small"></div>
                <div class="d-flex justify-content-between align-items-center mt-3">
                    <button type="button" id="labelAuditPrevious" class="btn btn-outline-secondary btn-sm">Previous</button>
                    <span id="labelAuditPageInfo" class="small text-muted"></span>
                    <button type="button" id="labelAuditNext" class="btn btn-outline-secondary btn-sm">Next</button>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>

<script>
$(function () {
    const createRunUrl = <?php echo json_encode(url_for('/admin/models/create_dataset_run.php'), JSON_UNESCAPED_UNICODE); ?>;
    const processDayUrl = <?php echo json_encode(url_for('/admin/models/process_dataset_day.php'), JSON_UNESCAPED_UNICODE); ?>;
    const finalizeRunUrl = <?php echo json_encode(url_for('/admin/models/finalize_dataset_run.php'), JSON_UNESCAPED_UNICODE); ?>;
    const datasetRunStatusUrl = <?php echo json_encode(url_for('/admin/models/dataset_run_status.php'), JSON_UNESCAPED_UNICODE); ?>;
    const labelAuditUrl = <?php echo json_encode(url_for('/admin/models/label_audit.php'), JSON_UNESCAPED_UNICODE); ?>;
    const trainModelUrl = <?php echo json_encode(url_for('/admin/models/train_model.php'), JSON_UNESCAPED_UNICODE); ?>;
    const modelRunStatusUrl = <?php echo json_encode(url_for('/admin/models/model_run_status.php'), JSON_UNESCAPED_UNICODE); ?>;
    const modelResultBundleUrl = <?php echo json_encode(url_for('/admin/models/model_result_bundle.php'), JSON_UNESCAPED_UNICODE); ?>;
    const listModelRunsUrl = <?php echo json_encode(url_for('/admin/models/list_model_runs.php'), JSON_UNESCAPED_UNICODE); ?>;
    const activateModelUrl = <?php echo json_encode(url_for('/admin/models/activate_model.php'), JSON_UNESCAPED_UNICODE); ?>;
    const searchNotificationsUrl = <?php echo json_encode(url_for('/admin/models/search_notifications.php'), JSON_UNESCAPED_UNICODE); ?>;
    const predictNotificationUrl = <?php echo json_encode(url_for('/admin/models/predict_notification.php'), JSON_UNESCAPED_UNICODE); ?>;

    const featureGroups = <?php echo json_encode($featureGroups, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const labelRuleCatalog = <?php echo json_encode($labelRuleCatalog, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const labelDefinitionOptions = <?php echo json_encode($labelDefinitionOptions, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const initialActiveModel = <?php echo json_encode($activeModel, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    const stepState = {
        1: 'NOT_STARTED',
        2: 'NOT_STARTED',
        3: 'NOT_STARTED',
        4: 'NOT_STARTED',
        5: 'NOT_STARTED'
    };

    const stateLabel = {
        NOT_STARTED: 'Not Started',
        IN_PROGRESS: 'In Progress',
        COMPLETE: 'Complete',
        COMPLETE_WITH_WARNING: 'Complete with Warning',
        FAILED: 'Failed'
    };

    let currentDatasetRun = null;
    let latestDatasetSummary = null;
    let selectedFeatureCodes = [];
    let selectedFeatureGroups = [];
    let trainingRuns = {
        DECISION_TREE: null,
        RANDOM_FOREST: null,
    };
    let trainingBundles = {
        DECISION_TREE: null,
        RANDOM_FOREST: null,
    };
    let trainingWarnings = [];
    let selectedModel = null;
    let registryState = 'DRAFT';
    let currentActiveModel = initialActiveModel || null;
    let selectedNotificationId = null;
    let expandedGroupKeys = [];
    let labelAuditState = { label: 'HIGH', page: 1, pageSize: 25, totalRows: 0 };

    const LOCAL_FEATURE_KEY = 'urans_ml_selected_feature_codes';

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/\"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function toText(value) {
        if (value === null || value === undefined || value === '') {
            return '-';
        }
        return String(value);
    }

    function toPercent(value) {
        const number = Number(value);
        if (Number.isNaN(number)) {
            return '-';
        }
        return (number * 100).toFixed(2) + '%';
    }

    function splitToTestSize(split) {
        if (split === '70/30') {
            return 0.30;
        }
        if (split === '75/25') {
            return 0.25;
        }
        return 0.20;
    }

    function stateClass(status) {
        if (status === 'IN_PROGRESS') return 'state-in-progress';
        if (status === 'COMPLETE') return 'state-complete';
        if (status === 'COMPLETE_WITH_WARNING') return 'state-warning';
        if (status === 'FAILED') return 'state-failed';
        return 'state-not-started';
    }

    function setStep(step, status) {
        stepState[step] = status;
        const text = stateLabel[status] || status;
        $('#step' + step + 'Badge').text(text)
            .removeClass('badge-secondary badge-info badge-success badge-warning badge-danger')
            .addClass(status === 'FAILED' ? 'badge-danger' : (status === 'COMPLETE_WITH_WARNING' ? 'badge-warning' : (status === 'COMPLETE' ? 'badge-success' : (status === 'IN_PROGRESS' ? 'badge-info' : 'badge-secondary'))));
        renderProgress();
    }

    function currentStepNumber() {
        if (stepState[1] !== 'COMPLETE' && stepState[1] !== 'COMPLETE_WITH_WARNING') return 1;
        if (stepState[2] !== 'COMPLETE' && stepState[2] !== 'COMPLETE_WITH_WARNING') return 2;
        if (stepState[3] !== 'COMPLETE' && stepState[3] !== 'COMPLETE_WITH_WARNING') return 3;
        if (stepState[4] !== 'COMPLETE' && stepState[4] !== 'COMPLETE_WITH_WARNING') return 4;
        return 5;
    }

    function isStepReviewable(step) {
        return stepState[step] === 'COMPLETE' || stepState[step] === 'COMPLETE_WITH_WARNING' || step <= currentStepNumber();
    }

    function renderProgress() {
        const names = {
            1: 'Features and Dataset',
            2: 'Model Training',
            3: 'Evaluation and Selection',
            4: 'Publish and Activate',
            5: 'Prediction Validation'
        };

        const nowStep = currentStepNumber();
        let html = '';
        [1, 2, 3, 4, 5].forEach(function (step) {
            const canReview = isStepReviewable(step);
            const isCurrent = step === nowStep;
            const classes = ['workflow-step-indicator'];
            if (canReview) {
                classes.push('is-button');
            } else {
                classes.push('locked-step');
            }
            if (isCurrent) {
                classes.push('current-step');
            }

            html += ''
                + '<div class="' + classes.join(' ') + '" data-step-indicator="' + step + '" aria-disabled="' + (!canReview ? 'true' : 'false') + '">'
                + '<div class="small text-muted">Step ' + step + '</div>'
                + '<div class="font-weight-bold ml-wrap-text">' + escapeHtml(names[step]) + '</div>'
                + '<div class="state ' + stateClass(stepState[step]) + '">' + escapeHtml(stateLabel[stepState[step]]) + '</div>'
                + '</div>';
        });

        $('#workflowProgress').html(html);

        $('[data-step-indicator]').off('click').on('click', function () {
            const step = Number($(this).data('step-indicator'));
            if (!isStepReviewable(step)) {
                return;
            }

            const card = $('#step' + step + 'Card');
            if (card.length) {
                $('html, body').animate({ scrollTop: card.offset().top - 90 }, 220);
            }
        });
    }

    function getGroupFeatures(groupKey) {
        const group = featureGroups.find(function (item) { return item.key === groupKey; });
        return group ? group.features : [];
    }

    function isGroupExpanded(groupKey) {
        return expandedGroupKeys.indexOf(groupKey) >= 0;
    }

    function setGroupExpanded(groupKey, expanded) {
        const existing = isGroupExpanded(groupKey);
        if (expanded && !existing) {
            expandedGroupKeys.push(groupKey);
        }
        if (!expanded && existing) {
            expandedGroupKeys = expandedGroupKeys.filter(function (k) { return k !== groupKey; });
        }
    }

    function setAllGroupsExpanded(expanded) {
        expandedGroupKeys = expanded ? featureGroups.map(function (g) { return g.key; }) : [];
    }

    function groupSelectableFeatureCount(groupKey) {
        return $('.feature-checkbox[data-group="' + groupKey + '"]:not(:disabled)').length;
    }

    function groupSelectedFeatureCount(groupKey) {
        return $('.feature-checkbox[data-group="' + groupKey + '"]:checked:not(:disabled)').length;
    }

    function updateGroupHeaderCounters() {
        featureGroups.forEach(function (group) {
            const selected = groupSelectedFeatureCount(group.key);
            const total = groupSelectableFeatureCount(group.key);
            $('#groupCount_' + group.key).text(selected + ' / ' + total + ' selected');
        });
    }

    function renderFeatureCatalog() {
        let html = '';

        featureGroups.forEach(function (group) {
            const groupHeaderId = 'groupHeader_' + group.key;
            const expanded = isGroupExpanded(group.key);
            const collapseClass = expanded ? '' : 'collapsed';
            const bodyId = 'groupBody_' + group.key;
            html += ''
                + '<div class="feature-group-card mb-3">'
                + '<div class="feature-group-header p-2">'
                + '<div class="d-flex align-items-start justify-content-between">'
                + '<div class="custom-control custom-checkbox pr-2">'
                + '<input type="checkbox" class="custom-control-input feature-group-toggle" id="' + escapeHtml(groupHeaderId) + '" data-group="' + escapeHtml(group.key) + '">'
                + '<label class="custom-control-label font-weight-bold" for="' + escapeHtml(groupHeaderId) + '">' + escapeHtml(group.label) + '</label>'
                + '<div class="small text-muted mt-1" id="groupCount_' + escapeHtml(group.key) + '">0 / 0 selected</div>'
                + (group.description ? ('<div class="small text-muted mt-1">' + escapeHtml(group.description) + '</div>') : '')
                + '</div>'
                + '<button type="button" class="feature-group-toggle-btn" data-group-collapse="' + escapeHtml(group.key) + '" aria-expanded="' + (expanded ? 'true' : 'false') + '" aria-controls="' + escapeHtml(bodyId) + '">'
                + '<span class="feature-group-toggle-icon">&#9660;</span>'
                + '</button>'
                + '</div>'
                + '</div>'
                + '<div id="' + escapeHtml(bodyId) + '" class="p-2 feature-group-body ' + collapseClass + '">';

            group.features.forEach(function (feature, idx) {
                const featureId = 'feature_' + group.key + '_' + idx;
                const unavailableReason = feature.unavailable_reason ? String(feature.unavailable_reason) : '';
                const isDisabled = unavailableReason !== '';
                html += ''
                    + '<div class="feature-item py-2">'
                    + '<div class="custom-control custom-checkbox">'
                    + '<input type="checkbox" class="custom-control-input feature-checkbox" id="' + escapeHtml(featureId) + '" data-group="' + escapeHtml(group.key) + '" data-code="' + escapeHtml(feature.code) + '" name="selected_feature_codes[]" value="' + escapeHtml(feature.code) + '" ' + (isDisabled ? 'disabled' : '') + '>'
                    + '<label class="custom-control-label" for="' + escapeHtml(featureId) + '" ' + (feature.help_text ? ('title="' + escapeHtml(feature.help_text) + '"') : '') + '>'
                    + '<span>' + escapeHtml(feature.label) + '</span><br>'
                    + '<span class="small text-muted">' + escapeHtml(feature.code) + '</span>'
                    + '</label>'
                    + '</div>'
                    + '<div class="small text-muted mt-1">' + escapeHtml(feature.description) + (isDisabled ? (' | Disabled: ' + escapeHtml(unavailableReason)) : '') + '</div>'
                    + '</div>';
            });

            html += '</div></div>';
        });

        $('#featureCatalogContainer').html(html);
    }

    function applyFeatureSelectionFromCodes(codes) {
        const codeSet = {};
        (codes || []).forEach(function (code) { codeSet[code] = true; });

        $('.feature-checkbox').each(function () {
            const code = $(this).data('code');
            $(this).prop('checked', !!codeSet[code]);
        });

        syncGroupTogglesFromChildren();
        updateFeatureCounters();
    }

    function syncGroupChildren(groupKey, checked) {
        $('.feature-checkbox[data-group="' + groupKey + '"]:not(:disabled)').prop('checked', checked);
    }

    function syncGroupTogglesFromChildren() {
        $('.feature-group-toggle').each(function () {
            const groupKey = $(this).data('group');
            const groupFeatures = $('.feature-checkbox[data-group="' + groupKey + '"]:not(:disabled)');
            const checkedCount = groupFeatures.filter(':checked').length;
            const allChecked = groupFeatures.length > 0 && checkedCount === groupFeatures.length;
            const noneChecked = checkedCount === 0;

            $(this).prop('checked', allChecked);
            $(this).prop('indeterminate', !allChecked && !noneChecked && groupFeatures.length > 0);
        });

        updateGroupHeaderCounters();
    }

    function collectSelectedFeatures() {
        const codes = [];
        $('.feature-checkbox:checked').each(function () {
            codes.push(String($(this).data('code')));
        });
        return Array.from(new Set(codes));
    }

    function collectSelectedGroups() {
        const groups = [];
        featureGroups.forEach(function (group) {
            const total = $('.feature-checkbox[data-group="' + group.key + '"]').length;
            const checked = $('.feature-checkbox[data-group="' + group.key + '"]:checked').length;
            if (total > 0 && checked === total) {
                groups.push(group.key);
            }
        });
        return groups;
    }

    function collectGroupsWithAnySelection() {
        const groups = [];
        featureGroups.forEach(function (group) {
            const checked = groupSelectedFeatureCount(group.key);
            if (checked > 0) {
                groups.push(group.key);
            }
        });
        return groups;
    }

    function updateFeatureCounters() {
        selectedFeatureCodes = collectSelectedFeatures();
        selectedFeatureGroups = collectSelectedGroups();
        $('#selectedFeatureCount').text(selectedFeatureCodes.length);
        $('#step1SelectedFeatures').text(selectedFeatureCodes.length);
        localStorage.setItem(LOCAL_FEATURE_KEY, JSON.stringify(selectedFeatureCodes));
        updateLabelFeatureOverlapWarning();
    }

    function collectSelectedLabelRuleCodes() {
        const codes = [];
        $('.label-rule-execution-input').each(function () {
            codes.push(String($(this).val()));
        });
        return Array.from(new Set(codes));
    }

    function updateLabelFeatureOverlapWarning() {
        const selectedRules = collectSelectedLabelRuleCodes();
        const selectedFeatures = collectSelectedFeatures();
        const featureSet = {};
        selectedFeatures.forEach(function (code) { featureSet[code] = true; });
        const warnings = [];

        selectedRules.forEach(function (ruleCode) {
            const definition = labelRuleCatalog[ruleCode] || {};
            const overlaps = (definition.overlap_features || []).filter(function (featureCode) {
                return featureSet[featureCode] === true;
            });
            if (overlaps.length) {
                warnings.push(ruleCode + ': ' + overlaps.join(', '));
            }
        });

        const panel = $('#labelFeatureOverlapWarning');
        if (!warnings.length) {
            panel.addClass('d-none').text('');
            return;
        }
        panel.removeClass('d-none').text('Deterministic label/feature overlap warning: ' + warnings.join(' | '));
    }

    function bindFeatureEvents() {
        $('#selectAllFeaturesBtn').off('click').on('click', function () {
            $('.feature-checkbox:not(:disabled), .feature-group-toggle').prop('checked', true);
            $('.feature-group-toggle').prop('indeterminate', false);
            updateFeatureCounters();
            syncGroupTogglesFromChildren();
        });

        $('#clearAllFeaturesBtn').off('click').on('click', function () {
            $('.feature-checkbox:not(:disabled), .feature-group-toggle').prop('checked', false);
            $('.feature-group-toggle').prop('indeterminate', false);
            updateFeatureCounters();
            syncGroupTogglesFromChildren();
        });

        $('#expandAllGroupsBtn').off('click').on('click', function () {
            setAllGroupsExpanded(true);
            $('.feature-group-body').removeClass('collapsed');
            $('[data-group-collapse]').attr('aria-expanded', 'true');
        });

        $('#collapseAllGroupsBtn').off('click').on('click', function () {
            setAllGroupsExpanded(false);
            $('.feature-group-body').addClass('collapsed');
            $('[data-group-collapse]').attr('aria-expanded', 'false');
        });

        $('[data-group-collapse]').off('click').on('click', function (event) {
            event.preventDefault();
            event.stopPropagation();

            const groupKey = String($(this).data('group-collapse'));
            const body = $('#groupBody_' + groupKey);
            const expanded = body.hasClass('collapsed');
            if (expanded) {
                body.removeClass('collapsed');
                $(this).attr('aria-expanded', 'true');
            } else {
                body.addClass('collapsed');
                $(this).attr('aria-expanded', 'false');
            }
            setGroupExpanded(groupKey, expanded);
        });

        $('.feature-group-toggle').off('change').on('change', function () {
            const groupKey = String($(this).data('group'));
            const checked = $(this).is(':checked');
            syncGroupChildren(groupKey, checked);
            $(this).prop('indeterminate', false);
            syncGroupTogglesFromChildren();
            updateFeatureCounters();
        });

        $('.feature-checkbox').off('change').on('change', function () {
            syncGroupTogglesFromChildren();
            updateFeatureCounters();
        });

    }

    function restoreExpandedGroupsFromStorage() {
        expandedGroupKeys = featureGroups.length ? [featureGroups[0].key] : [];
    }

    function restoreFeatureSelectionFromStorage() {
        let savedCodes = [];
        try {
            savedCodes = JSON.parse(localStorage.getItem(LOCAL_FEATURE_KEY) || '[]');
        } catch (e) {
            savedCodes = [];
        }

        if (Array.isArray(savedCodes) && savedCodes.length > 0) {
            applyFeatureSelectionFromCodes(savedCodes);
            return;
        }

        $('.feature-checkbox:not(:disabled), .feature-group-toggle').prop('checked', true);
        $('.feature-group-toggle').prop('indeterminate', false);
        updateFeatureCounters();
        syncGroupTogglesFromChildren();
    }

    function lockStep(step, locked) {
        const card = $('#step' + step + 'Card');
        card.toggleClass('locked', locked);
    }

    function setStep2Enabled(enabled) {
        lockStep(2, !enabled);
        $('#step2LockNotice').toggle(!enabled);
        $('#trainingMode, #trainSplit, #randomState, #maxDepth, #rfTrees, #startTrainingBtn').prop('disabled', !enabled);
    }

    function setStep3Enabled(enabled) {
        lockStep(3, !enabled);
        $('#step3LockNotice').toggle(!enabled);
    }

    function setStep4Enabled(enabled) {
        lockStep(4, !enabled);
        $('#step4LockNotice').toggle(!enabled);
        $('#registerModelBtn').prop('disabled', !enabled);
        $('#publishModelBtn').prop('disabled', true);
        $('#activateModelBtn').prop('disabled', true);
    }

    function setStep5Enabled(enabled) {
        lockStep(5, !enabled);
        $('#step5LockNotice').toggle(!enabled);
        $('#predictNotificationId, #predictVesselName, #predictRegistryNumber, #predictNotificationDate, #searchNotificationBtn').prop('disabled', !enabled);
    }

    function datasetSummaryHtml(summary) {
        const labels = summary.label_distribution || {};
        const created = summary.created_at || summary.started_at || '-';
        const elapsed = summary.elapsed_seconds || summary.total_elapsed_seconds || '-';

        return ''
            + '<div class="table-responsive">'
            + '<table class="table table-bordered table-sm mb-0">'
            + '<tbody>'
            + '<tr><th style="width:260px;">Dataset Run ID</th><td class="ml-wrap-text"><code>' + escapeHtml(toText(summary.dataset_run_id)) + '</code></td></tr>'
            + '<tr><th>Status</th><td>' + escapeHtml(toText(summary.status)) + '</td></tr>'
            + '<tr><th>Date Range</th><td>' + escapeHtml(toText(summary.date_from)) + ' - ' + escapeHtml(toText(summary.date_to)) + '</td></tr>'
            + '<tr><th>Total Rows</th><td>' + escapeHtml(toText(summary.rows_built)) + '</td></tr>'
            + '<tr><th>Total Feature Count</th><td>' + escapeHtml(toText(summary.feature_count || summary.selected_feature_count)) + '</td></tr>'
            + '<tr><th>Label Definition</th><td class="ml-wrap-text">' + escapeHtml(toText(summary.label_definition || 'RISK_LEVEL (RULE_BASED_RISK)')) + '</td></tr>'
            + '<tr><th>Label Distribution</th><td class="ml-wrap-text">'
            + '<button type="button" class="btn btn-outline-success btn-sm label-audit-open" data-label="LOW">LOW=' + escapeHtml(toText(labels.LOW || 0)) + '</button> '
            + '<button type="button" class="btn btn-outline-warning btn-sm label-audit-open" data-label="MEDIUM">MEDIUM=' + escapeHtml(toText(labels.MEDIUM || 0)) + '</button> '
            + '<button type="button" class="btn btn-outline-danger btn-sm label-audit-open" data-label="HIGH">HIGH=' + escapeHtml(toText(labels.HIGH || 0)) + '</button>'
            + '</td></tr>'
            + '<tr><th>Preparation Elapsed Time</th><td>' + escapeHtml(toText(elapsed)) + '</td></tr>'
            + '<tr><th>Created Date/Time</th><td>' + escapeHtml(toText(created)) + '</td></tr>'
            + '</tbody>'
            + '</table>'
            + '</div>';
    }

    function renderLabelAudit(response) {
        const data = response && response.data ? response.data : {};
        labelAuditState.totalRows = Number(data.total_rows || 0);
        if (!data.available) {
            $('#labelAuditContent').html('<div class="alert alert-secondary mb-0">Audit unavailable for this historical Dataset Run. Labels will not be recomputed.</div>');
            $('#labelAuditPageInfo').text('');
            $('#labelAuditPrevious, #labelAuditNext').prop('disabled', true);
            return;
        }
        const rows = Array.isArray(data.rows) ? data.rows : [];
        let html = '<div class="table-responsive"><table class="table table-bordered table-sm"><thead><tr><th>Event ID</th><th>Vessel</th><th>Date</th><th>Final Label</th><th>Winning Rule</th><th></th></tr></thead><tbody>';
        rows.forEach(function (row, index) {
            html += '<tr><td><code>' + escapeHtml(toText(row.notification_id)) + '</code></td><td>' + escapeHtml(toText(row.vessel_name_snapshot || row.vessel_master_id)) + '</td><td>' + escapeHtml(toText(row.assessment_datetime)) + '</td><td>' + escapeHtml(toText(row.final_label)) + '</td><td><code>' + escapeHtml(toText(row.winning_rule)) + '</code></td><td><button type="button" class="btn btn-outline-primary btn-sm label-audit-detail" data-index="' + index + '">Details</button></td></tr>';
        });
        html += rows.length ? '</tbody></table></div>' : '<tr><td colspan="6" class="text-center text-muted">No matching labelled records.</td></tr></tbody></table></div>';
        $('#labelAuditContent').html(html).data('rows', rows);
        const page = Number(data.page || 1);
        const pageSize = Number(data.page_size || labelAuditState.pageSize);
        $('#labelAuditPageInfo').text('Page ' + page + ' of ' + Math.max(1, Math.ceil(labelAuditState.totalRows / pageSize)) + ' (' + labelAuditState.totalRows + ' records)');
        $('#labelAuditPrevious').prop('disabled', page <= 1);
        $('#labelAuditNext').prop('disabled', page * pageSize >= labelAuditState.totalRows);
    }

    function loadLabelAudit() {
        if (!currentDatasetRun) return;
        $('#labelAuditContent').html('<div class="text-muted">Loading persisted audit records...</div>');
        $.ajax({ url: labelAuditUrl, method: 'POST', dataType: 'json', data: { csrf_token: $('input[name="csrf_token"]').val(), dataset_run_id: currentDatasetRun, label: labelAuditState.label, page: labelAuditState.page, page_size: labelAuditState.pageSize } })
            .done(renderLabelAudit)
            .fail(function () { $('#labelAuditContent').html('<div class="alert alert-danger mb-0">Unable to read the persisted audit artifact.</div>'); });
    }

    $(document).on('click', '.label-audit-open', function () {
        labelAuditState.label = String($(this).data('label'));
        labelAuditState.page = 1;
        $('#labelAuditModal').modal('show');
        loadLabelAudit();
    });
    $('#labelAuditFilters').on('click', 'button', function () { labelAuditState.label = String($(this).data('label')); labelAuditState.page = 1; loadLabelAudit(); });
    $('#labelAuditPrevious').on('click', function () { if (labelAuditState.page > 1) { labelAuditState.page--; loadLabelAudit(); } });
    $('#labelAuditNext').on('click', function () { labelAuditState.page++; loadLabelAudit(); });
    $(document).on('click', '.label-audit-detail', function () {
        const rows = $('#labelAuditContent').data('rows') || [];
        const row = rows[Number($(this).data('index'))] || {};
        Swal.fire({ title: 'Label Audit Record', width: 900, html: '<pre class="text-left small mb-0">' + escapeHtml(JSON.stringify(row, null, 2)) + '</pre>' });
    });

    function updateStep2DatasetSummary() {
        if (!latestDatasetSummary) {
            return;
        }

        $('#trainingDatasetSummary').html(''
            + 'Dataset Run ID: <strong class="ml-wrap-text">' + escapeHtml(toText(latestDatasetSummary.dataset_run_id)) + '</strong> | '
            + 'Rows: <strong>' + escapeHtml(toText(latestDatasetSummary.rows_built)) + '</strong> | '
            + 'Features: <strong>' + escapeHtml(toText(latestDatasetSummary.feature_count || latestDatasetSummary.selected_feature_count)) + '</strong> | '
            + 'Label: <strong>' + escapeHtml(toText(latestDatasetSummary.label_definition || 'RISK_LEVEL (RULE_BASED_RISK)')) + '</strong> | '
            + 'Split: <strong>' + escapeHtml($('#trainSplit').val()) + '</strong>'
        );
    }

    function buildDatasetCreatePayload() {
        const selectedCodes = collectSelectedFeatures();
        const selectedGroupsResolved = collectGroupsWithAnySelection();
        const featureCodeSet = {};
        selectedCodes.forEach(function (code) { featureCodeSet[code] = true; });

        if (!selectedCodes.length) {
            return null;
        }

        const selectedGroupsFiltered = selectedGroupsResolved.filter(function (groupKey) {
            const features = getGroupFeatures(groupKey);
            if (!features.length) return false;
            return features.some(function (feature) {
                return featureCodeSet[feature.code] === true;
            });
        });

        const payload = {
            csrf_token: $('input[name="csrf_token"]').val(),
            dataset_source: 'notification_records',
            from_date: $('#fromDate').val(),
            to_date: $('#toDate').val(),
            minimum_completeness: $('input[name="minimum_completeness"]').val(),
            missing_data_policy: $('select[name="missing_data_policy"]').val(),
            preview_limit: $('input[name="preview_limit"]').val(),
            activity_types: [],
            selected_feature_groups: selectedGroupsFiltered,
            selected_feature_codes: selectedCodes,
            label_definition_ref: $('#labelDefinitionRef').val(),
            label_rule_codes: collectSelectedLabelRuleCodes(),
            missing_weight_policy: $('#missingWeightPolicy').val(),
            ambiguous_weight_policy: $('#ambiguousWeightPolicy').val(),
            country_ids: []
        };

        $('input[name="activity_types[]"]:checked').each(function () {
            payload.activity_types.push($(this).val());
        });

        return payload;
    }

    function renderLabelDefinitionSummary() {
        const reference = String($('#labelDefinitionRef').val() || '');
        const definition = labelDefinitionOptions.find(function (option) { return option.ref === reference; });
        if (!definition) {
            $('#labelDefinitionSummary').text('No approved label definition is available.');
            $('#resolvedRulesTableBody').html('<tr><td colspan="4" class="text-muted">No resolved rules available.</td></tr>');
            return;
        }

        const rb006 = (definition.rules || []).find(function (rule) { return String(rule.ref).indexOf('RB-006:') === 0; }) || {};
        const parameters = rb006.parameters || {};
        const ruleSummary = (definition.rules || []).map(function (rule) { return String(rule.ref).replace(':', ' '); }).join(', ');
        const policies = definition.source_policies || {};
        $('#labelDefinitionSummary').html(''
            + '<div><strong>' + escapeHtml(definition.label_code) + '</strong> | Status: ' + escapeHtml(definition.status) + '</div>'
            + '<div>Rules: ' + escapeHtml(ruleSummary) + '</div>'
            + '<div>MEDIUM: &gt;' + escapeHtml(String(parameters.medium_threshold_percent || '')) + '% to &lt;=' + escapeHtml(String(parameters.high_threshold_percent || '')) + '% | HIGH: &gt;' + escapeHtml(String(parameters.high_threshold_percent || '')) + '%</div>'
            + '<div>Missing weight: ' + escapeHtml(String(policies.missing_weight_policy || '').replace(/_/g, ' ')) + ' | Ambiguous weight: ' + escapeHtml(String(policies.ambiguous_weight_policy || '').replace(/_/g, ' ')) + '</div>'
            + '<details class="mt-1"><summary>Governance details</summary>Hash algorithm: ' + escapeHtml(definition.hash_algorithm_version) + '; escalation: ' + escapeHtml(definition.escalation_semantics) + '</details>');
        renderResolvedRulesTable(definition);
        updateLabelFeatureOverlapWarning();
    }

    function renderResolvedRulesTable(definition) {
        const rules = Array.isArray(definition.rules) ? definition.rules : [];
        if (!rules.length) {
            $('#resolvedRulesTableBody').html('<tr><td colspan="4" class="text-muted">No resolved rules available.</td></tr>');
            return;
        }

        let html = '';
        rules.forEach(function (rule) {
            const parameters = rule.parameters && Object.keys(rule.parameters).length ? JSON.stringify(rule.parameters) : '-';
            const output = rule.output_mapping && Object.keys(rule.output_mapping).length ? JSON.stringify(rule.output_mapping) : '-';
            html += '<tr>'
                + '<td><code>' + escapeHtml(toText(rule.ref)) + '</code><div class="small text-muted">' + escapeHtml(toText(rule.name || '')) + '</div></td>'
                + '<td><span class="badge badge-success">' + escapeHtml(toText(rule.status || 'APPROVED')) + '</span></td>'
                + '<td>' + escapeHtml(toText(rule.description || '')) + '</td>'
                + '<td class="small"><div><strong>Parameters:</strong> <code>' + escapeHtml(parameters) + '</code></div><div><strong>Output:</strong> <code>' + escapeHtml(output) + '</code></div></td>'
                + '</tr>';
        });
        $('#resolvedRulesTableBody').html(html);
    }

    function processDatasetLoop(runId, nextDate) {
        if (!nextDate) {
            return $.ajax({
                url: finalizeRunUrl,
                method: 'POST',
                dataType: 'json',
                data: {
                    csrf_token: $('input[name="csrf_token"]').val(),
                    dataset_run_id: runId
                }
            });
        }

        return $.ajax({
            url: processDayUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                csrf_token: $('input[name="csrf_token"]').val(),
                dataset_run_id: runId,
                process_date: nextDate
            }
        }).then(function (response) {
            if (!response || !response.success || !response.data || !response.data.summary) {
                return response;
            }

            const summary = response.data.summary;
            $('#datasetProgressText').text('Processing date: ' + (summary.current_processing_date || nextDate));

            if (summary.status === 'FAILED') {
                return response;
            }

            return processDatasetLoop(runId, summary.next_date || null);
        });
    }

    function prepareDataset() {
        const payload = buildDatasetCreatePayload();
        if (!payload) {
            Swal.fire({ title: 'Feature Selection', text: 'Please select at least one feature.', icon: 'warning' });
            return;
        }
        const selectedGroups = payload.selected_feature_groups || [];

        if (!selectedGroups.length || !(payload.selected_feature_codes || []).length) {
            Swal.fire({ title: 'Feature Selection', text: 'Please select at least one feature.', icon: 'warning' });
            return;
        }

        setStep(1, 'IN_PROGRESS');
        setStep2Enabled(false);
        setStep3Enabled(false);
        setStep4Enabled(false);
        setStep5Enabled(false);

        $('#prepareDatasetBtn').prop('disabled', true);
        $('#datasetProgressText').text('Creating dataset run...');

        $.ajax({
            url: createRunUrl,
            method: 'POST',
            dataType: 'json',
            data: payload
        }).done(function (response) {
            if (!response || !response.success || !response.data || !response.data.summary) {
                setStep(1, 'FAILED');
                $('#datasetProgressText').text('Dataset preparation failed.');
                $('#prepareDatasetBtn').prop('disabled', false);
                return;
            }

            const summary = response.data.summary;
            currentDatasetRun = summary.dataset_run_id || null;
            latestDatasetSummary = summary;

            processDatasetLoop(currentDatasetRun, summary.next_date || null).done(function (finalResponse) {
                const data = (finalResponse && finalResponse.data) ? finalResponse.data : response.data;
                const finalSummary = data.summary || latestDatasetSummary || {};

                latestDatasetSummary = finalSummary;
                $('#datasetSummaryPanel').html(datasetSummaryHtml(finalSummary));

                if (String(finalSummary.status || '').toUpperCase() === 'READY') {
                    setStep(1, 'COMPLETE');
                    setStep2Enabled(true);
                    updateStep2DatasetSummary();
                    $('#datasetProgressText').text('Dataset is READY.');
                } else if (String(finalSummary.status || '').toUpperCase() === 'READY_WITH_WARNING' || String(finalSummary.status || '').toUpperCase() === 'INVALID_LABEL_DISTRIBUTION') {
                    setStep(1, 'COMPLETE_WITH_WARNING');
                    setStep2Enabled(false);
                    $('#datasetProgressText').text('Dataset completed with warning.');
                } else {
                    setStep(1, 'FAILED');
                    setStep2Enabled(false);
                    $('#datasetProgressText').text('Dataset preparation ended with status: ' + toText(finalSummary.status));
                }
            }).fail(function (jqXHR) {
                setStep(1, 'FAILED');
                $('#datasetProgressText').text('Dataset processing failed.');
                Swal.fire({ title: 'Prepare Dataset', text: (jqXHR.responseJSON && jqXHR.responseJSON.error_code) || 'DATASET_PROCESS_FAILED', icon: 'error' });
            }).always(function () {
                $('#prepareDatasetBtn').prop('disabled', false);
            });
        }).fail(function (jqXHR) {
            setStep(1, 'FAILED');
            $('#datasetProgressText').text('Dataset creation failed.');
            $('#prepareDatasetBtn').prop('disabled', false);
            Swal.fire({ title: 'Prepare Dataset', text: (jqXHR.responseJSON && jqXHR.responseJSON.error_code) || 'DATASET_RUN_CREATE_FAILED', icon: 'error' });
        });
    }

    function trainPayload(algorithmCode) {
        return {
            csrf_token: $('input[name="csrf_token"]').val(),
            dataset_run_id: currentDatasetRun,
            algorithm: algorithmCode,
            criterion: 'gini',
            max_depth: $('#maxDepth').val() || '',
            min_samples_split: 2,
            min_samples_leaf: 1,
            test_size: splitToTestSize($('#trainSplit').val()),
            class_weight: algorithmCode === 'RANDOM_FOREST' ? 'balanced' : 'none',
            n_estimators: $('#rfTrees').val() || 100,
            max_features: 'sqrt',
            bootstrap: 'true',
            random_state: $('#randomState').val() || 42
        };
    }

    function pollModelRunUntilDone(modelRunId) {
        return $.Deferred(function (defer) {
            function tick() {
                $.ajax({
                    url: modelRunStatusUrl,
                    method: 'POST',
                    dataType: 'json',
                    data: {
                        csrf_token: $('input[name="csrf_token"]').val(),
                        model_run_id: modelRunId
                    }
                }).done(function (response) {
                    if (!response || !response.success || !response.data || !response.data.summary) {
                        defer.reject('MODEL_STATUS_INVALID');
                        return;
                    }

                    const summary = response.data.summary;
                    const status = String(summary.status || '').toUpperCase();
                    $('#trainingStatusText').text('Model run ' + modelRunId + ': ' + (summary.stage || status));

                    if (status === 'READY' || status === 'READY_WITH_WARNING') {
                        defer.resolve(summary);
                        return;
                    }

                    if (status === 'FAILED' || status === 'INVALID_DATASET' || status === 'INVALID_LABEL_DISTRIBUTION') {
                        defer.reject(status);
                        return;
                    }

                    setTimeout(tick, 1000);
                }).fail(function () {
                    defer.reject('MODEL_STATUS_ERROR');
                });
            }
            tick();
        }).promise();
    }

    function fetchModelBundle(modelRunId) {
        return $.ajax({
            url: modelResultBundleUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                csrf_token: $('input[name="csrf_token"]').val(),
                model_run_id: modelRunId
            }
        });
    }

    function runSingleTraining(algorithmCode) {
        return $.ajax({
            url: trainModelUrl,
            method: 'POST',
            dataType: 'json',
            data: trainPayload(algorithmCode)
        }).then(function (response) {
            if (!response || !response.success || !response.data || !response.data.summary) {
                return $.Deferred().reject('MODEL_RUN_CREATE_FAILED').promise();
            }

            const summary = response.data.summary;
            const modelRunId = summary.model_run_id;
            if (!modelRunId) {
                return $.Deferred().reject('MODEL_RUN_ID_MISSING').promise();
            }

            return pollModelRunUntilDone(modelRunId).then(function (doneSummary) {
                trainingRuns[algorithmCode] = doneSummary;
                return fetchModelBundle(modelRunId).then(function (bundleResponse) {
                    if (!bundleResponse || !bundleResponse.success || !bundleResponse.data) {
                        return $.Deferred().reject('MODEL_RESULT_BUNDLE_FAILED').promise();
                    }
                    trainingBundles[algorithmCode] = bundleResponse.data;
                    return doneSummary;
                });
            });
        });
    }

    function statusBadge(status) {
        const normalized = String(status || '').toUpperCase();
        if (normalized === 'READY') return '<span class="badge badge-success">READY</span>';
        if (normalized === 'READY_WITH_WARNING') return '<span class="badge badge-warning">READY_WITH_WARNING</span>';
        if (normalized === 'FAILED') return '<span class="badge badge-danger">FAILED</span>';
        return '<span class="badge badge-secondary">' + escapeHtml(normalized || '-') + '</span>';
    }

    function importancePercent(row) {
        if (!row) return 0;
        const normalized = Number(row.normalized_percent);
        if (!Number.isNaN(normalized)) return normalized;
        const raw = Number(row.raw_importance || row.importance || 0);
        return Number.isNaN(raw) ? 0 : raw * 100;
    }

    function featureImportanceRows(bundle) {
        const rows = Array.isArray(bundle.feature_importance) ? bundle.feature_importance.slice() : [];
        return rows.sort(function (a, b) {
            const importanceDiff = importancePercent(b) - importancePercent(a);
            if (Math.abs(importanceDiff) > 0.0000001) return importanceDiff;
            return Number(a.training_feature_order || a.rank || 0) - Number(b.training_feature_order || b.rank || 0);
        });
    }

    function featureImportanceTable(rows, limit) {
        const visibleRows = limit ? rows.slice(0, limit) : rows;
        if (!visibleRows.length) {
            return '<div class="small text-muted">Feature importance is not available for this historical model artifact.</div>';
        }

        let html = '<div class="table-responsive"><table class="table table-bordered table-sm mb-2"><thead><tr><th style="width:70px;">Rank</th><th>Feature</th><th style="width:150px;">Importance (%)</th></tr></thead><tbody>';
        visibleRows.forEach(function (row, index) {
            const rank = Number(row.rank || (index + 1));
            const featureCode = toText(row.feature_code || row.base_feature || row.encoded_feature_name || '-');
            const displayName = toText(row.feature_display_name || row.display_feature_name || featureCode);
            const group = toText(row.feature_group || '');
            html += '<tr>'
                + '<td class="text-right">' + escapeHtml(toText(rank)) + '</td>'
                + '<td class="ml-wrap-text"><strong>' + escapeHtml(displayName) + '</strong><div><code>' + escapeHtml(featureCode) + '</code></div>' + (group ? '<div class="small text-muted">' + escapeHtml(group) + '</div>' : '') + '</td>'
                + '<td class="text-right">' + escapeHtml(importancePercent(row).toFixed(2)) + '</td>'
                + '</tr>';
        });
        html += '</tbody></table></div>';
        return html;
    }

    function featureImportanceSection(bundle, algorithmCode) {
        const rows = featureImportanceRows(bundle);
        const collapseId = 'featureImportanceAll_' + algorithmCode;
        const leakageWarnings = Array.isArray(bundle.feature_importance_leakage_warnings) ? bundle.feature_importance_leakage_warnings : [];
        const leakageHtml = leakageWarnings.length
            ? '<div class="alert alert-danger small py-2">Leakage warning: ' + leakageWarnings.map(escapeHtml).join(', ') + '. Do not treat high importance for leakage features as a good model signal.</div>'
            : '';

        return ''
            + '<div class="mt-3">'
            + '<h6 class="font-weight-bold text-gray-800">Feature Importance</h6>'
            + leakageHtml
            + featureImportanceTable(rows, 10)
            + (rows.length > 10 ? '<button class="btn btn-outline-secondary btn-sm" type="button" data-toggle="collapse" data-target="#' + collapseId + '" aria-expanded="false" aria-controls="' + collapseId + '">View all ' + rows.length + ' features</button><div class="collapse mt-2" id="' + collapseId + '">' + featureImportanceTable(rows, 0) + '</div>' : '<div class="small text-muted">Full list contains ' + rows.length + ' features.</div>')
            + '<div class="small text-muted mt-2">Feature Importance shows how much the model used each feature when making splits. It does not mean the feature causes risk, nor does it indicate whether the feature increases or decreases risk.</div>'
            + '<div class="small text-muted">Feature Importance แสดงว่าโมเดลพึ่งพาตัวแปรนั้นมากน้อยเพียงใดในการแบ่งข้อมูล ไม่ได้หมายความว่าตัวแปรนั้นเป็นสาเหตุของความเสี่ยง หรือบอกทิศทางว่าทำให้ความเสี่ยงเพิ่มหรือลด</div>'
            + '</div>';
    }

    function evaluationCard(bundle, algorithmCode) {
        const summary = bundle.summary || {};
        const metrics = bundle.metrics || {};
        const warnings = Array.isArray(summary.warnings) ? summary.warnings : [];
        const trained = Array.isArray(summary.trained_classes) ? summary.trained_classes : [];
        const missing = Array.isArray(summary.missing_classes) ? summary.missing_classes : [];
        const cm = bundle.confusion_matrix || {};
        const cmLabels = Array.isArray(cm.labels) ? cm.labels : [];
        const cmMatrix = Array.isArray(cm.matrix) ? cm.matrix : [];

        const warningHtml = warnings.length ? ('<div class="alert alert-warning small">' + warnings.map(escapeHtml).join(', ') + '</div>') : '<div class="small text-muted">No warnings.</div>';

        let matrixHtml = '<div class="small text-muted">No confusion matrix.</div>';
        if (cmLabels.length && cmMatrix.length) {
            const header = '<tr><th>Actual \\ Predicted</th>' + cmLabels.map(function (label) { return '<th>' + escapeHtml(label) + '</th>'; }).join('') + '</tr>';
            const body = cmLabels.map(function (label, i) {
                const row = Array.isArray(cmMatrix[i]) ? cmMatrix[i] : [];
                return '<tr><th>' + escapeHtml(label) + '</th>' + cmLabels.map(function (_, j) {
                    return '<td class="text-right">' + escapeHtml(toText(row[j])) + '</td>';
                }).join('') + '</tr>';
            }).join('');
            matrixHtml = '<div class="table-responsive"><table class="table table-bordered table-sm"><thead>' + header + '</thead><tbody>' + body + '</tbody></table></div>';
        }

        return ''
            + '<div class="card">'
            + '<div class="card-header py-2"><strong>' + escapeHtml(algorithmCode === 'DECISION_TREE' ? 'Decision Tree' : 'Random Forest') + '</strong></div>'
            + '<div class="card-body">'
            + '<div class="table-responsive"><table class="table table-bordered table-sm">'
            + '<tbody>'
            + '<tr><th style="width:230px;">Model Run ID</th><td class="ml-wrap-text"><code>' + escapeHtml(toText(summary.model_run_id)) + '</code></td></tr>'
            + '<tr><th>Status</th><td>' + statusBadge(summary.status) + '</td></tr>'
            + '<tr><th>Accuracy</th><td>' + escapeHtml(toPercent(metrics.accuracy)) + '</td></tr>'
            + '<tr><th>Macro Precision</th><td>' + escapeHtml(toPercent(metrics.macro_precision || metrics.precision)) + '</td></tr>'
            + '<tr><th>Macro Recall</th><td>' + escapeHtml(toPercent(metrics.macro_recall || metrics.recall)) + '</td></tr>'
            + '<tr><th>Macro F1-score</th><td>' + escapeHtml(toPercent(metrics.macro_f1 || metrics.f1_score)) + '</td></tr>'
            + '<tr><th>Balanced Accuracy</th><td>' + escapeHtml(toPercent(metrics.balanced_accuracy)) + '</td></tr>'
            + '<tr><th>Training Rows</th><td>' + escapeHtml(toText(summary.train_rows || metrics.train_rows)) + '</td></tr>'
            + '<tr><th>Testing Rows</th><td>' + escapeHtml(toText(summary.test_rows || metrics.test_rows)) + '</td></tr>'
            + '<tr><th>Training Elapsed</th><td>' + escapeHtml(toText(metrics.training_time_seconds || summary.training_time_seconds)) + '</td></tr>'
            + '<tr><th>Trained Classes</th><td class="ml-wrap-text">' + escapeHtml(trained.join(', ') || '-') + '</td></tr>'
            + '<tr><th>Missing Expected Class</th><td class="ml-wrap-text">' + escapeHtml(missing.join(', ') || '-') + '</td></tr>'
            + '</tbody>'
            + '</table></div>'
            + warningHtml
            + matrixHtml
            + featureImportanceSection(bundle, algorithmCode)
            + '<button type="button" class="btn btn-outline-primary btn-sm select-model-btn mt-2" data-algorithm="' + escapeHtml(algorithmCode) + '">Select This Model</button>'
            + '</div></div>';
    }

    function featureImportanceComparisonHtml() {
        const dt = trainingBundles.DECISION_TREE;
        const rf = trainingBundles.RANDOM_FOREST;
        if (!dt || !rf) {
            return '';
        }

        const byFeature = {};
        featureImportanceRows(dt).forEach(function (row) {
            const code = toText(row.feature_code || row.base_feature || row.encoded_feature_name || '');
            if (!code) return;
            byFeature[code] = byFeature[code] || { feature_code: code, feature_display_name: row.feature_display_name || row.display_feature_name || code, dt: 0, rf: 0 };
            byFeature[code].dt = importancePercent(row);
        });
        featureImportanceRows(rf).forEach(function (row) {
            const code = toText(row.feature_code || row.base_feature || row.encoded_feature_name || '');
            if (!code) return;
            byFeature[code] = byFeature[code] || { feature_code: code, feature_display_name: row.feature_display_name || row.display_feature_name || code, dt: 0, rf: 0 };
            byFeature[code].rf = importancePercent(row);
        });

        const rows = Object.values(byFeature).sort(function (a, b) {
            const combined = (b.rf + b.dt) - (a.rf + a.dt);
            if (Math.abs(combined) > 0.0000001) return combined;
            return String(a.feature_code).localeCompare(String(b.feature_code));
        });
        if (!rows.length) {
            return '';
        }

        let html = '<div class="card mt-3 feature-importance-comparison-card"><div class="card-header py-2"><strong>Feature Importance Comparison</strong></div><div class="card-body"><div class="table-responsive"><table class="table table-bordered table-sm mb-0"><thead><tr><th>Feature</th><th style="width:150px;">DT Importance</th><th style="width:150px;">RF Importance</th></tr></thead><tbody>';
        rows.forEach(function (row) {
            html += '<tr><td class="ml-wrap-text"><strong>' + escapeHtml(toText(row.feature_display_name)) + '</strong><div><code>' + escapeHtml(toText(row.feature_code)) + '</code></div></td><td class="text-right">' + escapeHtml(row.dt.toFixed(2)) + '%</td><td class="text-right">' + escapeHtml(row.rf.toFixed(2)) + '%</td></tr>';
        });
        html += '</tbody></table></div></div></div>';
        return html;
    }

    function isClassImbalanceDetected() {
        const bundles = [trainingBundles.DECISION_TREE, trainingBundles.RANDOM_FOREST].filter(Boolean);
        return bundles.some(function (bundle) {
            const summary = bundle.summary || {};
            const warnings = Array.isArray(summary.warnings) ? summary.warnings : [];
            return warnings.some(function (warning) {
                const w = String(warning).toUpperCase();
                return w.indexOf('MISSING_EXPECTED_CLASS') >= 0 || w.indexOf('IMBALANCE') >= 0 || w.indexOf('OVERFITTING_GAP') >= 0;
            });
        });
    }

    function macroF1(bundle) {
        const m = (bundle && bundle.metrics) ? bundle.metrics : {};
        const value = Number(m.macro_f1 || m.f1_score || 0);
        return Number.isNaN(value) ? 0 : value;
    }

    function balancedAccuracy(bundle) {
        const m = (bundle && bundle.metrics) ? bundle.metrics : {};
        const value = Number(m.balanced_accuracy || 0);
        return Number.isNaN(value) ? 0 : value;
    }

    function chooseRecommendedModel() {
        const dt = trainingBundles.DECISION_TREE;
        const rf = trainingBundles.RANDOM_FOREST;

        if (!dt && !rf) {
            return null;
        }

        if (dt && !rf) {
            return { algorithm: 'DECISION_TREE', reason: 'Only Decision Tree run is available.' };
        }

        if (!dt && rf) {
            return { algorithm: 'RANDOM_FOREST', reason: 'Only Random Forest run is available.' };
        }

        const imbalance = isClassImbalanceDetected();
        if (imbalance) {
            const dtF1 = macroF1(dt);
            const rfF1 = macroF1(rf);
            if (Math.abs(rfF1 - dtF1) > 0.0001) {
                return {
                    algorithm: rfF1 > dtF1 ? 'RANDOM_FOREST' : 'DECISION_TREE',
                    reason: 'Class imbalance detected. Recommended by higher macro F1-score, not accuracy only.'
                };
            }

            const dtBAcc = balancedAccuracy(dt);
            const rfBAcc = balancedAccuracy(rf);
            return {
                algorithm: rfBAcc >= dtBAcc ? 'RANDOM_FOREST' : 'DECISION_TREE',
                reason: 'Class imbalance detected. Macro F1 tie, using balanced accuracy tie-break.'
            };
        }

        return {
            algorithm: macroF1(rf) >= macroF1(dt) ? 'RANDOM_FOREST' : 'DECISION_TREE',
            reason: 'Recommended by macro F1-score on current run.'
        };
    }

    function renderEvaluationPanel() {
        const dt = trainingBundles.DECISION_TREE;
        const rf = trainingBundles.RANDOM_FOREST;

        let html = '';
        if (dt) {
            html += evaluationCard(dt, 'DECISION_TREE');
        }
        if (rf) {
            html += evaluationCard(rf, 'RANDOM_FOREST');
        }
        html += featureImportanceComparisonHtml();

        $('#modelEvaluationPanel').html(html || '<div class="alert alert-warning">No completed model runs available.</div>');

        const recommendation = chooseRecommendedModel();
        if (recommendation) {
            $('#recommendationPanel').html('<div class="alert alert-info mb-0"><strong>Recommended model:</strong> ' + escapeHtml(recommendation.algorithm) + '<br><span class="small">' + escapeHtml(recommendation.reason) + '</span></div>');
        }

        $('.select-model-btn').off('click').on('click', function () {
            const algorithm = String($(this).data('algorithm'));
            const bundle = trainingBundles[algorithm] || null;
            if (!bundle) {
                return;
            }

            selectedModel = {
                algorithm: algorithm,
                bundle: bundle,
            };

            setStep(3, 'COMPLETE');
            setStep4Enabled(true);
            renderSelectedModelSummary();
            registryState = 'DRAFT';
            renderRegistryStatus();
            $('#publishModelBtn, #activateModelBtn').prop('disabled', true);
        });
    }

    function runTrainingFlow() {
        if (!currentDatasetRun || !latestDatasetSummary || String(latestDatasetSummary.status || '').toUpperCase() !== 'READY') {
            Swal.fire({ title: 'Model Training', text: 'Dataset READY is required.', icon: 'warning' });
            return;
        }

        setStep(2, 'IN_PROGRESS');
        setStep3Enabled(false);
        setStep4Enabled(false);
        setStep5Enabled(false);

        trainingRuns = { DECISION_TREE: null, RANDOM_FOREST: null };
        trainingBundles = { DECISION_TREE: null, RANDOM_FOREST: null };

        $('#startTrainingBtn').prop('disabled', true);
        $('#trainingStatusText').text('Starting model training...');

        const mode = $('#trainingMode').val();
        let chain;

        if (mode === 'DECISION_TREE') {
            chain = runSingleTraining('DECISION_TREE');
        } else if (mode === 'RANDOM_FOREST') {
            chain = runSingleTraining('RANDOM_FOREST');
        } else {
            chain = runSingleTraining('DECISION_TREE').then(function () {
                return runSingleTraining('RANDOM_FOREST');
            });
        }

        chain.done(function () {
            const hasReady = !!trainingBundles.DECISION_TREE || !!trainingBundles.RANDOM_FOREST;
            if (hasReady) {
                setStep(2, 'COMPLETE');
                setStep3Enabled(true);
                setStep(3, 'IN_PROGRESS');
                renderEvaluationPanel();
                $('#trainingStatusText').text('Training completed. Review Step 3 for selection.');
            } else {
                setStep(2, 'FAILED');
                $('#trainingStatusText').text('No completed model run available.');
            }
        }).fail(function (errorCode) {
            setStep(2, 'FAILED');
            setStep3Enabled(false);
            $('#trainingStatusText').text('Training failed: ' + toText(errorCode));
            Swal.fire({ title: 'Model Training', text: toText(errorCode), icon: 'error' });
        }).always(function () {
            $('#startTrainingBtn').prop('disabled', false);
        });
    }

    function renderSelectedModelSummary() {
        if (!selectedModel || !selectedModel.bundle) {
            $('#selectedModelSummary').html('<div class="small text-muted">No selected model.</div>');
            return;
        }

        const bundle = selectedModel.bundle;
        const summary = bundle.summary || {};
        const metrics = bundle.metrics || {};

        const warningStatus = String(summary.status || '').toUpperCase() === 'READY_WITH_WARNING' ? 'Ready with Warning' : (summary.status || '-');

        $('#selectedModelSummary').html(''
            + '<div class="table-responsive">'
            + '<table class="table table-bordered table-sm mb-0">'
            + '<tbody>'
            + '<tr><th style="width:240px;">Model Run ID</th><td class="ml-wrap-text"><code>' + escapeHtml(toText(summary.model_run_id)) + '</code></td></tr>'
            + '<tr><th>Algorithm</th><td>' + escapeHtml(toText(selectedModel.algorithm)) + '</td></tr>'
            + '<tr><th>Dataset Run ID</th><td class="ml-wrap-text"><code>' + escapeHtml(toText(summary.dataset_run_id || currentDatasetRun)) + '</code></td></tr>'
            + '<tr><th>Feature Count</th><td>' + escapeHtml(toText(summary.encoded_feature_count || latestDatasetSummary.feature_count)) + '</td></tr>'
            + '<tr><th>Label</th><td>' + escapeHtml(toText(latestDatasetSummary.label_definition || 'RISK_LEVEL (RULE_BASED_RISK)')) + '</td></tr>'
            + '<tr><th>Evaluation Result</th><td>Accuracy=' + escapeHtml(toPercent(metrics.accuracy)) + ', Macro F1=' + escapeHtml(toPercent(metrics.macro_f1 || metrics.f1_score)) + '</td></tr>'
            + '<tr><th>Warning Status</th><td>' + escapeHtml(warningStatus) + '</td></tr>'
            + '<tr><th>Model Version</th><td class="ml-wrap-text"><code>' + escapeHtml(toText(summary.version || summary.model_version || '-')) + '</code></td></tr>'
            + '</tbody>'
            + '</table>'
            + '</div>'
        );
    }

    function renderRegistryStatus() {
        const textMap = {
            DRAFT: 'Draft',
            REGISTERED: 'Registered',
            PUBLISHED: 'Published',
            ACTIVE: 'Active',
            READY_WITH_WARNING: 'Ready with Warning',
            FAILED: 'Failed'
        };

        const statusText = textMap[registryState] || registryState;
        $('#registryStatusPanel').html('Status: <strong>' + escapeHtml(statusText) + '</strong>');
    }

    function registerSelectedModel() {
        if (!selectedModel || !selectedModel.bundle) {
            Swal.fire({ title: 'Register', text: 'Please select model from Step 3.', icon: 'warning' });
            return;
        }

        registryState = 'REGISTERED';
        renderRegistryStatus();
        $('#publishModelBtn').prop('disabled', false);
        $('#activateModelBtn').prop('disabled', true);
        setStep(4, 'IN_PROGRESS');
    }

    function publishSelectedModel() {
        if (registryState !== 'REGISTERED') {
            Swal.fire({ title: 'Publish', text: 'Register model first.', icon: 'warning' });
            return;
        }

        const status = String((selectedModel.bundle.summary || {}).status || '').toUpperCase();
        if (status !== 'READY' && status !== 'READY_WITH_WARNING') {
            registryState = 'FAILED';
            renderRegistryStatus();
            setStep(4, 'FAILED');
            Swal.fire({ title: 'Publish', text: 'Only READY or READY_WITH_WARNING model can be published.', icon: 'error' });
            return;
        }

        registryState = 'PUBLISHED';
        renderRegistryStatus();
        $('#activateModelBtn').prop('disabled', false);
    }

    function activateSelectedModel() {
        if (!selectedModel || !selectedModel.bundle) {
            return;
        }

        if (registryState !== 'PUBLISHED') {
            Swal.fire({ title: 'Activate', text: 'Publish model first.', icon: 'warning' });
            return;
        }

        const modelRunId = (selectedModel.bundle.summary || {}).model_run_id;
        if (!modelRunId) {
            Swal.fire({ title: 'Activate', text: 'Model run ID is missing.', icon: 'error' });
            return;
        }

        $('#activateModelBtn').prop('disabled', true);

        $.ajax({
            url: activateModelUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                csrf_token: $('input[name="csrf_token"]').val(),
                model_run_id: modelRunId
            }
        }).done(function (response) {
            if (!response || !response.success || !response.data) {
                registryState = 'FAILED';
                renderRegistryStatus();
                setStep(4, 'FAILED');
                $('#activateModelBtn').prop('disabled', false);
                Swal.fire({ title: 'Activate', text: (response && response.error_code) || 'MODEL_ACTIVATION_FAILED', icon: 'error' });
                return;
            }

            currentActiveModel = response.data;
            registryState = String((selectedModel.bundle.summary || {}).status || '').toUpperCase() === 'READY_WITH_WARNING' ? 'READY_WITH_WARNING' : 'ACTIVE';
            renderRegistryStatus();

            if (registryState === 'READY_WITH_WARNING') {
                setStep(4, 'COMPLETE_WITH_WARNING');
            } else {
                setStep(4, 'COMPLETE');
            }

            setStep5Enabled(true);
            setStep(5, 'IN_PROGRESS');

            $('#activeModelPanel').html(''
                + '<div class="small text-muted">Model Run ID</div><div class="font-weight-bold ml-wrap-text">' + escapeHtml(toText(response.data.model_run_id)) + '</div>'
                + '<div class="small text-muted mt-2">Algorithm</div><div class="ml-wrap-text">' + escapeHtml(toText(response.data.algorithm_code || response.data.algorithm)) + '</div>'
                + '<div class="small text-muted mt-2">Version</div><div class="ml-wrap-text">' + escapeHtml(toText(response.data.version)) + '</div>'
                + '<div class="small text-muted mt-2">Warnings</div><div class="ml-wrap-text">' + escapeHtml(Array.isArray(response.data.warnings) ? response.data.warnings.join(', ') : '-') + '</div>'
            );

            Swal.fire({ title: 'Activate', text: 'Model activated successfully.', icon: 'success' });
        }).fail(function (jqXHR) {
            registryState = 'FAILED';
            renderRegistryStatus();
            setStep(4, 'FAILED');
            $('#activateModelBtn').prop('disabled', false);
            Swal.fire({ title: 'Activate', text: (jqXHR.responseJSON && jqXHR.responseJSON.error_code) || 'MODEL_ACTIVATION_FAILED', icon: 'error' });
        });
    }

    function renderNotificationSearchResult(rows) {
        if (!rows.length) {
            $('#notificationSearchPanel').html('<div class="alert alert-warning small">No notification found.</div>');
            return;
        }

        const tableRows = rows.map(function (row, index) {
            return ''
                + '<tr>'
                + '<td><input type="radio" name="notificationPick" value="' + escapeHtml(toText(row.notification_id)) + '" ' + (index === 0 ? 'checked' : '') + '></td>'
                + '<td>' + escapeHtml(toText(row.notification_id)) + '</td>'
                + '<td>' + escapeHtml(toText(row.vessel_name)) + '</td>'
                + '<td>' + escapeHtml(toText(row.registry_number)) + '</td>'
                + '<td>' + escapeHtml(toText(row.assessment_datetime)) + '</td>'
                + '</tr>';
        }).join('');

        $('#notificationSearchPanel').html(''
            + '<div class="table-responsive">'
            + '<table class="table table-bordered table-sm mb-0">'
            + '<thead><tr><th></th><th>Notification ID</th><th>Vessel Name</th><th>Registry Number</th><th>Assessment Datetime</th></tr></thead>'
            + '<tbody>' + tableRows + '</tbody>'
            + '</table>'
            + '</div>'
            + '<button type="button" id="validatePredictionBtn" class="btn btn-success btn-sm mt-2">Validate Prediction</button>'
        );

        selectedNotificationId = Number(rows[0].notification_id || 0);

        $('input[name="notificationPick"]').off('change').on('change', function () {
            selectedNotificationId = Number($(this).val() || 0);
        });

        $('#validatePredictionBtn').off('click').on('click', function () {
            validatePrediction();
        });
    }

    function searchNotifications() {
        $.ajax({
            url: searchNotificationsUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                csrf_token: $('input[name="csrf_token"]').val(),
                notification_id: $('#predictNotificationId').val(),
                vessel_name: $('#predictVesselName').val(),
                registry_number: $('#predictRegistryNumber').val(),
                notification_date: $('#predictNotificationDate').val(),
                limit: 20
            }
        }).done(function (response) {
            const rows = (response && response.success && response.data && Array.isArray(response.data.rows)) ? response.data.rows : [];
            renderNotificationSearchResult(rows);
        }).fail(function (jqXHR) {
            Swal.fire({ title: 'Search Notification', text: (jqXHR.responseJSON && jqXHR.responseJSON.error_code) || 'NOTIFICATION_SEARCH_FAILED', icon: 'error' });
        });
    }

    function arrayFromAny(value) {
        return Array.isArray(value) ? value : [];
    }

    function validatePrediction() {
        const modelRunId = currentActiveModel && currentActiveModel.model_run_id
            ? currentActiveModel.model_run_id
            : (selectedModel && selectedModel.bundle && selectedModel.bundle.summary ? selectedModel.bundle.summary.model_run_id : '');

        if (!modelRunId) {
            Swal.fire({ title: 'Prediction Validation', text: 'Active model is required.', icon: 'warning' });
            return;
        }

        if (!selectedNotificationId) {
            Swal.fire({ title: 'Prediction Validation', text: 'Please select a notification.', icon: 'warning' });
            return;
        }

        $.ajax({
            url: predictNotificationUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                csrf_token: $('input[name="csrf_token"]').val(),
                model_run_id: modelRunId,
                notification_id: selectedNotificationId
            }
        }).done(function (response) {
            if (!response || !response.success || !response.data) {
                Swal.fire({ title: 'Prediction Validation', text: (response && response.error_code) || 'PREDICTION_FAILED', icon: 'error' });
                return;
            }

            const payload = response.data;
            const prediction = payload.prediction || {};
            const diagnostics = payload.contract_diagnostics || {};
            const missingExpected = arrayFromAny(diagnostics.missing_in_model_expected_features || diagnostics.missing_in_expected_features);
            const missingRaw = arrayFromAny(diagnostics.missing_in_raw_features || diagnostics.missing_raw_features);
            const hasMissing = missingExpected.length > 0 || missingRaw.length > 0;
            const pass = !hasMissing && !!prediction.predicted_label;

            let probabilityText = '-';
            if (prediction.class_probabilities && typeof prediction.class_probabilities === 'object') {
                probabilityText = Object.keys(prediction.class_probabilities).map(function (label) {
                    const value = Number(prediction.class_probabilities[label] || 0);
                    return label + '=' + (value * 100).toFixed(2) + '%';
                }).join(', ');
            }

            $('#predictionValidationPanel').html(''
                + '<div class="card">'
                + '<div class="card-body">'
                + '<div class="table-responsive">'
                + '<table class="table table-bordered table-sm">'
                + '<tbody>'
                + '<tr><th style="width:250px;">Active Model Version</th><td class="ml-wrap-text"><code>' + escapeHtml(toText(currentActiveModel && currentActiveModel.version ? currentActiveModel.version : '-')) + '</code></td></tr>'
                + '<tr><th>Notification Reference</th><td class="ml-wrap-text"><code>' + escapeHtml(toText(selectedNotificationId)) + '</code></td></tr>'
                + '<tr><th>Feature-Contract Validation</th><td>' + escapeHtml(hasMissing ? 'HAS_MISSING_FEATURE' : 'VALID') + '</td></tr>'
                + '<tr><th>Feature Count Received</th><td>' + escapeHtml(toText(diagnostics.feature_count_received || diagnostics.total_received_features || '-')) + '</td></tr>'
                + '<tr><th>Predicted Class</th><td><strong>' + escapeHtml(toText(prediction.predicted_label)) + '</strong></td></tr>'
                + '<tr><th>Probability / Model Score</th><td class="ml-wrap-text">' + escapeHtml(probabilityText) + '</td></tr>'
                + '<tr><th>Validation Status</th><td>' + (pass ? '<span class="badge badge-success">PASS</span>' : '<span class="badge badge-danger">FAIL</span>') + '</td></tr>'
                + '<tr><th>Missing Feature Errors</th><td class="ml-wrap-text">Expected: ' + escapeHtml(missingExpected.join(', ') || '-') + ' | Raw: ' + escapeHtml(missingRaw.join(', ') || '-') + '</td></tr>'
                + '</tbody>'
                + '</table>'
                + '</div>'
                + '<button type="button" class="btn btn-outline-secondary btn-sm" data-toggle="collapse" data-target="#predictionDiagnosticsPanel">Show Diagnostics JSON</button>'
                + '<div class="collapse mt-2" id="predictionDiagnosticsPanel"><pre class="mb-0">' + escapeHtml(JSON.stringify(diagnostics, null, 2)) + '</pre></div>'
                + '</div>'
                + '</div>'
            );

            setStep(5, pass ? 'COMPLETE' : 'FAILED');
        }).fail(function (jqXHR) {
            Swal.fire({ title: 'Prediction Validation', text: (jqXHR.responseJSON && jqXHR.responseJSON.error_code) || 'PREDICTION_FAILED', icon: 'error' });
            setStep(5, 'FAILED');
        });
    }

    function hydrateFromLatestDatasetRun() {
        $.ajax({
            url: datasetRunStatusUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                csrf_token: $('input[name="csrf_token"]').val(),
                dataset_run_id: ''
            }
        }).done(function (response) {
            if (!response || !response.success || !response.data || !response.data.summary) {
                return;
            }

            const summary = response.data.summary;
            latestDatasetSummary = summary;
            currentDatasetRun = summary.dataset_run_id || null;
            $('#datasetSummaryPanel').html(datasetSummaryHtml(summary));

            const selectedCodesFromRun = Array.isArray(summary.selected_feature_codes) ? summary.selected_feature_codes : [];
            const selectedGroupsFromRun = Array.isArray(summary.selected_feature_groups) ? summary.selected_feature_groups : [];
            if (selectedCodesFromRun.length) {
                applyFeatureSelectionFromCodes(selectedCodesFromRun);
            } else if (selectedGroupsFromRun.length) {
                const codes = [];
                selectedGroupsFromRun.forEach(function (groupKey) {
                    getGroupFeatures(groupKey).forEach(function (feature) {
                        codes.push(feature.code);
                    });
                });
                applyFeatureSelectionFromCodes(codes);
            }

            if (summary.missing_weight_policy) {
                $('#missingWeightPolicy').val(String(summary.missing_weight_policy));
            }
            if (summary.ambiguous_weight_policy) {
                $('#ambiguousWeightPolicy').val(String(summary.ambiguous_weight_policy));
            }
            if (summary.label_definition_ref && labelDefinitionOptions.some(function (option) { return option.ref === String(summary.label_definition_ref); })) {
                $('#labelDefinitionRef').val(String(summary.label_definition_ref));
                renderLabelDefinitionSummary();
            }
            updateLabelFeatureOverlapWarning();

            const status = String(summary.status || '').toUpperCase();
            if (status === 'READY') {
                setStep(1, 'COMPLETE');
                setStep2Enabled(true);
                updateStep2DatasetSummary();
            } else if (status === 'READY_WITH_WARNING' || status === 'INVALID_LABEL_DISTRIBUTION') {
                setStep(1, 'COMPLETE_WITH_WARNING');
            } else if (status === 'FAILED') {
                setStep(1, 'FAILED');
            }
        });
    }

    function hydrateModelRunsIfAny() {
        if (!currentDatasetRun) {
            return;
        }

        $.ajax({
            url: listModelRunsUrl,
            method: 'POST',
            dataType: 'json',
            data: {
                csrf_token: $('input[name="csrf_token"]').val(),
                dataset_run_id: currentDatasetRun,
                limit: 100
            }
        }).done(function (response) {
            const rows = (response && response.success && response.data && Array.isArray(response.data.rows)) ? response.data.rows : [];
            if (!rows.length) {
                return;
            }

            const latestDt = rows.find(function (row) { return String(row.algorithm_code || '') === 'DECISION_TREE'; });
            const latestRf = rows.find(function (row) { return String(row.algorithm_code || '') === 'RANDOM_FOREST'; });

            const promises = [];
            if (latestDt && (String(latestDt.status || '').toUpperCase() === 'READY' || String(latestDt.status || '').toUpperCase() === 'READY_WITH_WARNING')) {
                promises.push(fetchModelBundle(latestDt.model_run_id).then(function (resp) { if (resp && resp.success) trainingBundles.DECISION_TREE = resp.data; }));
            }
            if (latestRf && (String(latestRf.status || '').toUpperCase() === 'READY' || String(latestRf.status || '').toUpperCase() === 'READY_WITH_WARNING')) {
                promises.push(fetchModelBundle(latestRf.model_run_id).then(function (resp) { if (resp && resp.success) trainingBundles.RANDOM_FOREST = resp.data; }));
            }

            if (promises.length) {
                $.when.apply($, promises).always(function () {
                    setStep(2, 'COMPLETE');
                    setStep3Enabled(true);
                    setStep(3, 'IN_PROGRESS');
                    renderEvaluationPanel();
                });
            }
        });
    }

    $('#prepareDatasetBtn').on('click', prepareDataset);
    $('#startTrainingBtn').on('click', runTrainingFlow);
    $('#registerModelBtn').on('click', registerSelectedModel);
    $('#publishModelBtn').on('click', publishSelectedModel);
    $('#activateModelBtn').on('click', activateSelectedModel);
    $('#searchNotificationBtn').on('click', searchNotifications);
    $('#trainSplit').on('change', updateStep2DatasetSummary);
    $('#labelDefinitionRef').on('change', renderLabelDefinitionSummary);

    renderProgress();
    renderLabelDefinitionSummary();
    restoreExpandedGroupsFromStorage();
    renderFeatureCatalog();
    bindFeatureEvents();
    restoreFeatureSelectionFromStorage();
    syncGroupTogglesFromChildren();
    renderRegistryStatus();

    setStep2Enabled(false);
    setStep3Enabled(false);
    setStep4Enabled(false);
    setStep5Enabled(false);

    hydrateFromLatestDatasetRun();
    setTimeout(hydrateModelRunsIfAny, 600);
});
</script>
