<?php
$overview = $overview ?? [];
?>

<div class="row">
    <?php foreach ($overview as $card): ?>
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-<?php echo htmlspecialchars($card['color']); ?> shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-<?php echo htmlspecialchars($card['color']); ?> text-uppercase mb-1">
                                <?php echo t('dashboard', $card['label']); ?>
                            </div>

                            <div class="h5 mb-0 font-weight-bold text-gray-800">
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