<?php $status_display = vessel_status_display($vessel, $status_licenses); ?>
<div data-vessel-status="<?= $status_display['active'] ? 'active' : 'inactive'; ?>">
    <span class="badge <?= $status_display['active'] ? 'badge-success' : 'badge-secondary'; ?>">
        <?= h(t('vessel', $status_display['active'] ? 'data_status_active' : 'data_status_inactive')); ?>
    </span>
    <?php foreach ($status_display['reasons'] as $status_reason) { ?>
        <span class="d-block small text-muted" data-vessel-status-reason="<?= h($status_reason); ?>"><?= h(t('vessel', $status_reason)); ?></span>
    <?php } ?>
    <?php if ($status_display['active'] && $status_display['reasons'] === []) { ?>
        <span class="d-block small text-muted" data-vessel-status-reason="status_valid_license"><?= h(t('vessel', 'status_valid_license')); ?></span>
    <?php } ?>
    <span class="d-block small text-muted" data-vessel-registry-status="<?= h((string) $vessel['data_status']); ?>">
        <?= h(t('vessel', 'registry_data_status')); ?>: <?= h(t('vessel', 'data_status_' . strtolower((string) $vessel['data_status']))); ?>
    </span>
</div>
