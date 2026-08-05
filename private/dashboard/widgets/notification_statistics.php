<?php
$dashboardCharts = $dashboard_notification_statistics['charts'] ?? [];
$dashboardCards = $dashboard_notification_statistics['summary_cards'] ?? [];
$dashboardTables = $dashboard_notification_statistics['tables'] ?? [];
$dashboardMeta = $dashboard_notification_statistics['meta'] ?? [];
$dashboardEmptyMessage = $dashboard_notification_statistics['empty_message'] ?? t('dashboard', 'no_data');
$scopeWarningMessage = trim((string) ($dashboardMeta['scope_warning'] ?? ($dashboard_scope_warning_message ?? '')));

$palette = [
    '#4e73df', '#1cc88a', '#36b9cc', '#f6c23e', '#e74a3b', '#858796', '#5a5c69'
];
?>

<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('dashboard', 'notification_statistics')); ?></h6>
    </div>
    <div class="card-body">
        <?php if (!empty($dashboardMeta)) { ?>
            <div class="small text-muted mb-3">
                <?php if (!empty($dashboardMeta['data_as_of'])) { ?>
                    <div><?php echo h(t('dashboard', 'data_as_of')); ?>: <?php echo h((string) $dashboardMeta['data_as_of']); ?></div>
                <?php } ?>
                <?php if (!empty($dashboardMeta['refresh_method'])) { ?>
                    <div><?php echo h(t('dashboard', 'refresh_method')); ?>: <?php echo h((string) $dashboardMeta['refresh_method']); ?></div>
                <?php } ?>
                <?php if (!empty($dashboardMeta['window'])) { ?>
                    <div><?php echo h((string) $dashboardMeta['window']); ?></div>
                <?php } ?>
                <?php if (!empty($dashboardMeta['scope_description'])) { ?>
                    <div><?php echo h((string) $dashboardMeta['scope_description']); ?></div>
                <?php } ?>
            </div>
        <?php } ?>

        <?php if ($scopeWarningMessage !== '') { ?>
            <div class="alert alert-warning" role="alert">
                <?php echo h($scopeWarningMessage); ?>
            </div>
        <?php } ?>

        <?php if (!empty($dashboardCards)) { ?>
            <div class="row mb-3">
                <?php foreach ($dashboardCards as $card) { ?>
                    <?php $cardValue = (string) ($card['value'] ?? '0'); ?>
                    <?php if (trim($cardValue) === '') { continue; } ?>
                    <div class="col-md-6 mb-3">
                        <div class="border-left-primary shadow-sm p-3 h-100">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">
                                <?php echo h((string) ($card['label'] ?? '')); ?>
                            </div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php echo h($cardValue); ?>
                            </div>
                        </div>
                    </div>
                <?php } ?>
            </div>
        <?php } ?>

        <?php
        $visibleCharts = [];
        foreach ($dashboardCharts as $chart) {
            $values = $chart['values'] ?? [];
            if (array_sum(array_map('intval', $values)) > 0) {
                $visibleCharts[] = $chart;
            }
        }

        $visibleTables = [];
        foreach ($dashboardTables as $table) {
            if (!empty($table['rows'])) {
                $visibleTables[] = $table;
            }
        }

        $hasSummaryCards = !empty($dashboardCards);
        $hasVisibleCharts = !empty($visibleCharts);
        $hasVisibleTables = !empty($visibleTables);
        ?>

        <?php if ($hasVisibleCharts) { ?>
            <script src="<?php echo url_for('/assets/chart.js/Chart.min.js'); ?>"></script>

            <?php
            $normalizeChartLabel = function ($label) {
                $normalizedLabel = trim((string) $label);
                if ($normalizedLabel === '' || strtolower($normalizedLabel) === 'undefined' || strtolower($normalizedLabel) === 'null') {
                    return t('dashboard', 'not_available');
                }

                $normalizedLabel = str_replace(['_', '-'], ' ', $normalizedLabel);
                return ucwords(strtolower($normalizedLabel));
            };

            $primaryCharts = [];
            $workflowCharts = [];
            foreach ($visibleCharts as $chart) {
                $chartTitle = (string) ($chart['title'] ?? '');
                $isWorkflowChart = stripos($chartTitle, t('dashboard', 'workflow_status_distribution')) !== false || stripos($chartTitle, 'workflow') !== false;
                if ($isWorkflowChart) {
                    $workflowCharts[] = $chart;
                } else {
                    $primaryCharts[] = $chart;
                }
            }
            ?>

            <?php if (!empty($primaryCharts)) { ?>
                <div class="row">
                    <?php foreach ($primaryCharts as $chart) { ?>
                        <?php
                        $chartId = 'dashboardChart_' . h((string) ($chart['id'] ?? uniqid('chart_', true)));
                        $chartTitle = (string) ($chart['title'] ?? t('dashboard', 'notification_statistics'));
                        $chartType = strtolower((string) ($chart['type'] ?? 'bar'));
                        $values = $chart['values'] ?? [];
                        $pairs = [];
                        foreach (($chart['labels'] ?? []) as $index => $label) {
                            $normalizedLabel = $normalizeChartLabel($label);
                            $value = (int) ($values[$index] ?? 0);
                            if ($value <= 0) {
                                continue;
                            }
                            $pairs[] = ['label' => $normalizedLabel, 'value' => $value];
                        }

                        $isActivityChart = stripos($chartTitle, t('dashboard', 'activity_distribution')) !== false || stripos($chartTitle, 'activity') !== false;
                        if ($isActivityChart) {
                            usort($pairs, function ($left, $right) {
                                return $right['value'] <=> $left['value'];
                            });
                        }

                        $chartLabels = array_map(function ($item) { return $item['label']; }, $pairs);
                        $chartValues = array_map(function ($item) { return $item['value']; }, $pairs);
                        ?>
                        <div class="col-xl-6 col-lg-6 mb-4">
                            <div class="card border-left-light shadow h-100 dashboard-chart-card">
                                <div class="card-header py-2">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <?php echo h($chartTitle); ?>
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <div class="chart-shell">
                                        <canvas id="<?php echo $chartId; ?>"></canvas>
                                    </div>
                                    <script>
                                        (function () {
                                            if (typeof Chart === 'undefined') {
                                                return;
                                            }

                                            const canvas = document.getElementById('<?php echo $chartId; ?>');
                                            if (!canvas) {
                                                return;
                                            }

                                            new Chart(canvas, {
                                                type: <?php echo json_encode($chartType === 'line' ? 'line' : 'bar'); ?>,
                                                data: {
                                                    labels: <?php echo json_encode($chartLabels); ?>,
                                                    datasets: [{
                                                        label: <?php echo json_encode($isActivityChart ? t('dashboard', 'activity') : $chartTitle); ?>,
                                                        data: <?php echo json_encode($chartValues); ?>,
                                                        borderWidth: 2,
                                                        borderColor: '#4e73df',
                                                        backgroundColor: <?php echo json_encode($palette); ?>,
                                                        fill: <?php echo json_encode($chartType === 'line'); ?>,
                                                        tension: 0.3
                                                    }]
                                                },
                                                options: {
                                                    maintainAspectRatio: false,
                                                    responsive: true,
                                                    indexAxis: <?php echo json_encode($isActivityChart ? 'y' : 'x'); ?>,
                                                    plugins: {
                                                        legend: {
                                                            display: false
                                                        },
                                                        tooltip: {
                                                            callbacks: {
                                                                label: function (context) {
                                                                    const value = context.parsed.y ?? context.parsed;
                                                                    return value.toLocaleString();
                                                                }
                                                            }
                                                        }
                                                    },
                                                    elements: {
                                                        point: {
                                                            radius: 0
                                                        }
                                                    },
                                                    scales: {
                                                        x: {
                                                            beginAtZero: true,
                                                            ticks: {
                                                                precision: 0,
                                                                maxRotation: 0,
                                                                autoSkip: true
                                                            }
                                                        },
                                                        y: {
                                                            beginAtZero: true,
                                                            ticks: {
                                                                precision: 0,
                                                                maxRotation: 0,
                                                                autoSkip: true
                                                            }
                                                        }
                                                    }
                                                }
                                            });
                                        })();
                                    </script>
                                </div>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            <?php } ?>

            <?php if (!empty($workflowCharts)) { ?>
                <?php foreach ($workflowCharts as $chart) { ?>
                    <?php
                    $chartId = 'dashboardChart_' . h((string) ($chart['id'] ?? uniqid('chart_', true)));
                    $chartTitle = (string) ($chart['title'] ?? t('dashboard', 'workflow_status'));
                    $values = $chart['values'] ?? [];
                    $labels = [];
                    $chartValues = [];
                    foreach (($chart['labels'] ?? []) as $index => $label) {
                        $normalizedLabel = $normalizeChartLabel($label);
                        $value = (int) ($values[$index] ?? 0);
                        if ($value <= 0) {
                            continue;
                        }
                        $labels[] = $normalizedLabel;
                        $chartValues[] = $value;
                    }

                    $workflowLegend = [];
                    $workflowTotal = array_sum($chartValues);
                    foreach ($labels as $index => $label) {
                        $labelUpper = strtoupper((string) $label);
                        if (in_array($labelUpper, ['ACTIVE', 'COMPLETED'], true) && ($chartValues[$index] ?? 0) > 0) {
                            $workflowLegend[] = [
                                'label' => $label,
                                'value' => (int) $chartValues[$index],
                                'percent' => $workflowTotal > 0 ? round(((int) $chartValues[$index] / $workflowTotal) * 100, 1) : 0,
                            ];
                        }
                    }
                    ?>
                    <div class="row mt-2">
                        <div class="col-12">
                            <div class="card border-left-light shadow h-100 dashboard-chart-card dashboard-chart-card-workflow">
                                <div class="card-header py-2">
                                    <h6 class="m-0 font-weight-bold text-primary">
                                        <?php echo h($chartTitle); ?>
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <div class="row align-items-center">
                                        <div class="col-lg-5 mb-3">
                                            <div class="small text-muted mb-2">
                                                <?php echo h(t('dashboard', 'workflow_status')); ?>
                                            </div>
                                            <?php foreach ($workflowLegend as $item) { ?>
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <span class="font-weight-bold text-gray-700"><?php echo h((string) $item['label']); ?></span>
                                                    <span class="text-gray-700"><?php echo h($item['percent'] . '%'); ?></span>
                                                </div>
                                            <?php } ?>
                                            <div class="mt-3 text-muted">
                                                <?php echo h(t('dashboard', 'count')); ?>: <?php echo number_format((int) $workflowTotal); ?>
                                            </div>
                                        </div>
                                        <div class="col-lg-7">
                                            <div class="chart-shell chart-shell-workflow">
                                                <canvas id="<?php echo $chartId; ?>"></canvas>
                                            </div>
                                        </div>
                                    </div>
                                    <script>
                                        (function () {
                                            if (typeof Chart === 'undefined') {
                                                return;
                                            }

                                            const canvas = document.getElementById('<?php echo $chartId; ?>');
                                            if (!canvas) {
                                                return;
                                            }

                                            new Chart(canvas, {
                                                type: 'doughnut',
                                                data: {
                                                    labels: <?php echo json_encode($labels); ?>,
                                                    datasets: [{
                                                        data: <?php echo json_encode($chartValues); ?>,
                                                        borderWidth: 2,
                                                        borderColor: '#ffffff',
                                                        backgroundColor: ['#4e73df', '#1cc88a', '#36b9cc', '#f6c23e'],
                                                    }]
                                                },
                                                options: {
                                                    maintainAspectRatio: false,
                                                    responsive: true,
                                                    plugins: {
                                                        legend: {
                                                            display: false
                                                        }
                                                    }
                                                }
                                            });
                                        })();
                                    </script>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php } ?>
            <?php } ?>
        <?php } ?>

        <?php if ($hasVisibleTables) { ?>
            <div class="row">
                <?php foreach ($visibleTables as $table) { ?>
                    <div class="col-xl-6 col-lg-6 mb-4">
                        <div class="card border-left-light shadow h-100">
                            <div class="card-header py-2">
                                <h6 class="m-0 font-weight-bold text-primary"><?php echo h((string) ($table['title'] ?? '')); ?></h6>
                            </div>
                            <div class="card-body p-0">
                                <?php if (!empty($table['rows'])) { ?>
                                    <div class="table-responsive">
                                        <table class="table table-sm mb-0">
                                            <thead class="thead-light">
                                                <tr>
                                                    <th><?php echo h((string) ($table['columns'][0] ?? '')); ?></th>
                                                    <th class="text-right"><?php echo h((string) ($table['columns'][1] ?? '')); ?></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($table['rows'] as $row) { ?>
                                                    <tr>
                                                        <td><?php echo h((string) ($row[$table['key_label']] ?? '-')); ?></td>
                                                        <td class="text-right"><?php echo number_format((int) ($row[$table['key_value']] ?? 0)); ?></td>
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
                    </div>
                <?php } ?>
            </div>
        <?php } ?>

        <?php if (!$hasSummaryCards && !$hasVisibleCharts && !$hasVisibleTables) { ?>
            <div class="alert alert-light border text-muted mb-0">
                <?php echo h((string) $dashboardEmptyMessage); ?>
            </div>
        <?php } ?>
    </div>
</div>