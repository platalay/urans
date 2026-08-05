<div class="card shadow mb-4 h-100">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('dashboard', 'user_statistics')); ?></h6>
    </div>
    <div class="card-body">
        <div class="mb-3">
            <div class="small text-muted"><?php echo h(t('dashboard', 'total_users')); ?></div>
            <div class="h4 mb-0 font-weight-bold text-gray-800"><?php echo number_format((int) ($user_statistics['total'] ?? 0)); ?></div>
        </div>

        <div class="mb-3">
            <div class="small text-muted"><?php echo h(t('dashboard', 'active_users')); ?></div>
            <div class="h5 mb-0 font-weight-bold text-success"><?php echo number_format((int) ($user_statistics['active'] ?? 0)); ?></div>
        </div>

        <?php if (!empty($user_statistics['by_role'])) { ?>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead>
                        <tr>
                            <th><?php echo h(t('dashboard', 'role')); ?></th>
                            <th class="text-right"><?php echo h(t('dashboard', 'count')); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($user_statistics['by_role'] as $row) { ?>
                            <tr>
                                <td><?php echo h((string) ($row['role'] ?? '-')); ?></td>
                                <td class="text-right"><?php echo number_format((int) ($row['total'] ?? 0)); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } else { ?>
            <div class="text-muted"><?php echo h(t('dashboard', 'no_data')); ?></div>
        <?php } ?>
    </div>
</div>