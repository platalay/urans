<?php
define('ROOT_PATH', dirname(__DIR__, 3));
require_once ROOT_PATH . '/private/initialize.php';
require_once ROOT_PATH . '/private/shared/vessel_risk_reason.php';
require_role(['superuser']);

$group = 'vessel_risk_configuration';
$tr = static function ($key) use ($group) { return t($group, $key); };
$errors = [];
$notice = '';
$versions = [];
$selected = null;
$history = [];
$run = null;
$baseline = null;
$service = null;
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$runId = filter_input(INPUT_GET, 'run', FILTER_VALIDATE_INT) ?: 0;
$payload = null;
$httpStatus = 200;
$allowRead = true;
$codes = ['P01','P02','P03','P04','P05','P06','P07','P08','P09'];
$errorLabels = [
    'Configuration version not found'=>'error_version_not_found',
    'Only published versions can be archived'=>'error_archive_published',
    'Cannot archive active version without successor'=>'error_archive_active',
    'Duplicate effective start'=>'error_duplicate_start',
    'Active superuser required'=>'error_active_superuser',
    'Active superuser required.'=>'error_active_superuser',
    'Timestamp must include seconds and UTC offset'=>'error_timestamp_offset',
    'Invalid timestamp'=>'error_timestamp',
    'Publication cannot be backdated'=>'error_backdated',
    'Vessel Risk baseline date is required'=>'error_baseline_required',
    'Vessel Risk baseline date cannot follow effective date'=>'error_baseline_after_effective',
    'Preview mode, explicit timezone and change reason are required.'=>'error_preview_input',
    'Future assessment reference is not permitted.'=>'error_future_reference',
    'Preview requires a Draft configuration.'=>'error_preview_draft',
    'Preview limit is 500 vessels; a bounded batch workflow is required for larger fleets.'=>'error_preview_limit',
    'Collapsed percentile cutpoints cannot be applied.'=>'collapsed_thresholds',
    'No eligible percentile thresholds to apply.'=>'no_eligible_thresholds',
];
if (!is_post_request() && isset($_SESSION['vessel_risk_configuration_notice'])) {
    $notice = $_SESSION['vessel_risk_configuration_notice'];
    unset($_SESSION['vessel_risk_configuration_notice']);
}

$handleError = static function (Throwable $e) use (&$errors, &$httpStatus, &$runId, $tr, $errorLabels) {
    if ($e instanceof VesselRiskPreviewFailure) {
        $httpStatus = 500;
        $runId = $e->runId;
        $errors[] = $tr('preview_failed') . ' #' . $runId;
    } elseif ($e instanceof PDOException && in_array((string) $e->getCode(), ['42S02', '42S22', '42P01'], true)) {
        $httpStatus = 503;
        $errors[] = $tr('migration');
    } elseif ($e instanceof InvalidArgumentException && $e->getMessage() === $tr('csrf')) {
        $httpStatus = 400;
        $errors[] = $tr('csrf');
    } elseif (($e instanceof DomainException && $e->getMessage() === 'Preview is stale or does not belong to this Draft.') ||
        ($e instanceof RuntimeException && $e->getMessage() === 'Draft status or revision conflict')) {
        $httpStatus = 409;
        $errors[] = $tr('state_conflict');
    } elseif ($e instanceof RuntimeException && in_array($e->getMessage(), [
        'Configuration version not found',
        'Only published versions can be archived', 'Cannot archive active version without successor',
        'Duplicate effective start', 'Active superuser required'
    ], true)) {
        $httpStatus = 422;
        $errors[] = $tr('state_conflict') . ' ' . $tr($errorLabels[$e->getMessage()]);
    } elseif ($e instanceof InvalidArgumentException || $e instanceof DomainException) {
        $httpStatus = 422;
        $message = $e->getMessage();
        if (isset($errorLabels[$message])) {
            $message = $tr($errorLabels[$message]);
        } elseif (!in_array($message, [$tr('invalid'), $tr('reason_required'), $tr('publish_confirm'), $tr('apply_confirm')], true)) {
            error_log('Vessel risk configuration validation: ' . $e);
            $message = $tr('validation_unknown');
        }
        $errors[] = $tr('validation_error') . ' ' . $message;
    } else {
        $httpStatus = 500;
        error_log('Vessel risk configuration: ' . $e);
        $errors[] = $tr('error');
    }
};

try {
    if (!class_exists('VesselRiskConfigurationService') || !class_exists('VesselRiskConfiguration')) {
        throw new RuntimeException($tr('unavailable'));
    }
    $service = new VesselRiskConfigurationService($database);
    if (is_post_request()) {
        $action = $_POST['action'] ?? '';
        $allowed = ['create', 'save', 'validate', 'clone', 'publish', 'archive', 'percentiles', 'simulate', 'apply'];
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
        $revision = filter_var($_POST['revision'] ?? 0, FILTER_VALIDATE_INT);
        $actor = (int) ($_SESSION['user_id'] ?? 0);
        $reason = is_string($_POST['reason'] ?? null) ? trim($_POST['reason']) : '';
        if (!csrf_verify()) {
            $allowRead = false;
            throw new InvalidArgumentException($tr('csrf'));
        }
        if (!is_string($action) || !in_array($action, $allowed, true) || $actor <= 0 ||
            ($action !== 'create' && $id <= 0)) {
            throw new InvalidArgumentException($tr('invalid'));
        }
        if ($action !== 'validate' && $reason === '') {
            throw new InvalidArgumentException($tr('reason_required'));
        }
        if (in_array($action, ['save', 'validate', 'publish', 'apply'], true) && $revision === false) {
            throw new InvalidArgumentException($tr('invalid'));
        }
        if (in_array($action, ['save', 'validate'], true)) {
            $current = $service->getVersion($id);
            if (($current['status'] ?? '') !== 'DRAFT' || (int) $current['revision'] !== $revision) {
                throw new RuntimeException('Draft status or revision conflict');
            }
            $input = $_POST['payload'] ?? null;
            if (!is_array($input) || !isset($input['parameters']) || !is_array($input['parameters'])) {
                throw new InvalidArgumentException($tr('invalid'));
            }
            if (!array_key_exists('baseline_date', $input) && !array_key_exists('baseline_date', $current['payload'])) {
                $input['baseline_date'] = '';
            }
            $payload = VesselRiskConfiguration::defaults();
            $exactKeys = static function (array $actual, array $expected): bool {
                sort($actual);
                sort($expected);
                return $actual === $expected;
            };
            if (!$exactKeys(array_keys($input), ['baseline_date', 'final_medium_start', 'final_high_start', 'min_coverage', 'parameters']) ||
                !$exactKeys(array_keys($input['parameters']), $codes)) {
                $payload = null;
                throw new InvalidArgumentException($tr('invalid'));
            }
            foreach (['final_medium_start', 'final_high_start', 'min_coverage'] as $field) {
                $payload[$field] = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
            }
            if (!is_string($input['baseline_date'])) throw new InvalidArgumentException($tr('invalid'));
            if (trim($input['baseline_date']) !== '') $payload['baseline_date'] = trim($input['baseline_date']);
            foreach ($codes as $code) {
                if (!is_array($input['parameters'][$code]) ||
                    !$exactKeys(array_keys($input['parameters'][$code]), array_keys($payload['parameters'][$code]))) {
                    $payload = null;
                    throw new InvalidArgumentException($tr('invalid'));
                }
                foreach ($payload['parameters'][$code] as $field => $default) {
                    $value = $input['parameters'][$code][$field] ?? null;
                    $payload['parameters'][$code][$field] = is_string($value) ? trim($value) : '';
                }
            }
            $validation = VesselRiskConfiguration::validate($payload);
            if ($action === 'validate' && !isset($payload['baseline_date'])) {
                $validation[] = 'BASELINE_DATE_REQUIRED';
            }
            if ($validation) {
                $httpStatus = 422;
                foreach ($validation as $message) {
                    $errors[] = $tr('validation_error') . ' ' . (is_string($message) ? vessel_risk_validation_label($message) : $tr('invalid'));
                }
            } elseif ($action === 'save') {
                $service->saveDraft($id, $revision, $payload, $actor, $reason);
                $notice = $tr('saved');
                $payload = null;
            } else {
                $notice = $tr('valid');
            }
        } elseif ($action === 'create') {
            $id = $service->createDraft(VesselRiskConfiguration::defaults(), $actor, $reason);
            $notice = $tr('saved');
        } elseif ($action === 'clone') {
            $id = $service->cloneDraft($id, $actor, $reason);
            $notice = $tr('saved');
        } elseif ($action === 'archive') {
            $service->archive($id, $actor, $reason);
            $notice = $tr('saved');
        } elseif ($action === 'publish') {
            if (($_POST['confirm'] ?? '') !== '1') {
                throw new InvalidArgumentException($tr('publish_confirm'));
            }
            $current = $service->getVersion($id);
            $validation = VesselRiskConfiguration::validate($current['payload']);
            if ($validation) {
                $httpStatus = 422;
                foreach ($validation as $message) $errors[] = $tr('validation_error') . ' ' . vessel_risk_validation_label($message);
            } else {
                $service->publish($id, $revision, (string) ($_POST['effective_from'] ?? ''), $actor, $reason);
                $notice = $tr('saved');
            }
        } else {
            if (!class_exists('VesselRiskPreviewService')) {
                throw new RuntimeException($tr('unavailable'));
            }
            $preview = new VesselRiskPreviewService($database);
            if ($action === 'apply') {
                $runId = filter_var($_POST['run_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                if ($runId <= 0 || ($_POST['confirm'] ?? '') !== '1') {
                    throw new InvalidArgumentException($tr('apply_confirm'));
                }
                $preview->applyThresholds($runId, $id, $revision, $actor, $reason);
            } else {
                $mode = $_POST['mode'] ?? '';
                $reference = $_POST['reference_at'] ?? '';
                if (!is_string($mode) || !in_array($mode, ['STRICT_PIT', 'EXPLORATORY_ASOF'], true) || !is_string($reference)) {
                    throw new InvalidArgumentException($tr('invalid'));
                }
                $output = $action === 'percentiles'
                    ? $preview->calculatePercentiles($id, $mode, $reference, $actor, $reason)
                    : $preview->simulate($id, $mode, $reference, $actor, $reason);
                $runId = (int) ($output['id'] ?? 0);
            }
            $notice = $tr('saved');
        }
        if ($notice !== '' && $action !== 'validate' && !$errors) {
            if (!in_array($action, ['percentiles','simulate'], true)) {
                $runId = 0;
            }
            $_SESSION['vessel_risk_configuration_notice'] = $notice;
            $query = '?id=' . (int) $id . ($runId > 0 ? '&run=' . (int) $runId : '');
            redirect_to(url_for('/superuser/vessel_risk/index.php' . $query));
        }
    }
} catch (Throwable $e) {
    $handleError($e);
}
if ($service && $allowRead) {
    try {
        $versions = $service->listVersions();
        if ($id > 0) {
            $selected = $service->getVersion($id);
            $history = $service->history($id);
            if (($selected['status'] ?? '') === 'DRAFT') {
                $baseline = $service->effectiveAt(gmdate('Y-m-d\TH:i:s\Z'));
            }
        }
        if ($runId > 0 && $selected && class_exists('VesselRiskPreviewService')) {
            $run = (new VesselRiskPreviewService($database))->getRun($runId);
            $runDraftId = $run['draft_id'] ?? $run['configuration_id'] ?? null;
            if ($runDraftId !== null && (int) $runDraftId !== $id) {
                $run = null;
                $errors[] = $tr('invalid');
                $httpStatus = 422;
            }
        }
    } catch (Throwable $e) {
        $handleError($e);
    }
}
http_response_code($httpStatus);
$page_title = $tr('title');
$show_top_search = false;
$show_notifications = true;
$extra_css = [];
$extra_js = [];
$isDraft = $selected && ($selected['status'] ?? '') === 'DRAFT';
$payload = $payload ?? ($selected['payload'] ?? null);
$historyGroups = [];
foreach ($history as $entry) {
    $auditId = (int) $entry['audit_log_id'];
    if (!isset($historyGroups[$auditId])) {
        $historyGroups[$auditId] = $entry;
        $historyGroups[$auditId]['changes'] = [];
    }
    $historyGroups[$auditId]['changes'][] = [
        'field' => $entry['field_path'], 'old' => $entry['old_json'] === null ? null : json_decode($entry['old_json'],true,512,JSON_THROW_ON_ERROR),
        'new' => $entry['new_json'] === null ? null : json_decode($entry['new_json'],true,512,JSON_THROW_ON_ERROR),
    ];
}
$renderValue = static function ($value) {
    if ($value === null || $value === '') return 'N/A';
    return is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
};
$historyTime = static function (array $entry) use ($renderValue) {
    $value = $entry['created_at'] ?? $entry['timestamp'] ?? null;
    if ($value !== null && ($entry['action'] ?? '') === 'VR_PREVIEW_CREATED') {
        try {
            $value = (new DateTimeImmutable($value, new DateTimeZone('+07:00')))
                ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return $renderValue($value);
        }
    }
    return $value === null ? 'N/A' : $renderValue($value) . ' UTC';
};
$flatten = static function ($value, $prefix = '') use (&$flatten): array {
    if (!is_array($value)) return [$prefix => $value];
    $out = [];
    foreach ($value as $key => $child) {
        $out += $flatten($child, $prefix === '' ? (string) $key : $prefix . '.' . $key);
    }
    return $out;
};
$formFields = static function ($action, $id, $revision = null) {
    echo csrf_field();
    echo '<input type="hidden" name="action" value="' . h($action) . '"><input type="hidden" name="id" value="' . (int) $id . '">';
    if ($revision !== null) echo '<input type="hidden" name="revision" value="' . (int) $revision . '">';
};
$reasonField = static function () use ($tr) {
    echo '<label>' . h($tr('reason')) . ' <input class="form-control" name="reason" required maxlength="1000"></label> ';
};
include SHARED_PATH . '/header.php';
include SHARED_PATH . '/sidebar.php';
include SHARED_PATH . '/topbar.php';
?>
<div class="container-fluid">
  <h1 class="h3 mb-3"><?= h($page_title) ?></h1>
  <div class="alert alert-info"><?= h($tr('live_off')) ?></div>
  <p><?= h($tr('utc_note')) ?></p>
  <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= h($error) ?></div><?php endforeach; ?>
  <?php if ($notice !== ''): ?><div class="alert alert-success" role="status"><?= h($notice) ?></div><?php endif; ?>
  <section class="card shadow mb-4"><div class="card-body">
    <h2 class="h5"><?= h($tr('versions')) ?></h2>
    <div class="table-responsive"><table class="table table-sm"><thead><tr>
      <?php foreach (['version','status','revision','effective','created','reason','select'] as $key): ?><th><?= h($tr($key)) ?></th><?php endforeach; ?>
    </tr></thead><tbody>
      <?php foreach ($versions as $v): ?><tr>
        <td><?= h($renderValue($v['version_no'] ?? null)) ?></td><td><?= h($renderValue($v['status'] ?? null)) ?></td>
        <td><?= h($renderValue($v['revision'] ?? null)) ?></td><td><?= h($renderValue($v['effective_from'] ?? null)) ?> — <?= h($renderValue($v['effective_to'] ?? null)) ?></td>
        <td><?= h($renderValue($v['created_at'] ?? null)) ?> / <?= h($renderValue($v['created_by'] ?? $v['actor_id'] ?? null)) ?></td>
        <td><?= h($renderValue($v['reason'] ?? $v['change_reason'] ?? null)) ?></td>
        <td><a href="?id=<?= (int) $v['id'] ?>"><?= h($tr('select')) ?></a></td>
      </tr><?php endforeach; ?>
    </tbody></table></div>
    <?php if (!$versions): ?><p><?= h($tr('no_versions')) ?></p><?php endif; ?>
    <form method="post"><?php $formFields('create', 0); $reasonField(); ?><button class="btn btn-primary"><?= h($tr('create')) ?></button></form>
  </div></section>
  <?php if ($selected && is_array($payload)): ?>
  <section class="card shadow mb-4"><div class="card-body">
    <h2 class="h5"><?= h($tr('version')) ?> <?= h($renderValue($selected['version_no'] ?? null)) ?> — <?= h($selected['status']) ?> (<?= h($tr('revision')) ?> <?= (int) $selected['revision'] ?>)</h2>
    <p class="alert alert-warning"><?= h($tr('readiness')) ?></p>
    <?php if (!$isDraft): ?><p><?= h($tr('draft_readonly')) ?></p><?php endif; ?>
    <form method="post" id="configuration-form">
      <?php $formFields('save', $id, $selected['revision']); ?>
      <fieldset <?= $isDraft ? '' : 'disabled' ?>>
      <label><?= h($tr('baseline_date')) ?>
        <input class="form-control" type="date" name="payload[baseline_date]" value="<?= h($payload['baseline_date'] ?? '') ?>">
      </label>
      <p><?= h($tr('baseline_note')) ?></p>
      <h3 class="h5"><?= h($tr('final')) ?></h3>
      <p><?= h($tr('ranges')) ?> <?= h($tr('override')) ?></p>
      <div class="form-row">
      <?php foreach (['final_medium_start'=>'medium_start','final_high_start'=>'high_start','min_coverage'=>'coverage'] as $field=>$label): ?>
        <label class="col-md-3"><?= h($tr($label)) ?><input class="form-control" type="number" step="any" min="0" max="100" required name="payload[<?= h($field) ?>]" value="<?= h($renderValue($payload[$field] ?? null)) ?>"></label>
      <?php endforeach; ?>
      </div>
      <h3 class="h5 mt-4"><?= h($tr('parameters')) ?></h3>
      <p><?= h($tr('recency_ranges')) ?></p>
      <?php foreach ($codes as $code): $p = $payload['parameters'][$code] ?? []; ?>
      <section class="border rounded p-3 mb-3"><h4 class="h6"><?= h($code . ' — ' . $tr(strtolower($code))) ?></h4>
        <?php if ($code === 'P04' || $code === 'P05'): ?><p><?= h($tr('hard_locked')) ?></p><?php endif; ?>
        <?php if ($code === 'P02'): ?><p><?= h($tr('p02_exclusion')) ?></p><?php endif; ?>
        <?php if ($code === 'P09'): ?><p><?= h($tr('p09_note')) ?></p><?php endif; ?>
        <div class="form-row">
        <?php foreach ($p as $field => $value): ?>
          <label class="col-md-3 mb-2"><?= h($tr($field)) ?>
          <?php if ($field === 'reference_unit'): ?>
            <select class="form-control" name="payload[parameters][<?= h($code) ?>][reference_unit]"><option value="<?= h($value) ?>"><?= h($value) ?></option></select>
          <?php else: ?>
            <input class="form-control <?= $field === 'weight' ? 'risk-weight' : '' ?>" data-code="<?= h($code) ?>" data-field="<?= h($field) ?>" type="number" step="<?= in_array($field, ['weight','score_low','score_medium','score_high'], true) ? '0.01' : 'any' ?>" min="0" <?= in_array($field, ['weight','score_low','score_medium','score_high','percentile_lower','percentile_upper'], true) ? 'max="100"' : '' ?> required name="payload[parameters][<?= h($code) ?>][<?= h($field) ?>]" value="<?= h($value) ?>">
          <?php endif; ?></label>
        <?php endforeach; ?>
        </div>
        <?php if ($code === 'P08'): ?><p><?= h($tr('blocks')) ?>: <strong id="reference-blocks">N/A</strong></p><?php endif; ?>
      </section>
      <?php endforeach; ?>
      <div class="alert alert-light" aria-live="polite">
        <?= h($tr('group1')) ?>: <strong id="weight-group1"></strong>% · <?= h($tr('group2')) ?>: <strong id="weight-group2"></strong>% · <?= h($tr('total')) ?>: <strong id="weight-total"></strong>%
        <span id="weight-error" class="text-danger" hidden><?= h($tr('weight_error')) ?></span>
      </div>
      <?php if ($isDraft): $reasonField(); ?><button class="btn btn-primary" type="submit" name="action" value="save"><?= h($tr('save')) ?></button>
      <button class="btn btn-outline-primary" type="submit" name="action" value="validate" formnovalidate><?= h($tr('validate')) ?></button><?php endif; ?>
      </fieldset>
    </form>
  </div></section>
  <?php if ($isDraft): ?>
  <section class="card shadow mb-4"><div class="card-body"><h2 class="h5"><?= h($tr('diff')) ?></h2>
    <?php if (!$baseline): ?><p><?= h($tr('no_published')) ?></p><?php else:
      $old = $flatten($baseline['payload'] ?? []); $new = $flatten($selected['payload'] ?? []); $keys = array_unique(array_merge(array_keys($old), array_keys($new))); $different = false; ?>
      <div class="table-responsive"><table class="table table-sm"><thead><tr><th><?= h($tr('field')) ?></th><th><?= h($tr('old')) ?></th><th><?= h($tr('new')) ?></th></tr></thead><tbody>
      <?php foreach ($keys as $key): if ($renderValue($old[$key] ?? null) === $renderValue($new[$key] ?? null)) continue; $different = true; ?>
        <tr><td><?= h($key) ?></td><td><?= h($renderValue($old[$key] ?? null)) ?></td><td><?= h($renderValue($new[$key] ?? null)) ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php if (!$different): ?><p><?= h($tr('no_changes')) ?></p><?php endif; ?>
    <?php endif; ?>
  </div></section>
  <section class="card shadow mb-4"><div class="card-body"><h2 class="h5"><?= h($tr('preview')) ?></h2><p><?= h($tr('preview_note')) ?></p>
    <form method="post" id="preview-form"><?php $formFields('percentiles', $id, $selected['revision']); ?>
      <label><?= h($tr('mode')) ?><select class="form-control" name="mode"><option value="STRICT_PIT"><?= h($tr('strict')) ?></option><option value="EXPLORATORY_ASOF"><?= h($tr('exploratory')) ?></option></select></label>
      <label><?= h($tr('reference_at')) ?><input class="form-control" name="reference_at" required placeholder="2026-12-01T10:00:00+07:00"></label>
      <?php $reasonField(); ?><button class="btn btn-outline-primary" name="action" value="percentiles"><?= h($tr('percentiles')) ?></button>
      <button class="btn btn-outline-primary" name="action" value="simulate"><?= h($tr('simulate')) ?></button>
    </form>
    <p id="preview-progress" class="alert alert-info mt-3" role="status" aria-live="polite" hidden><?= h($tr('progress')) ?></p>
    <?php if ($run):
      $result = is_array($run['result'] ?? null) ? $run['result'] : [];
      $kind = $run['run_kind'] ?? $result['kind'] ?? '';
      $runStale = (int) $run['draft_revision'] !== (int) $selected['revision']
          || !hash_equals($selected['hash'],$run['draft_hash']);
    ?>
      <h3 class="h6 mt-3"><?= h($tr('run')) ?> #<?= (int) $runId ?> — <?= h($renderValue($kind)) ?> / <?= h($renderValue($run['status'] ?? null)) ?></h3>
      <?php if ($runStale): ?><p class="alert alert-warning"><?= h($tr('stale_run')) ?></p><?php endif; ?>
      <dl class="row">
        <?php foreach (['mode'=>'mode','reference_at'=>'reference','candidate_vessels'=>'candidate_vessels','candidate_samples'=>'candidate_samples','operational_eligible_vessels'=>'eligible_vessels'] as $key=>$label): ?>
          <dt class="col-md-4"><?= h($tr($label)) ?></dt><dd class="col-md-8"><?= h($renderValue($result[$key] ?? null)) ?></dd>
        <?php endforeach; ?>
      </dl>
      <h4 class="h6"><?= h($tr('limitations')) ?></h4>
      <?php if (!empty($result['limitations']) && is_array($result['limitations'])): ?><ul><?php foreach ($result['limitations'] as $limitation): ?><li><?= h(vessel_risk_reason_label($limitation)) ?></li><?php endforeach; ?></ul><?php else: ?><p><?= h($tr('none')) ?></p><?php endif; ?>
      <?php if (($run['status'] ?? '') === 'FAILED'): ?>
      <p class="alert alert-danger"><?= h($tr('preview_failed')) ?> (<?= h($renderValue($run['failure_code'] ?? null)) ?>)</p>
      <?php elseif ($kind === 'PERCENTILE'): ?>
      <?php
        $hasApplicableThresholds = false;
        $hasCollapsedThresholds = false;
        foreach (['P07','P08','P09'] as $code) {
            $lower = $result['parameters'][$code]['lower_threshold'] ?? null;
            $upper = $result['parameters'][$code]['upper_threshold'] ?? null;
            if ($lower !== null && $upper !== null) {
                if ($lower >= $upper) $hasCollapsedThresholds = true;
                else $hasApplicableThresholds = true;
            }
        }
      ?>
      <p><?= h($tr('before_apply')) ?> <?= h($tr('after_apply')) ?></p>
      <?php if ($hasCollapsedThresholds || !$hasApplicableThresholds): ?>
      <p class="alert alert-warning" id="preview-threshold-warning"><?= h($tr($hasCollapsedThresholds ? 'collapsed_thresholds' : 'no_eligible_thresholds')) ?></p>
      <?php endif; ?>
      <div class="table-responsive"><table class="table table-sm"><thead><tr>
        <?php foreach (['parameters','eligible_parameter_vessels','eligible_samples','lower_percentile','upper_percentile','current_lower','current_upper','computed_lower','computed_upper'] as $label): ?><th><?= h($tr($label)) ?></th><?php endforeach; ?>
      </tr></thead><tbody>
      <?php foreach (['P07','P08','P09'] as $code): $p = $result['parameters'][$code] ?? []; ?>
        <tr><th><?= h($code . ' — ' . $tr(strtolower($code))) ?></th>
          <?php foreach ([$p['vessels'] ?? null, $p['samples'] ?? null, $p['lower_percentile'] ?? null, $p['upper_percentile'] ?? null, $selected['payload']['parameters'][$code]['abs_lower'] ?? null, $selected['payload']['parameters'][$code]['abs_upper'] ?? null, $p['lower_threshold'] ?? null, $p['upper_threshold'] ?? null] as $value): ?><td><?= h($renderValue($value)) ?></td><?php endforeach; ?>
        </tr>
      <?php endforeach; ?></tbody></table></div>
      <p><?= h($tr('eligible_note')) ?></p>
      <?php foreach (['P07','P08','P09'] as $code): $p = $result['parameters'][$code] ?? []; ?>
      <h4 class="h6"><?= h($code . ' — ' . $tr('distribution')) ?></h4>
      <div class="table-responsive"><table class="table table-sm"><thead><tr><th><?= h($tr('level')) ?></th><th><?= h($tr('count')) ?></th><th><?= h($tr('percent_all')) ?></th><th><?= h($tr('percent_eligible')) ?></th></tr></thead><tbody>
        <?php foreach (['LOW','MEDIUM','HIGH','N/A'] as $level): $d = $p['distribution'][$level] ?? []; ?><tr><th><?= h($level) ?></th><td><?= h($renderValue($d['count'] ?? null)) ?></td><td><?= h($renderValue($d['percent_all'] ?? null)) ?></td><td><?= h($renderValue($d['percent_eligible'] ?? null)) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
      <p><strong><?= h($tr('exclusions')) ?>:</strong>
        <?php if (empty($p['excluded_primary_reasons']) || !is_array($p['excluded_primary_reasons'])): ?><?= h($tr('no_exclusions')) ?>
        <?php else: foreach ($p['excluded_primary_reasons'] as $why=>$count): ?><span class="mr-3"><?= h(vessel_risk_reason_label($why)) ?>: <?= h($renderValue($count)) ?></span><?php endforeach; endif; ?>
      </p>
      <?php endforeach; ?>
      <?php if (!$runStale && !$hasCollapsedThresholds && $hasApplicableThresholds): ?><form method="post" class="mt-3"><?php $formFields('apply', $id, $selected['revision']); ?>
        <input type="hidden" name="run_id" value="<?= (int) $runId ?>">
        <?php $reasonField(); ?><label><input type="checkbox" name="confirm" value="1" required> <?= h($tr('apply_confirm')) ?></label>
        <button class="btn btn-warning"><?= h($tr('apply')) ?></button>
      </form>
      <?php endif; ?>
      <?php elseif ($kind === 'SIMULATION'): ?>
      <dl class="row">
        <?php foreach (['baseline_status'=>'baseline_status','baseline_version_id'=>'baseline_version','compared_samples'=>'compared','changed_levels'=>'changed','changed_percent'=>'changed_percent'] as $key=>$label): ?>
          <dt class="col-md-4"><?= h($tr($label)) ?></dt><dd class="col-md-8"><?= h($renderValue($result[$key] ?? null)) ?></dd>
        <?php endforeach; ?>
      </dl>
      <?php if (($result['baseline_status'] ?? '') === 'NO_PUBLISHED_CONFIGURATION'): ?><p class="alert alert-warning"><?= h($tr('no_published')) ?></p><?php endif; ?>
      <?php foreach (['draft_distribution'=>'draft_distribution','baseline_distribution'=>'baseline_distribution'] as $key=>$label): ?>
      <h4 class="h6"><?= h($tr($label)) ?></h4>
      <?php if (is_array($result[$key] ?? null)): ?><div class="table-responsive"><table class="table table-sm"><thead><tr><th><?= h($tr('level')) ?></th><th><?= h($tr('count')) ?></th><th>%</th></tr></thead><tbody>
        <?php foreach ($result[$key] as $level=>$distribution): ?><tr><th><?= h($level) ?></th><td><?= h($renderValue($distribution['count'] ?? null)) ?></td><td><?= h($renderValue($distribution['percent'] ?? null)) ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php else: ?><p><?= h($tr('no_published')) ?></p><?php endif; ?>
      <?php endforeach; ?>
      <h4 class="h6"><?= h($tr('transitions')) ?></h4>
      <?php if (!empty($result['transitions']) && is_array($result['transitions'])): ?><table class="table table-sm"><tbody><?php foreach ($result['transitions'] as $transition=>$count): ?><tr><th><?= h($transition) ?></th><td><?= h($renderValue($count)) ?></td></tr><?php endforeach; ?></tbody></table><?php else: ?><p><?= h($tr('none')) ?></p><?php endif; ?>
      <h4 class="h6"><?= h($tr('simulation_rows')) ?></h4>
      <div class="table-responsive"><table class="table table-sm"><thead><tr><th><?= h($tr('vessel_id')) ?></th><th><?= h($tr('draft')) ?></th><th><?= h($tr('baseline')) ?></th></tr></thead><tbody>
      <?php foreach (($run['rows'] ?? []) as $row): ?><tr><th><?= h($renderValue($row['vessel_id'] ?? null)) ?></th>
        <?php foreach (['draft','baseline'] as $side): $r = $row[$side] ?? null; ?><td>
          <?php if (!is_array($r)): ?><?= h($r === 'NO_PUBLISHED_CONFIGURATION' ? $tr('no_published') : $renderValue($r)) ?>
          <?php else: ?><dl class="mb-0">
            <?php foreach (['score'=>'score','level'=>'level','coverage'=>'weighted_coverage','available'=>'available','na'=>'na','reason_codes'=>'reasons','override_reasons'=>'override_reasons','parameter_levels'=>'parameters'] as $field=>$label):
              $value = $r[$field] ?? null;
              if (in_array($field, ['reason_codes','override_reasons'], true) && is_array($value)) $value = array_map('vessel_risk_reason_label', $value);
            ?><dt><?= h($tr($label)) ?></dt><dd><?= h($renderValue($value)) ?></dd><?php endforeach; ?>
            <dt><?= h($tr('provisional_short')) ?></dt><dd><?= h(isset($r['provisional']) ? $tr($r['provisional'] ? 'yes' : 'no') : 'N/A') ?></dd>
          </dl><?php endif; ?>
        </td><?php endforeach; ?>
      </tr><?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
      <details><summary><?= h($tr('details')) ?></summary><pre style="white-space:pre-wrap;overflow-wrap:anywhere"><?= h(json_encode($run, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)) ?></pre></details>
    <?php endif; ?>
  </div></section>
  <section class="card shadow mb-4"><div class="card-body"><h2 class="h5"><?= h($tr('publish')) ?></h2>
    <form method="post" id="publish-form"><?php $formFields('publish', $id, $selected['revision']); ?>
      <label><?= h($tr('effective_from')) ?><input class="form-control" name="effective_from" required placeholder="2026-12-01T10:00:00+07:00"></label>
      <?php $reasonField(); ?><label><input type="checkbox" name="confirm" value="1" required> <?= h($tr('publish_confirm')) ?></label>
      <button class="btn btn-danger"><?= h($tr('publish')) ?></button>
    </form>
  </div></section>
  <?php endif; ?>
  <section class="card shadow mb-4"><div class="card-body">
    <form method="post" class="mb-3"><?php $formFields('clone', $id); $reasonField(); ?><button class="btn btn-outline-primary"><?= h($tr('clone')) ?></button></form>
    <?php if (($selected['status'] ?? '') === 'PUBLISHED'): ?><form method="post"><?php $formFields('archive', $id); $reasonField(); ?><button class="btn btn-outline-secondary"><?= h($tr('archive')) ?></button></form><?php endif; ?>
    <h2 class="h5 mt-4"><?= h($tr('history')) ?></h2>
    <?php if (!$history): ?><p><?= h($tr('history_empty')) ?></p><?php else: ?>
      <div class="table-responsive"><table class="table table-sm"><thead><tr><th><?= h($tr('time')) ?></th><th><?= h($tr('actor')) ?></th><th><?= h($tr('action')) ?></th><th><?= h($tr('reason')) ?></th><th><?= h($tr('details')) ?></th></tr></thead><tbody>
      <?php foreach ($historyGroups as $entry): ?><tr><td><?= h($historyTime($entry)) ?></td><td><?= h($renderValue($entry['username'] ?? $entry['actor_id'] ?? $entry['user_id'] ?? null)) ?> (<?= h($renderValue($entry['actor_id'] ?? $entry['user_id'] ?? null)) ?>)</td><td><?= h($renderValue($entry['action'] ?? null)) ?></td><td><?= h($renderValue($entry['change_reason'] ?? $entry['reason'] ?? null)) ?></td><td><details><summary><?= h($tr('details')) ?> (<?= count($entry['changes']) ?>)</summary><pre><?= h($renderValue($entry['changes'])) ?></pre></details></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div></section>
  <?php endif; ?>
</div>
<script>
(function () {
  const weights = Array.from(document.querySelectorAll('.risk-weight'));
  function update() {
    let first = 0, second = 0, valid = true;
    weights.forEach(function (input, i) {
      const value = Number(input.value);
      if (!/^\d+(?:\.\d{1,2})?$/.test(input.value) || !Number.isFinite(value) || value < 0) valid = false;
      if (i < 6) first += Math.round(value * 100); else second += Math.round(value * 100);
    });
    const show = function (id, value) { const el = document.getElementById(id); if (el) el.textContent = (value / 100).toFixed(2); };
    show('weight-group1', first); show('weight-group2', second); show('weight-total', first + second);
    const error = document.getElementById('weight-error');
    if (error) error.hidden = valid && first + second === 10000;
    if (weights.length && error) weights[0].setCustomValidity(error.hidden ? '' : error.textContent.trim());
    const scoreMessage = <?= json_encode($tr('score_order_error'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    ['P01','P02','P03','P04','P05','P06','P07','P08','P09'].forEach(function (code) {
      const inputs = ['score_low','score_medium','score_high'].map(function (field) {
        return document.querySelector('[data-code="' + code + '"][data-field="' + field + '"]');
      });
      if (inputs.some(function (input) { return !input; })) return;
      inputs[1].setCustomValidity('');
      inputs[2].setCustomValidity('');
      if (inputs.every(function (input) { return input.value !== '' && Number.isFinite(Number(input.value)); })) {
        if (Number(inputs[0].value) >= Number(inputs[1].value)) inputs[1].setCustomValidity(scoreMessage);
        if (Number(inputs[1].value) >= Number(inputs[2].value)) inputs[2].setCustomValidity(scoreMessage);
      }
    });
    const ref = document.querySelector('[data-code="P08"][data-field="reference_length"]');
    const evalDays = document.querySelector('[data-code="P08"][data-field="evaluation_days"]');
    const blocks = document.getElementById('reference-blocks');
    if (blocks && ref && evalDays) {
      const a = Number(ref.value), b = Number(evalDays.value);
      blocks.textContent = a > 0 && b > 0 && a % b === 0 ? String(a / b) : 'N/A';
    }
  }
  document.querySelectorAll('#configuration-form input').forEach(function (input) { input.addEventListener('input', update); });
  const publishForm = document.getElementById('publish-form');
  if (publishForm) publishForm.addEventListener('submit', function (event) {
    const invalid = Array.from(document.querySelectorAll('#configuration-form [name^="payload["]'))
      .find(function (input) { return !input.checkValidity(); });
    if (invalid) {
      event.preventDefault();
      invalid.reportValidity();
    }
  });
  const previewForm = document.getElementById('preview-form');
  if (previewForm) {
    let submitted = false;
    previewForm.addEventListener('submit', function (event) {
      if (submitted) { event.preventDefault(); return; }
      submitted = true;
      document.getElementById('preview-progress').hidden = false;
    });
  }
  update();
}());
</script>
<?php include SHARED_PATH . '/footer.php'; include SHARED_PATH . '/footer_script.php'; ?>
