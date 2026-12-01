<?php
// This partial consumes the V2 result only; the caller selects it by version.
require_once __DIR__ . '/vessel_risk_reason.php';
$vr2 = is_array($vessel_risk ?? null) ? $vessel_risk : [];
$vr2t = static function ($key) { return t('vessel_risk_configuration', $key); };
$vr2value = static function ($value) {
    if ($value === null || $value === '') return 'N/A';
    if (is_scalar($value)) return (string) $value;
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
};
$vr2params = is_array($vr2['parameters'] ?? null) ? $vr2['parameters'] : [];
$vr2config = is_array($vr2['configuration'] ?? null) ? $vr2['configuration'] : [];
$vr2thresholds = static function ($thresholds) use ($vr2t, $vr2value) {
    if (!is_array($thresholds) || $thresholds === []) return $vr2value($thresholds);
    $values = [];
    foreach ($thresholds as $key => $value) {
        $label = $vr2t($key);
        if ($label === $key) {
            error_log('Missing Vessel Risk threshold translation: ' . $key);
            $label = $vr2t('unknown_field');
        }
        $values[] = $label . ': ' . $vr2value($value);
    }
    return implode('; ', $values);
};
?>
<section class="card shadow mb-4" id="vessel-risk-v2">
  <div class="card-header"><h2 class="h5 mb-0"><?= h($vr2t('result_title')) ?></h2></div>
  <div class="card-body">
    <p class="alert alert-info"><?= h($vr2t('live_off')) ?></p>
    <p class="alert alert-warning"><?= h($vr2t('low_warning')) ?></p>
    <?php if (!empty($vr2['provisional'])): ?><p class="alert alert-warning"><?= h($vr2t('provisional')) ?></p><?php elseif (($vr2['final_level'] ?? '') === 'INSUFFICIENT_DATA'): ?><p class="alert alert-warning"><?= h($vr2t('insufficient_data')) ?></p><?php endif; ?>
    <dl class="row">
      <?php foreach (['final_level','score_level','overall_score','weighted_coverage','available_parameters','na_parameters','assessment_reference_at','assessed_at'] as $field): ?>
        <dt class="col-sm-4"><?= h($vr2t($field)) ?></dt>
        <dd class="col-sm-8"><?php if ($field === 'overall_score' && isset($vr2[$field]) && is_numeric($vr2[$field])): ?><?= h(number_format((float) $vr2[$field], 2, '.', '')) ?> <small>(<?= h($vr2t('unrounded_score')) ?>: <?= h($vr2value($vr2[$field])) ?>)</small><?php elseif (in_array($field, ['final_level','score_level'], true) && ($vr2[$field] ?? null) === 'INSUFFICIENT_DATA'): ?><?= h($vr2t('level_insufficient_data')) ?><?php else: ?><?= h($vr2value($vr2[$field] ?? null)) ?><?php endif; ?><?php if ($field === 'available_parameters'): ?> / <?= h($vr2value($vr2['total_parameters'] ?? null)) ?><?php elseif ($field === 'weighted_coverage' && isset($vr2[$field])): ?>%<?php elseif (in_array($field,['assessment_reference_at','assessed_at'],true) && isset($vr2[$field])): ?> (Asia/Bangkok)<?php endif; ?></dd>
      <?php endforeach; ?>
      <dt class="col-sm-4"><?= h($vr2t('configuration')) ?></dt>
      <dd class="col-sm-8" style="overflow-wrap:anywhere">#<?= h($vr2value($vr2config['id'] ?? null)) ?> / <?= h($vr2value($vr2config['version_no'] ?? null)) ?> / <?= h($vr2value($vr2config['hash'] ?? null)) ?> / <?= h($vr2value($vr2['version'] ?? null)) ?></dd>
      <dt class="col-sm-4"><?= h($vr2t('baseline_date')) ?></dt>
      <dd class="col-sm-8"><?= h($vr2value($vr2config['payload']['baseline_date'] ?? null)) ?></dd>
      <dt class="col-sm-4"><?= h($vr2t('override_reasons')) ?></dt>
      <dd class="col-sm-8" style="overflow-wrap:anywhere">
        <?php foreach ($vr2['override_reasons'] ?? [] as $reason): ?>
          <p><strong><?= h($vr2t(strtolower($reason['parameter']) . '_override_reason')) ?></strong></p>
        <?php endforeach; ?>
        <?= h($vr2value(!empty($vr2['override_reasons']) ? $vr2['override_reasons'] : null)) ?>
      </dd>
    </dl>
    <h3 class="h5"><?= h($vr2t('parameters')) ?></h3>
    <?php foreach (['P01','P02','P03','P04','P05','P06','P07','P08','P09'] as $code):
      $parameter = is_array($vr2params[$code] ?? null) ? $vr2params[$code] : []; ?>
      <details class="border rounded p-2 mb-2">
        <summary><strong><?= h($code . ' — ' . $vr2t(strtolower($code))) ?></strong> — <?= h($vr2value($parameter['level'] ?? null)) ?></summary>
        <?php if (isset($parameter['weight']) && (float) $parameter['weight'] === 0.0 && isset($parameter['score'])): ?><p><?= h($vr2t('zero_weight')) ?></p><?php endif; ?>
        <?php if ($code === 'P09'): ?><p><?= h($vr2t('p09_note')) ?></p><?php endif; ?>
        <?php if ($code === 'P02'): ?><p><?= h($vr2t('p02_exclusion')) ?></p><?php endif; ?>
        <dl class="row mb-0">
          <?php foreach (['level','score','weight','observed_value','reference_mean','history_count','reference_from','reference_to','signed_deviation','absolute_deviation','reason_code','raw_contribution','normalized_contribution','thresholds','evidence'] as $field):
            if ($code <= 'P06' && in_array($field,['reference_mean','signed_deviation','absolute_deviation'],true)) continue; ?>
            <dt class="col-sm-4"><?= h($vr2t($field)) ?></dt><dd class="col-sm-8"><span style="overflow-wrap:anywhere"><?= h($field === 'reason_code' && !empty($parameter[$field]) ? vessel_risk_reason_label($parameter[$field]) : ($field === 'thresholds' ? $vr2thresholds($parameter[$field] ?? null) : $vr2value($parameter[$field] ?? null))) ?></span></dd>
          <?php endforeach; ?>
        </dl>
      </details>
    <?php endforeach; ?>
  </div>
</section>
