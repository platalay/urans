<div class="card shadow mb-4" id="neighboringPpsStatistics">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary"><?php echo h(t('dashboard', 'neighboring_monthly_unique_vessels')); ?></h6>
    </div>
    <div class="card-body">
        <div class="small text-muted mb-3">
            <div><?php echo h(t('dashboard', 'data_origin')); ?>: PPS</div>
            <div><?php echo h(t('dashboard', 'date') . ': ' . dashboard_format_as_of_date($neighboringPpsRange['start']) . ' - ' . dashboard_format_as_of_date($neighboringPpsRange['end'])); ?></div>
        </div>
        <div class="position-relative" style="height:360px;">
            <canvas id="neighboringMonthlyUniqueVessels" role="img"
                    aria-label="<?php echo h(t('dashboard', 'neighboring_monthly_unique_vessels')); ?>"></canvas>
        </div>
    </div>
</div>
<script src="<?php echo url_for('/assets/chart.js/Chart.min.js'); ?>"></script>
<script>
(function () {
    new Chart(document.getElementById('neighboringMonthlyUniqueVessels'), {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($neighboringPpsLabels, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            datasets: [{
                label: <?php echo json_encode(t('dashboard', 'neighboring_vessels_axis'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                data: <?php echo json_encode($neighboringPpsMonthly['values']); ?>,
                backgroundColor: '#4e73df'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            legend: { display: false },
            scales: {
                xAxes: [{
                    ticks: { autoSkip: false },
                    scaleLabel: {
                        display: true,
                        labelString: <?php echo json_encode(t('dashboard', 'neighboring_month_year_axis'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
                    }
                }],
                yAxes: [{
                    ticks: { beginAtZero: true, precision: 0 },
                    scaleLabel: {
                        display: true,
                        labelString: <?php echo json_encode(t('dashboard', 'neighboring_vessels_axis'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
                    }
                }]
            }
        }
    });
})();
</script>
