<?php
define('ROOT_PATH', dirname(dirname(__DIR__)));
require_once ROOT_PATH . '/private/initialize.php';

require_login();

$page_title = t('statistics', 'page_title');
$show_top_search = false;
$show_notifications = true;
$extra_css = [];
$extra_js = [
    url_for('/assets/chart.js/Chart.min.js'),
];

$statisticsPage = StatisticsService::buildPageData();
$statisticsRanges = $statisticsPage['ranges'];
$statisticsCards = $statisticsPage['cards'];
$statisticsSummaryTable = $statisticsPage['summary_table'];
$statisticsHasData = $statisticsPage['has_data'];
$page_script = '';

include(SHARED_PATH . '/header.php');
include(SHARED_PATH . '/sidebar.php');
include(SHARED_PATH . '/topbar.php');

if (!function_exists('statistics_format_value')) {
    function statistics_format_value($value, $precision)
    {
        return number_format((float) $value, (int) $precision);
    }
}

if (!function_exists('statistics_percent_text')) {
    function statistics_percent_text($value)
    {
        if ($value === null) {
            return t('statistics', 'percent_not_available');
        }

        return number_format((float) $value, 2) . '%';
    }
}
?>

<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h3 mb-1 text-gray-800"><?php echo h(t('statistics', 'page_title')); ?></h1>
            <p class="mb-1 text-muted"><?php echo h(t('statistics', 'page_subtitle')); ?></p>
            <div class="small text-muted">
                <div><?php echo h(t('statistics', 'current_ytd_label')); ?>: <?php echo h((string) $statisticsRanges['current']['label']); ?></div>
                <div><?php echo h(t('statistics', 'previous_ytd_label')); ?>: <?php echo h((string) $statisticsRanges['previous']['label']); ?></div>
            </div>
        </div>
    </div>

    <?php if (!$statisticsHasData) { ?>
        <div class="alert alert-light border text-muted mb-4">
            <?php echo h(t('statistics', 'empty_state')); ?>
        </div>
    <?php } else { ?>
        <div class="row">
            <?php foreach ($statisticsCards as $card) { ?>
                <?php
                $directionClass = 'secondary';
                if (($card['direction'] ?? '') === 'increase') {
                    $directionClass = 'success';
                } elseif (($card['direction'] ?? '') === 'decrease') {
                    $directionClass = 'danger';
                }
                ?>
                <div class="col-xl-4 col-md-6 mb-4">
                    <div class="card shadow h-100 py-2 border-left-<?php echo h($directionClass); ?>">
                        <div class="card-body">
                            <div class="text-xs font-weight-bold text-<?php echo h($directionClass); ?> text-uppercase mb-2">
                                <?php echo h(t('statistics', $card['label_key'])); ?>
                            </div>
                            <div class="h5 mb-2 font-weight-bold text-gray-800">
                                <?php echo h(statistics_format_value($card['current'], $card['precision'])); ?>
                                <small class="text-muted font-weight-normal"><?php echo h(t('statistics', $card['unit_key'])); ?></small>
                            </div>
                            <div class="small text-muted"><?php echo h(t('statistics', 'previous_ytd_short')); ?>: <?php echo h(statistics_format_value($card['previous'], $card['precision'])); ?></div>
                            <div class="small text-muted"><?php echo h(t('statistics', 'difference_label')); ?>: <?php echo h(statistics_format_value($card['difference'], $card['precision'])); ?></div>
                            <div class="small text-muted"><?php echo h(t('statistics', 'percent_change_label')); ?>: <?php echo h(statistics_percent_text($card['percent_change'])); ?></div>
                            <div class="small font-weight-bold text-<?php echo h($directionClass); ?> mt-1"><?php echo h(t('statistics', 'direction_' . $card['direction'])); ?></div>
                        </div>
                    </div>
                </div>
            <?php } ?>
        </div>

        <?php
        $chartBlocks = [
            'monthly_port_entry_chart',
            'monthly_quantity_chart',
            'major_species_chart',
            'top_ports_chart',
        ];
        $chartPayloads = [];
        foreach ($chartBlocks as $chartKey) {
            $chart = $statisticsPage[$chartKey] ?? [];
            $hasSeriesData = false;
            foreach (($chart['series'] ?? []) as $series) {
                foreach (($series['data'] ?? []) as $value) {
                    if ($value !== null && (float) $value > 0) {
                        $hasSeriesData = true;
                        break 2;
                    }
                }
            }

            if ($hasSeriesData) {
                $chartPayloads[$chartKey] = $chart;
            }
        }

        $chartUnitLabels = [];
        foreach ($chartPayloads as $chartKey => $chart) {
            $chartUnitLabels[$chartKey] = t('statistics', $chart['unit_key'] ?? 'trip_unit');
        }

        $page_script = "document.addEventListener('DOMContentLoaded', function () {\n"
            . "    if (typeof Chart === 'undefined') { return; }\n"
            . '    const chartConfigs = ' . json_encode($chartPayloads, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n"
            . '    const chartUnitLabels = ' . json_encode($chartUnitLabels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ";\n"
            . "    const palette = ['#4e73df', '#1cc88a'];\n"
            . "    Object.keys(chartConfigs).forEach(function (chartKey) {\n"
            . "        const chart = chartConfigs[chartKey];\n"
            . "        const canvas = document.getElementById(chartKey);\n"
            . "        if (!canvas) { return; }\n"
            . "        new Chart(canvas, {\n"
            . "            type: 'horizontalBar',\n"
            . "            data: {\n"
            . "                labels: chart.labels || [],\n"
            . "                datasets: (chart.series || []).map(function (series, index) {\n"
            . "                    return {\n"
            . "                        label: series.label,\n"
            . "                        data: series.data || [],\n"
            . "                        backgroundColor: palette[index % palette.length],\n"
            . "                        borderColor: palette[index % palette.length],\n"
            . "                        borderWidth: 1\n"
            . "                    };\n"
            . "                })\n"
            . "            },\n"
            . "            options: {\n"
            . "                maintainAspectRatio: false,\n"
            . "                responsive: true,\n"
            . "                legend: { display: true },\n"
            . "                tooltips: {\n"
            . "                    callbacks: {\n"
            . "                        label: function (tooltipItem, data) {\n"
            . "                            const dataset = data.datasets[tooltipItem.datasetIndex] || {};\n"
            . "                            const unitLabel = chartUnitLabels[chartKey] || '';\n"
            . "                            return (dataset.label || '') + ': ' + tooltipItem.xLabel + (unitLabel ? ' ' + unitLabel : '');\n"
            . "                        }\n"
            . "                    }\n"
            . "                },\n"
            . "                scales: {\n"
            . "                    xAxes: [{ ticks: { beginAtZero: true } }],\n"
            . "                    yAxes: [{ barPercentage: 0.7, categoryPercentage: 0.7 }]\n"
            . "                }\n"
            . "            }\n"
            . "        });\n"
            . "    });\n"
            . "});";
        ?>

        <div class="row">
            <?php foreach ($chartPayloads as $chartKey => $chart) { ?>
                <div class="col-xl-6 col-lg-6 mb-4">
                    <div class="card shadow h-100">
                        <div class="card-header py-3">
                            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('statistics', $chart['title_key'])); ?></h6>
                        </div>
                        <div class="card-body">
                            <div style="height: 340px;">
                                <canvas id="<?php echo h($chartKey); ?>"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            <?php } ?>
        </div>

        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('statistics', 'comparison_table_title')); ?></h6>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th><?php echo h(t('statistics', 'table_item')); ?></th>
                                <th class="text-right"><?php echo h(t('statistics', 'table_current')); ?></th>
                                <th class="text-right"><?php echo h(t('statistics', 'table_previous')); ?></th>
                                <th class="text-right"><?php echo h(t('statistics', 'table_difference')); ?></th>
                                <th class="text-right"><?php echo h(t('statistics', 'table_percent_change')); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($statisticsSummaryTable as $row) { ?>
                                <tr>
                                    <td><?php echo h(t('statistics', $row['label_key'])); ?></td>
                                    <td class="text-right"><?php echo h(statistics_format_value($row['current'], $row['precision'])); ?></td>
                                    <td class="text-right"><?php echo h(statistics_format_value($row['previous'], $row['precision'])); ?></td>
                                    <td class="text-right"><?php echo h(statistics_format_value($row['difference'], $row['precision'])); ?></td>
                                    <td class="text-right"><?php echo h(statistics_percent_text($row['percent_change'])); ?></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php } ?>

    <div class="card shadow mb-4">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('statistics', 'data_freshness_title')); ?></h6>
        </div>
        <div class="card-body">
            <div class="small text-muted"><?php echo h(t('statistics', 'data_as_of')); ?>: <?php echo h((string) $statisticsPage['data_as_of']); ?></div>
            <div class="small text-muted"><?php echo h(t('statistics', 'last_updated')); ?>: <?php echo h((string) $statisticsPage['last_updated']); ?></div>
            <div class="small text-muted"><?php echo h(t('statistics', 'current_ytd_label')); ?>: <?php echo h((string) $statisticsRanges['current']['label']); ?></div>
            <div class="small text-muted"><?php echo h(t('statistics', 'previous_ytd_label')); ?>: <?php echo h((string) $statisticsRanges['previous']['label']); ?></div>
        </div>
    </div>
</div>

<?php
include(SHARED_PATH . '/footer.php');
include(SHARED_PATH . '/footer_script.php');
?>