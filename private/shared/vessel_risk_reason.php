<?php
declare(strict_types=1);

function vessel_risk_reason_label(string $code): string
{
    $key = 'reason_' . strtolower($code);
    $label = t('vessel_risk_configuration', $key);
    if ($label === $key) {
        error_log('Missing Vessel Risk reason translation: ' . $code);
        return t('vessel_risk_configuration', 'reason_unknown');
    }
    return $label;
}

function vessel_risk_validation_label(string $code): string
{
    $parameter = '';
    if (preg_match('/\A(P0[1-9]):(.+)\z/', $code, $matches)) {
        $parameter = $matches[1] . ': ';
        $code = $matches[2];
    }
    $fields = ['FINAL_MEDIUM_START'=>'medium_start','FINAL_HIGH_START'=>'high_start','MIN_COVERAGE'=>'coverage',
        'WEIGHT'=>'weight','SCORE_LOW'=>'score_low','SCORE_MEDIUM'=>'score_medium','SCORE_HIGH'=>'score_high',
        'REFERENCE_LENGTH'=>'reference_length','MIN_HISTORY'=>'min_history','REFERENCE_UNIT'=>'reference_unit',
        'ABS_LOWER'=>'abs_lower','ABS_UPPER'=>'abs_upper','PERCENTILE_LOWER'=>'percentile_lower',
        'PERCENTILE_UPPER'=>'percentile_upper'];
    $field = str_starts_with($code, 'INVALID_') ? substr($code, 8) : '';
    if (isset($fields[$field])) {
        return $parameter . t('vessel_risk_configuration', 'validation_invalid_field') . ' '
            . t('vessel_risk_configuration', $fields[$field]);
    }
    $key = 'validation_' . strtolower($code);
    $label = t('vessel_risk_configuration', $key);
    if ($label === $key) {
        error_log('Missing Vessel Risk validation translation: ' . $code);
        $label = t('vessel_risk_configuration', 'validation_unknown');
    }
    return $parameter . $label;
}
