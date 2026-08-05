<?php
$login_chart_id = 'loginTrendChart_' . h((string) ($session->role ?? 'role'));
$login_has_data = array_sum($login_statistics['trend_values'] ?? []) > 0;
?>

<div class="card shadow mb-4 dashboard-login-card">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('dashboard', 'login_statistics')); ?></h6>
    </div>
    <div class="card-body">
        <?php if (!empty($login_statistics['as_of'])) { ?>
            <div class="small text-muted mb-2">
                <?php echo h(t('dashboard', 'data_as_of')); ?>:
                <?php echo h(dashboard_format_as_of_date((string) $login_statistics['as_of'])); ?>
            </div>
        <?php } ?>

        <div class="row mb-3 text-center dashboard-metric-grid">
            <div class="col-md-4 col-sm-12 mb-3 mb-md-0">
                <div class="small text-muted"><?php echo h(t('dashboard', 'latest_day')); ?></div>
                <div class="h5 mb-0 font-weight-bold text-primary"><?php echo number_format((int) ($login_statistics['today'] ?? 0)); ?></div>
            </div>
            <div class="col-md-4 col-sm-12 mb-3 mb-md-0">
                <div class="small text-muted"><?php echo h(t('dashboard', 'last_7_days')); ?></div>
                <div class="h5 mb-0 font-weight-bold text-info"><?php echo number_format((int) ($login_statistics['week'] ?? 0)); ?></div>
            </div>
            <div class="col-md-4 col-sm-12 mb-3 mb-md-0">
                <div class="small text-muted"><?php echo h(t('dashboard', 'unique_users')); ?></div>
                <div class="h5 mb-0 font-weight-bold text-success"><?php echo number_format((int) ($login_statistics['unique_users_week'] ?? 0)); ?></div>
            </div>
        </div>

        <?php if ($login_has_data) { ?>
            <div class="chart-shell chart-shell-condensed">
                <canvas id="<?php echo $login_chart_id; ?>"></canvas>
            </div>

            <script src="<?php echo url_for('/assets/chart.js/Chart.min.js'); ?>"></script>
            <script>
                (function () {
                    if (typeof Chart === 'undefined') {
                        return;
                    }

                    const canvas = document.getElementById('<?php echo $login_chart_id; ?>');
                    if (!canvas) {
                        return;
                    }

                    new Chart(canvas, {
                        type: 'line',
                        data: {
                            labels: <?php echo json_encode($login_statistics['trend_labels'] ?? []); ?>,
                            datasets: [{
                                label: <?php echo json_encode(t('dashboard', 'login_statistics')); ?>,
                                data: <?php echo json_encode($login_statistics['trend_values'] ?? []); ?>,
                                borderColor: '#4e73df',
                                backgroundColor: 'rgba(78, 115, 223, 0.15)',
                                borderWidth: 2,
                                fill: true,
                                tension: 0.3
                            }]
                        },
                        options: {
                            maintainAspectRatio: false,
                            responsive: true,
                            plugins: {
                                legend: { display: false }
                            },
                            elements: {
                                point: {
                                    radius: 0
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        precision: 0
                                    }
                                }
                            }
                        }
                    });
                })();
            </script>
        <?php } else { ?>
            <div class="text-muted"><?php echo h(t('dashboard', 'no_recent_login_activity')); ?></div>
        <?php } ?>
    </div>
</div>