<div class="card shadow h-100">
    <div class="card-header">
        <h6 class="m-0 font-weight-bold text-primary">
            <?php echo t('dashboard', 'quick_actions'); ?>
        </h6>
    </div>

    <div class="card-body">
        <a href="<?php echo url_for('/admin/users/index.php'); ?>" class="btn btn-primary btn-sm btn-block mb-2">
            <?php echo t('dashboard', 'manage_users'); ?>
        </a>

        <a href="<?php echo url_for('/admin/audit_logs/index.php'); ?>" class="btn btn-secondary btn-sm btn-block mb-2">
            <?php echo t('dashboard', 'view_audit_logs'); ?>
        </a>

        <a href="<?php echo url_for('/admin/notifications/index.php'); ?>" class="btn btn-info btn-sm btn-block">
            <?php echo t('dashboard', 'view_notifications'); ?>
        </a>
    </div>
</div>