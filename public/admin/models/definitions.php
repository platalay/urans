<?php
define('ROOT_PATH', dirname(dirname(dirname(__DIR__))));
require_once ROOT_PATH . '/private/initialize.php';
require_roles(['admin', 'superuser']);

$service = new MLDefinitionRegistryService(Database::connect());
$definitions = $service->listDefinitions();
$labelRuleCatalog = require CONFIG_PATH . '/ml_label_rules.php';
$page_title = 'ML Definition Management';
$definitionStatusText = [
    'DRAFT' => 'Draft / Editable',
    'VALIDATED' => 'Validated / Ready for Approval',
    'APPROVED' => 'Approved / Available for Use',
];
include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');
?>
<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">ML Definition Management</h1>
    </div>
    <?php $flashMessage = get_flash_message(); ?>
    <?php if ($flashMessage !== '') { ?><div class="alert alert-info"><?php echo h($flashMessage); ?></div><?php } ?>
    <div class="alert alert-info small">Validation checks technical and semantic consistency only. It does not approve or activate a version. Approved versions are read-only; new versions start as DRAFT.</div>

    <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Rule Catalog Reference</h6></div><div class="card-body"><div class="table-responsive"><table class="table table-bordered table-sm"><thead><tr><th>Code</th><th>Runtime Key</th><th>Risk Level</th><th>Status</th><th>Reason / Governance Note</th></tr></thead><tbody>
    <?php foreach ($labelRuleCatalog as $ruleCode => $ruleDefinition) { ?>
        <?php
        $isDefault = !empty($ruleDefinition['default_enabled']);
        $isSelectable = !empty($ruleDefinition['selectable']);
        $isRequired = !empty($ruleDefinition['required']);
        $catalogStatus = $isRequired ? 'Required' : ($isDefault ? 'Enabled by default' : ($isSelectable ? 'HOLD / Disabled' : 'Reference only'));
        $badgeClass = $isRequired || $isDefault ? 'success' : ($isSelectable ? 'warning' : 'secondary');
        ?>
        <tr>
            <td><code><?php echo h((string)$ruleCode); ?></code></td>
            <td><code><?php echo h((string)($ruleDefinition['key'] ?? '')); ?></code></td>
            <td><?php echo h((string)($ruleDefinition['risk_level'] ?? '-')); ?></td>
            <td><span class="badge badge-<?php echo h($badgeClass); ?>"><?php echo h($catalogStatus); ?></span></td>
            <td><div><?php echo h((string)($ruleDefinition['description'] ?? '')); ?></div><div class="small text-muted"><?php echo h((string)($ruleDefinition['status_note'] ?? '')); ?></div></td>
        </tr>
    <?php } ?>
        <tr>
            <td><code>RB-009</code></td>
            <td><code>future_legal_violation</code></td>
            <td>TBD</td>
            <td><span class="badge badge-secondary">FUTURE / HOLD</span></td>
            <td><div><?php echo h(t('admin', 'rule_catalog_rb009_note')); ?></div></td>
        </tr>
    </tbody></table></div></div></div>

    <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Rule Definitions</h6></div><div class="card-body"><div class="table-responsive"><table class="table table-bordered table-sm"><thead><tr><th>Code</th><th>Version</th><th>Status</th><th>Parameters</th><th>Hash</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($definitions['rules'] as $rule) { $payload = $rule['semantic_payload']; ?>
        <tr><td><?php echo h($rule['rule_code']); ?></td><td><?php echo h($rule['rule_version']); ?></td><td><span class="badge badge-<?php echo $rule['status'] === 'APPROVED' ? 'success' : ($rule['status'] === 'VALIDATED' ? 'info' : 'warning'); ?>"><?php echo h($definitionStatusText[$rule['status']] ?? $rule['status']); ?></span></td><td><code><?php echo h(json_encode($payload['parameters'] ?? [], JSON_UNESCAPED_SLASHES)); ?></code></td><td><code><?php echo h(substr($rule['canonical_hash'], 0, 12)); ?></code></td><td>
        <?php if ($rule['status'] === 'APPROVED') { ?><form method="post" action="definition_action.php" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="action" value="clone_rule"><input type="hidden" name="source_id" value="<?php echo h((string)$rule['id']); ?>"><input type="text" name="version" value="<?php echo h($service->nextRuleVersion($rule['rule_code'])); ?>" pattern="v[0-9]+\.[0-9]+" class="form-control form-control-sm d-inline-block" style="width:80px"><button class="btn btn-sm btn-primary">Create New Version</button></form><?php } elseif ($rule['status'] === 'DRAFT') { ?><a class="btn btn-sm btn-outline-primary" href="definition_action.php?rule_id=<?php echo h((string)$rule['id']); ?>">Edit Draft</a><?php } elseif ($rule['status'] === 'VALIDATED') { ?><form method="post" action="definition_action.php" class="d-inline mr-1"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reopen_rule"><input type="hidden" name="id" value="<?php echo h((string)$rule['id']); ?>"><button class="btn btn-sm btn-outline-secondary">Reopen as Draft</button></form><form method="post" action="definition_action.php" class="d-inline" onsubmit="return confirm('Approve <?php echo h($rule['rule_code'] . ':' . $rule['rule_version']); ?>? Parameters: <?php echo h(json_encode($payload['parameters'] ?? [], JSON_UNESCAPED_SLASHES)); ?>. Hash: <?php echo h($rule['canonical_hash']); ?>. Approval makes this version available for dataset preparation. Approved versions cannot be edited.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="approve_rule"><input type="hidden" name="id" value="<?php echo h((string)$rule['id']); ?>"><button class="btn btn-sm btn-success">Approve</button></form><?php } ?></td></tr>
    <?php } ?></tbody></table></div></div></div>

    <div class="card shadow mb-4"><div class="card-header py-3"><h6 class="m-0 font-weight-bold text-primary">Label Definitions</h6></div><div class="card-body"><div class="table-responsive"><table class="table table-bordered table-sm"><thead><tr><th>Code</th><th>Version</th><th>Status</th><th>Ordered Rules</th><th>Hash</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($definitions['labels'] as $label) { $refs = array_map(static fn(array $rule): string => $rule['rule_code'] . ':' . $rule['rule_version'], $label['ordered_rules']); ?>
        <tr><td><?php echo h($label['label_definition_code']); ?></td><td><?php echo h($label['label_definition_version']); ?></td><td><span class="badge badge-<?php echo $label['status'] === 'APPROVED' ? 'success' : ($label['status'] === 'VALIDATED' ? 'info' : 'warning'); ?>"><?php echo h($definitionStatusText[$label['status']] ?? $label['status']); ?></span></td><td><?php echo h(implode(' -> ', $refs)); ?></td><td><code><?php echo h(substr($label['canonical_hash'], 0, 12)); ?></code></td><td>
        <?php if ($label['status'] === 'APPROVED') { ?><form method="post" action="definition_action.php" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="action" value="clone_label"><input type="hidden" name="source_id" value="<?php echo h((string)$label['id']); ?>"><input type="text" name="version" value="<?php echo h($service->nextLabelVersion($label['label_definition_code'])); ?>" pattern="v[0-9]+\.[0-9]+" class="form-control form-control-sm d-inline-block" style="width:80px"><button class="btn btn-sm btn-primary">Create New Version</button></form><?php } elseif ($label['status'] === 'DRAFT') { ?><a class="btn btn-sm btn-outline-primary" href="definition_action.php?label_id=<?php echo h((string)$label['id']); ?>">Edit Draft</a><?php } elseif ($label['status'] === 'VALIDATED') { ?><form method="post" action="definition_action.php" class="d-inline mr-1"><?php echo csrf_field(); ?><input type="hidden" name="action" value="reopen_label"><input type="hidden" name="id" value="<?php echo h((string)$label['id']); ?>"><button class="btn btn-sm btn-outline-secondary">Reopen as Draft</button></form><form method="post" action="definition_action.php" class="d-inline" onsubmit="return confirm('Approve <?php echo h($label['label_definition_code'] . ':' . $label['label_definition_version']); ?>? Rules: <?php echo h(implode(' -> ', $refs)); ?>. Hash: <?php echo h($label['canonical_hash']); ?>. Approval makes this version available for dataset preparation. Approved versions cannot be edited.');"><?php echo csrf_field(); ?><input type="hidden" name="action" value="approve_label"><input type="hidden" name="id" value="<?php echo h((string)$label['id']); ?>"><button class="btn btn-sm btn-success">Approve</button></form><?php } ?></td></tr>
    <?php } ?></tbody></table></div></div></div>
</div>
<?php include(SHARED_PATH . '/footer.php'); ?>
<?php include(SHARED_PATH . '/footer_script.php'); ?>
