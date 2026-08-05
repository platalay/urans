<div class="card shadow h-100">
    <div class="card-header">
        <h6 class="m-0 font-weight-bold text-primary">
            <?php echo t('dashboard', 'quick_actions'); ?>
        </h6>
    </div>

    <div class="card-body">
        <?php if (!empty($quick_actions)) { ?>
            <?php foreach ($quick_actions as $action) { ?>
                <a href="<?php echo h((string) ($action['url'] ?? '#')); ?>" class="btn btn-<?php echo h((string) ($action['style'] ?? 'primary')); ?> btn-sm btn-block mb-2">
                    <i class="<?php echo h((string) ($action['icon'] ?? 'fas fa-link')); ?> mr-1"></i>
                    <?php echo h((string) ($action['label'] ?? '')); ?>
                </a>
            <?php } ?>
        <?php } else { ?>
            <div class="text-muted"><?php echo h(t('dashboard', 'no_data')); ?></div>
        <?php } ?>
    </div>
</div>