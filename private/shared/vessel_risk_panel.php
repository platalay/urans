<?php if (($vessel_risk['version'] ?? null) === 'VESSEL_WEIGHTED_V2'): ?>
<div id="vessel-risk">
    <?php if ($vessel_risk_error !== null): ?>
        <div class="alert alert-danger"><?php echo h($vessel_risk_error); ?></div>
    <?php endif; ?>
    <?php include __DIR__ . '/vessel_risk_v2_panel.php'; ?>
</div>
<?php else: ?>
<div class="card shadow mb-4" id="vessel-risk">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('notification', 'vessel_risk')); ?></h6>
    </div>
    <div class="card-body">
        <p><?php echo h(t('notification', 'vr_independent')); ?></p>
        <p class="small text-muted"><?php echo h(t('vessel_risk_configuration', 'low_warning')); ?></p>
        <?php if ($vessel_risk_error !== null): ?>
            <div class="alert alert-danger"><?php echo h($vessel_risk_error); ?></div>
        <?php endif; ?>
        <?php if ($vessel_risk === null): ?>
            <div class="alert alert-warning">
                <?php
                $statusKey = $vessel_risk_state['status'] === 'NOT_ASSESSED'
                    ? 'vr_not_assessed' : 'vr_status_' . strtolower($vessel_risk_state['status']);
                if ($vessel_risk_state['status'] === 'FAILED' && ($vessel_risk_state['retryable'] ?? true) === false) {
                    $statusKey = 'vr_status_failed_no_snapshot';
                } elseif ($vessel_risk_state['status'] === 'UNAVAILABLE' && ($vessel_risk_state['retryable'] ?? true) === false) {
                    $statusKey = 'vr_status_unavailable_no_snapshot';
                }
                echo h(t('notification', $statusKey));
                ?>
                <?php if (!empty($vessel_risk_state['failure_code'])): ?>
                    <br><?php echo h(t('notification', 'vr_failure_reason')); ?>:
                    <?php echo h($vessel_risk_state['failure_code']); ?>
                    <?php if (empty($vessel_risk_state['retryable'])): ?>
                        <br><?php echo h(t('notification', 'vr_frozen_input_unavailable')); ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="text-success"><?php echo h(t('notification', 'vr_status_ready')); ?></p>
            <p>
                <strong><?php echo h(t('notification', 'vr_level_' . strtolower($vessel_risk['final_level']))); ?></strong>
                &mdash; <?php echo h(t('notification', 'vr_recommend_' . strtolower($vessel_risk['final_level']))); ?>
            </p>
            <p>
                <?php echo h(t('notification', 'vr_overall')); ?>:
                <?php echo $vessel_risk['overall_score'] === null ? 'N/A' : h(number_format($vessel_risk['overall_score'], 4)); ?>
                / 100
                (<?php echo h(t('notification', 'vr_level_' . strtolower($vessel_risk['percentile_level']))); ?>)
                &middot; <?php echo h(t('notification', 'vr_completeness')); ?>:
                <?php echo (int) $vessel_risk['available_parameters']; ?>/<?php echo (int) $vessel_risk['total_parameters']; ?>
                (<?php echo h(number_format($vessel_risk['completeness_percent'], 2)); ?>%)
            </p>
            <ul class="vessel-risk-parameters">
                <?php foreach ($vessel_risk['parameters'] as $parameter): ?>
                    <li data-parameter="<?php echo h($parameter['code']); ?>">
                        <strong><?php echo h(t('notification', 'vr_' . $parameter['code'])); ?></strong>:
                        <?php if ($parameter['score'] === null): ?>
                            N/A &mdash; <?php echo h(t('notification', 'vr_' . $parameter['reason'])); ?>
                        <?php else: ?>
                            <?php echo h(t('notification', 'vr_observed')); ?> <?php echo (int) $parameter['value']; ?>;
                            Percentile <?php echo h(number_format($parameter['score'], 4)); ?>
                            (<?php echo h(t('notification', 'vr_level_' . strtolower($parameter['level']))); ?>);
                            N = <?php echo count($parameter['reference_values']); ?>
                        <?php endif; ?>
                        <small class="text-muted">
                            [<?php echo h(t('notification', 'vr_source')); ?>:
                            <?php echo $parameter['source'] === null ? 'N/A' : h($parameter['source']); ?>
                            <?php if ($parameter['feature'] !== null): ?>
                                / <?php echo h($parameter['feature']); ?>
                                <?php if ($parameter['lookback_months'] !== null): ?>
                                    / <?php echo (int) $parameter['lookback_months']; ?> <?php echo h(t('notification', 'vr_months')); ?>
                                <?php endif; ?>
                            <?php endif; ?>]
                        </small>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="small text-muted"><?php echo h(t('notification', 'vr_license_scope')); ?></p>
            <p><?php echo h(t('notification', 'vr_rules')); ?>:
                <?php if ($vessel_risk['rules'] === []): ?>
                    <?php echo h(t('notification', 'vr_no_rules')); ?>
                <?php else: ?>
                    <?php foreach ($vessel_risk['rules'] as $rule): ?>
                        <span class="badge badge-secondary">
                            <?php echo h($rule['code'] . (isset($rule['dqf_code']) ? ' / ' . $rule['dqf_code'] : '')); ?>:
                            <?php echo h(t('notification', 'vr_level_' . strtolower($rule['level']))); ?>
                        </span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </p>
            <p class="small mb-0">
                <?php echo h(t('notification', 'vr_snapshot')); ?>:
                <?php echo h($vessel_risk['assessed_at']); ?> (Asia/Bangkok) /
                <?php echo h($vessel_risk['version']); ?> /
                <?php echo h($vessel_risk['published_contract']['model_run_id'] ?? t('notification', 'vr_published_model_unavailable')); ?>
                <?php if ($vessel_risk['published_contract']['reason'] !== null): ?>
                    &mdash; <?php echo h(t('notification', 'vr_' . $vessel_risk['published_contract']['reason'])); ?>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if (empty($vessel_risk_read_only) && ($vessel_risk_state['retryable'] ?? true) !== false): ?>
        <form method="post" action="<?php echo h(url_for('/inspector/notification/view.php?id=' . (int) $id . '#vessel-risk')); ?>" class="mt-3">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="retry_vessel_risk">
            <button type="submit" class="btn btn-outline-primary btn-sm"><?php echo h(t('notification', 'vr_retry')); ?></button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
