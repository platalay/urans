<?php

$neighboringPpsRange = StatisticsService::rollingYearRange();
$neighboringPpsMonthly = StatisticsService::monthlyUniqueVessels($neighboringPpsRange['start'], $neighboringPpsRange['end']);
$neighboringPpsLabels = array_map(static function (string $month): string {
    return t('statistics', 'month_' . (int) substr($month, 5, 2)) . ' ' . substr($month, 0, 4);
}, $neighboringPpsMonthly['months']);
