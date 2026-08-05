<div class="card shadow mb-4 h-100">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary">
            <?php echo h($recent_activities_title ?? t('dashboard', 'recent_activities')); ?>
        </h6>
    </div>
    <div class="card-body p-0">
        <?php if (!empty($recent_activities_rows) && !empty($recent_activities_columns)) { ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0">
                    <thead class="thead-light">
                        <tr>
                            <?php foreach ($recent_activities_columns as $column) { ?>
                                <th><?php echo h($column); ?></th>
                            <?php } ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_activities_rows as $row) { ?>
                            <tr>
                                <?php if (($session->role ?? '') === 'superuser' || ($session->role ?? '') === 'admin') { ?>
                                    <td><?php echo h((string) ($row['action'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($row['username'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($row['target_table'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($row['created_at'] ?? '-')); ?></td>
                                <?php } elseif (($session->role ?? '') === 'inspector') { ?>
                                    <td>
                                        <a href="<?php echo url_for('/inspector/notification/view.php?id=' . urlencode((string) ($row['id'] ?? 0))); ?>">
                                            #<?php echo h((string) ($row['id'] ?? '-')); ?>
                                        </a>
                                    </td>
                                    <td><?php echo h((string) ($row['notification_date'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($row['vessel_name'] ?? '-')); ?></td>
                                    <td><?php echo h(dashboard_activity_label((string) ($row['activity_type'] ?? ''))); ?></td>
                                    <td>
                                        <?php echo h((string) ($row['notification_status'] ?? '-')); ?>
                                        / <?php echo h((string) ($row['risk_status'] ?? '-')); ?>
                                    </td>
                                <?php } else { ?>
                                    <td><?php echo h((string) ($row['subject'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($row['data_type'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($row['status'] ?? '-')); ?></td>
                                    <td><?php echo h((string) ($row['updated_at'] ?? '-')); ?></td>
                                <?php } ?>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } else { ?>
            <div class="p-3 text-muted"><?php echo h(t('dashboard', 'no_data')); ?></div>
        <?php } ?>
    </div>
</div>