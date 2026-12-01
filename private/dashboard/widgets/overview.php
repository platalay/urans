<?php
$overview = $overview ?? [];
$scopeWarningMessage = trim((string) ($dashboard_scope_warning_message ?? ''));
$overviewColumnClass = ($session->role ?? '') === 'neighboring' ? 'col-xl-4 col-md-4 mb-4' : 'col-xl-3 col-md-6 mb-4';
?>

<?php if ($scopeWarningMessage !== ''): ?>
    <div class="alert alert-warning" role="alert">
        <?php echo h($scopeWarningMessage); ?>
    </div>
<?php endif; ?>

<div class="row">
    <?php foreach ($overview as $card): ?>
        <div class="<?php echo h($overviewColumnClass); ?>">
            <div class="card border-left-<?php echo htmlspecialchars($card['color']); ?> shadow h-100 py-2 <?php echo (($card['label'] ?? '') === 'active_model') ? 'dashboard-active-model-card' : 'dashboard-overview-card'; ?>">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-<?php echo htmlspecialchars($card['color']); ?> text-uppercase mb-1">
                                <?php echo t('dashboard', $card['label']); ?>
                            </div>

                            <?php $valueCssClass = (($card['label'] ?? '') === 'active_model') ? 'dashboard-active-model-value' : 'dashboard-kpi-value'; ?>
                            <div class="h5 mb-0 font-weight-bold text-gray-800 <?php echo h($valueCssClass); ?>">
                                <?php
                                $value = $card['value'] ?? 0;

                                if (is_numeric($value)) {
                                    echo number_format((float)$value);
                                } else {
                                    echo h($value);
                                }
                                ?>

                                <?php if (!empty($card['unit'])): ?>
                                    <small class="text-muted font-weight-normal">
                                        <?php echo t('dashboard', $card['unit']); ?>
                                    </small>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($card['meta']) && is_array($card['meta'])): ?>
                                <div class="small text-muted mt-2 dashboard-card-meta<?php echo (($card['label'] ?? '') === 'active_model') ? ' dashboard-active-model-meta' : ''; ?>">
                                    <?php foreach ($card['meta'] as $metaLine): ?>
                                        <div><?php echo h((string) $metaLine); ?></div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($card['link']) && !empty($card['link_label'])): ?>
                                <div class="mt-2">
                                    <a href="<?php echo h((string) $card['link']); ?>" class="small"><?php echo h((string) $card['link_label']); ?></a>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-auto">
                            <i class="<?php echo htmlspecialchars($card['icon']); ?> fa-2x text-gray-300"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>