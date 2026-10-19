<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';
require_roles(['admin', 'superuser']);

$service = new MLDefinitionRegistryService(Database::connect());

function definition_draft_rule_groups(array $rules): array
{
    $groups = [];
    foreach ($rules as $rule) {
        if (!in_array($rule['status'], ['APPROVED', 'VALIDATED'], true)) {
            continue;
        }
        $groups[$rule['rule_code']][] = $rule;
    }
    ksort($groups);
    return $groups;
}

if (!is_post_request()) {
    $definitions = $service->listDefinitions();
    $ruleId = (int)($_GET['rule_id'] ?? 0);
    $labelId = (int)($_GET['label_id'] ?? 0);
    $page_title = 'Edit Definition Draft';
    include(SHARED_PATH . '/header.php'); include(SHARED_PATH . '/sidebar.php'); include(SHARED_PATH . '/topbar.php');
    ?>
    <div class="container-fluid"><h1 class="h3 mb-4 text-gray-800">Edit Definition Draft</h1>
    <?php foreach ($definitions['rules'] as $rule) { if ((int)$rule['id'] === $ruleId && $rule['status'] === 'DRAFT') { $parameters = $rule['semantic_payload']['parameters']; ?>
        <form method="post"><input type="hidden" name="<?php echo h(CSRF_TOKEN_NAME); ?>" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="update_rule"><input type="hidden" name="id" value="<?php echo h((string)$ruleId); ?>">
            <div class="form-group"><label>Medium threshold percent</label><input class="form-control" type="number" step="0.0001" name="medium_threshold_percent" value="<?php echo h((string)$parameters['medium_threshold_percent']); ?>"></div>
            <div class="form-group"><label>High threshold percent</label><input class="form-control" type="number" step="0.0001" name="high_threshold_percent" value="<?php echo h((string)$parameters['high_threshold_percent']); ?>"></div>
            <p>Value semantics: <code>percentage_points</code> (read-only)</p><button class="btn btn-primary">Save Draft</button><button class="btn btn-success" name="action" value="validate_rule">Validate Draft</button>
        </form>
    <?php } } ?>
    <?php foreach ($definitions['labels'] as $label) { if ((int)$label['id'] === $labelId && $label['status'] === 'DRAFT') { $selected = []; foreach ($label['ordered_rules'] as $rule) { $selected[$rule['rule_code']] = (int)$rule['rule_definition_id']; } $groups = definition_draft_rule_groups($definitions['rules']); ?>
        <form method="post"><input type="hidden" name="<?php echo h(CSRF_TOKEN_NAME); ?>" value="<?php echo h(csrf_token()); ?>"><input type="hidden" name="action" value="update_label"><input type="hidden" name="id" value="<?php echo h((string)$labelId); ?>">
            <p class="mb-2">Choose one version for each Rule Code. The selected order is preserved by the list below.</p>
            <?php foreach ($groups as $ruleCode => $versions) { ?>
                <div class="form-group"><label for="rule_<?php echo h($ruleCode); ?>"><?php echo h($ruleCode); ?></label><select class="form-control" id="rule_<?php echo h($ruleCode); ?>" name="rule_versions[<?php echo h($ruleCode); ?>]"><?php foreach ($versions as $version) { ?><option value="<?php echo h((string)$version['id']); ?>"<?php echo (($selected[$ruleCode] ?? null) === (int)$version['id']) ? ' selected' : ''; ?>><?php echo h($version['rule_code'] . ':' . $version['rule_version'] . ' (' . $version['status'] . ')'); ?></option><?php } ?></select></div>
            <?php } ?>
            <button class="btn btn-primary">Save Draft</button><button class="btn btn-success" name="action" value="validate_label">Validate Draft</button>
        </form>
    <?php } } ?>
    </div>
    <?php include(SHARED_PATH . '/footer.php'); include(SHARED_PATH . '/footer_script.php'); exit;
}

if (!csrf_verify()) { set_flash_message('Your session could not be verified. Please try again.'); redirect_to(url_for('/admin/models/definitions.php')); }
$actor = (int)($session->user_id ?? 0); $action = (string)($_POST['action'] ?? '');
try {
    $redirect = url_for('/admin/models/definitions.php');
    if ($action === 'clone_rule') { $draft = $service->cloneRule((int)$_POST['source_id'], (string)$_POST['version'], $actor); $redirect = url_for('/admin/models/definition_action.php?rule_id=' . (int)$draft['id']); set_flash_message('New rule version created as DRAFT.'); }
    elseif ($action === 'update_rule') { $service->updateRuleDraft((int)$_POST['id'], ['medium_threshold_percent' => $_POST['medium_threshold_percent'] ?? null, 'high_threshold_percent' => $_POST['high_threshold_percent'] ?? null], $actor); set_flash_message('Rule draft saved.'); $redirect = url_for('/admin/models/definition_action.php?rule_id=' . (int)$_POST['id']); }
    elseif ($action === 'validate_rule') { $service->validateRuleDraft((int)$_POST['id'], $actor); set_flash_message('Rule draft validated. Reopen it to make further changes.'); }
    elseif ($action === 'reopen_rule') { $draft = $service->reopenRuleValidated((int)$_POST['id'], $actor); $redirect = url_for('/admin/models/definition_action.php?rule_id=' . (int)$draft['id']); set_flash_message('Rule version reopened as DRAFT.'); }
    elseif ($action === 'approve_rule') { $service->approveRuleValidated((int)$_POST['id'], $actor); set_flash_message('Rule version approved and available for definition selection.'); }
    elseif ($action === 'clone_label') { $draft = $service->cloneLabel((int)$_POST['source_id'], (string)$_POST['version'], $actor); $redirect = url_for('/admin/models/definition_action.php?label_id=' . (int)$draft['id']); set_flash_message('New label definition version created as DRAFT.'); }
    elseif ($action === 'update_label') { $ruleVersions = $_POST['rule_versions'] ?? null; if (!is_array($ruleVersions)) { throw new InvalidArgumentException('LABEL_DEFINITION_RULES_REQUIRED'); } $service->updateLabelDraft((int)$_POST['id'], array_values($ruleVersions), $actor); set_flash_message('Label definition draft saved.'); $redirect = url_for('/admin/models/definition_action.php?label_id=' . (int)$_POST['id']); }
    elseif ($action === 'validate_label') { $service->validateLabelDraft((int)$_POST['id'], $actor); set_flash_message('Label definition draft validated. Reopen it to make further changes.'); }
    elseif ($action === 'reopen_label') { $draft = $service->reopenLabelValidated((int)$_POST['id'], $actor); $redirect = url_for('/admin/models/definition_action.php?label_id=' . (int)$draft['id']); set_flash_message('Label definition version reopened as DRAFT.'); }
    elseif ($action === 'approve_label') { $service->approveLabelValidated((int)$_POST['id'], $actor); set_flash_message('Label definition version approved and available for dataset preparation.'); }
    else { throw new InvalidArgumentException('DEFINITION_ACTION_INVALID'); }
    redirect_to($redirect);
} catch (InvalidArgumentException $exception) {
    $messages = ['DEFINITION_VERSION_ALREADY_EXISTS' => 'That version already exists. Choose an unused version.', 'DEFINITION_VERSION_INVALID' => 'Version must use the format v1.0.', 'RB006_THRESHOLD_INVALID' => 'Enter numeric thresholds with Medium lower than High.', 'LABEL_DEFINITION_RULE_CODE_DUPLICATE' => 'Choose only one version for each Rule Code.', 'LABEL_DEFINITION_RULES_REQUIRED' => 'Choose one version for each required Rule Code.', 'LABEL_DEFINITION_RULE_NOT_APPROVED' => 'Every referenced rule version must be approved before this label definition can be validated or approved.', 'DEFINITION_NOT_DRAFT' => 'Only DRAFT versions can be edited or validated.', 'DEFINITION_NOT_VALIDATED' => 'Only VALIDATED versions can be reopened or approved.', 'DEFINITION_NOT_APPROVED' => 'Only APPROVED versions can be cloned.', 'DEFINITION_NOT_FOUND' => 'The requested definition was not found.'];
    set_flash_message($messages[$exception->getMessage()] ?? 'The requested definition action is not available.'); redirect_to(url_for('/admin/models/definitions.php'));
} catch (Throwable $exception) { error_log('[ML_DEFINITION_ACTION] ' . $exception->getMessage()); set_flash_message('Definition management could not complete the request.'); redirect_to(url_for('/admin/models/definitions.php')); }
