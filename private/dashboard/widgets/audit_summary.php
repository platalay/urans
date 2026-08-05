<div class="card shadow mb-4 dashboard-audit-card">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('dashboard', 'audit_summary')); ?></h6>
    </div>
    <div class="card-body">
        <?php if (!empty($audit_summary['as_of'])) { ?>
            <div class="small text-muted mb-2">
                <?php echo h(t('dashboard', 'data_as_of')); ?>:
                <?php echo h(dashboard_format_as_of_date((string) $audit_summary['as_of'])); ?>
            </div>
        <?php } ?>

        <div class="row text-center mb-3 dashboard-metric-grid">
            <div class="col-md-4 col-sm-12 mb-3 mb-md-0">
                <div class="small text-muted"><?php echo h(t('dashboard', 'latest_day')); ?></div>
                <div class="h5 mb-0 font-weight-bold text-primary"><?php echo number_format((int) ($audit_summary['today'] ?? 0)); ?></div>
            </div>
            <div class="col-md-4 col-sm-12 mb-3 mb-md-0">
                <div class="small text-muted"><?php echo h(t('dashboard', 'last_7_days')); ?></div>
                <div class="h5 mb-0 font-weight-bold text-info"><?php echo number_format((int) ($audit_summary['week'] ?? 0)); ?></div>
            </div>
            <div class="col-md-4 col-sm-12 mb-3 mb-md-0">
                <div class="small text-muted"><?php echo h(t('dashboard', 'last_30_days')); ?></div>
                <div class="h5 mb-0 font-weight-bold text-success"><?php echo number_format((int) ($audit_summary['month'] ?? 0)); ?></div>
            </div>
        </div>

        <?php if (!empty($audit_summary['top_actions'])) { ?>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th><?php echo h(t('dashboard', 'activity')); ?></th>
                            <th class="text-right"><?php echo h(t('dashboard', 'count')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($audit_summary['top_actions'] as $action) { ?>
                            <tr>
                                <td><?php echo h((string) ($action['action'] ?? '-')); ?></td>
                                <td class="text-right"><?php echo number_format((int) ($action['total'] ?? 0)); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($audit_summary['has_more'])) { ?>
                <div class="mt-3 text-right">
                    <a href="<?php echo h((string) ($audit_summary['view_more_url'] ?? '')); ?>" class="small font-weight-bold text-primary">
                        <?php echo h(t('dashboard', 'view_more')); ?>
                    </a>
                </div>
            <?php } ?>
        <?php } else { ?>
            <div class="text-muted"><?php echo h(t('dashboard', 'no_data')); ?></div>
        <?php } ?>
    </div>
</div>