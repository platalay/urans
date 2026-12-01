<?php
declare(strict_types=1);
require_once __DIR__ . '/VesselRiskConfiguration.php';

final class VesselRiskEvaluatorV2
{
    public static function evaluate(array $configuration, array $bundle): array
    {
        $errors = VesselRiskConfiguration::validate($configuration);
        if ($errors !== []) {
            throw new InvalidArgumentException(implode('; ', $errors));
        }
        $vessel = filter_var($bundle['vessel_id'] ?? null, FILTER_VALIDATE_INT);
        $unidentified = array_key_exists('vessel_id', $bundle) && $bundle['vessel_id'] === null
            && isset($configuration['baseline_date']) && ($bundle['mode'] ?? null) === 'STRICT_PIT';
        if ($unidentified) {
            foreach (VesselRiskConfiguration::CODES as $code) {
                if (($bundle['parameters'][$code]['status'] ?? null) !== 'BLOCKED') {
                    throw new InvalidArgumentException('Unidentified vessel inputs must be blocked.');
                }
            }
            $vessel = null;
        }
        if ((!$unidentified && (!$vessel || $vessel < 1))
            || !in_array($bundle['mode'] ?? null, ['STRICT_PIT','EXPLORATORY_ASOF'], true)) {
            throw new InvalidArgumentException('Invalid Vessel Risk input identity or mode.');
        }
        $time = self::time($bundle['reference_at'] ?? '');
        $parameters = [];
        $overrides = [];
        $weightedScaled = 0;
        $availableWeightBp = 0;
        $available = 0;
        foreach ($configuration['parameters'] as $code => $settings) {
            $input = $bundle['parameters'][$code] ?? ['status' => 'BLOCKED', 'reason_code' => 'SOURCE_CONTRACT_UNCONFIRMED'];
            $item = ['code' => $code, 'level' => null, 'score' => null, 'weight' => (float) $settings['weight'],
                'observed_value' => null, 'reference_mean' => null, 'history_count' => null,
                'signed_deviation' => null, 'absolute_deviation' => null, 'reason_code' => null,
                'raw_contribution' => null, 'normalized_contribution' => null,
                'thresholds' => $settings, 'evidence' => [], 'reference_from' => null, 'reference_to' => null];
            $exploratory = $bundle['mode'] === 'EXPLORATORY_ASOF' && ($input['exploratory_proxy'] ?? false) === true;
            if (($input['status'] ?? '') !== 'READY') {
                $item['reason_code'] = $input['reason_code'] ?? 'SOURCE_CONTRACT_UNCONFIRMED';
            } elseif (($input['contract_confirmed'] ?? false) !== true && !$exploratory) {
                $item['reason_code'] = 'SOURCE_CONTRACT_UNCONFIRMED';
            } else {
                if ($code <= 'P06') {
                    $item = self::recency($item, $settings, $input, $time, $vessel, $configuration['baseline_date'] ?? null);
                } elseif ($code === 'P07') {
                    $item = self::catchVoyage($item, $settings, $input, $time, $vessel, $bundle['current_voyage_id'] ?? null);
                } else {
                    $item = self::entries($item, $settings, $input, $time, $vessel, $exploratory);
                }
            }
            if ($item['level'] !== null) {
                $item['score'] = (float) $settings['score_' . strtolower($item['level'])];
                $weightBp = (int) round($item['weight'] * 100);
                $contributionScaled = (int) round($item['score'] * 100) * $weightBp;
                $item['raw_contribution'] = $contributionScaled / 10000;
                $weightedScaled += $contributionScaled;
                $availableWeightBp += $weightBp;
                $available++;
            }
            if (isset($item['override'])) {
                $overrides[] = $item['override'];
                unset($item['override']);
            }
            $parameters[$code] = $item;
        }
        $totalWeightBp = array_sum(array_map(static fn(array $p): int => (int) round((float) $p['weight'] * 100),$configuration['parameters']));
        $totalWeight = $totalWeightBp / 100;
        $availableWeight = $availableWeightBp / 100;
        $numerator = $weightedScaled / 10000;
        $score = $availableWeightBp > 0 ? $weightedScaled / ($availableWeightBp * 100) : null;
        $coverage = 100 * $availableWeightBp / $totalWeightBp;
        // Compare rational scores without rounding across configurable classification boundaries.
        $comparisonNumerator = $weightedScaled * 100000000;
        $comparisonDenominator = $availableWeightBp * 100;
        $scoreLevel = $score === null ? 'INSUFFICIENT_DATA'
            : ($comparisonNumerator < (int) round((float) $configuration['final_medium_start'] * 100000000) * $comparisonDenominator
                ? 'LOW' : ($comparisonNumerator < (int) round((float) $configuration['final_high_start'] * 100000000) * $comparisonDenominator ? 'MEDIUM' : 'HIGH'));
        $final = $overrides !== [] ? 'HIGH' : ($score === null || $coverage < (float) $configuration['min_coverage']
            ? 'INSUFFICIENT_DATA' : $scoreLevel);
        $finalRuleReason = $overrides !== [] ? 'OVERRIDE_HIGH' : ($score === null ? 'NO_AVAILABLE_WEIGHT'
            : ($coverage < (float) $configuration['min_coverage'] ? 'BELOW_MINIMUM_COVERAGE' : 'SCORE_LEVEL'));
        foreach ($parameters as &$item) {
            if ($item['score'] !== null && $availableWeight > 0) {
                $item['normalized_contribution'] = (int) round($item['score'] * 100)
                    * (int) round($item['weight'] * 100) / ($availableWeightBp * 100);
            }
        }
        unset($item);
        return ['version' => VesselRiskConfiguration::ENGINE, 'result_schema_version' => '2',
            'vessel_master_id' => $vessel, 'assessment_reference_at' => $time->format('Y-m-d H:i:s.u'),
            'mode' => $bundle['mode'], 'operational_eligible' => $bundle['mode'] === 'STRICT_PIT'
                && ($overrides !== [] || ($score !== null && $coverage >= (float) $configuration['min_coverage'])),
            'parameters' => $parameters, 'overall_score' => $score, 'weighted_numerator' => $numerator,
            'available_weight' => $availableWeight, 'total_weight' => $totalWeight, 'weighted_coverage' => $coverage,
            'available_parameters' => $available, 'na_parameters' => 9 - $available, 'total_parameters' => 9,
            'score_level' => $scoreLevel, 'final_level' => $final, 'final_rule_reason' => $finalRuleReason,
            'override_reasons' => $overrides,
            'provisional' => $score !== null && $coverage < (float) $configuration['min_coverage'],
            'limitations' => $bundle['limitations'] ?? []];
    }

    public static function time(string $value): DateTimeImmutable
    {
        if (!preg_match('/\A\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})?\z/', $value)) {
            throw new InvalidArgumentException('A precise source timestamp is required.');
        }
        $date = new DateTimeImmutable($value, new DateTimeZone('Asia/Bangkok'));
        $warnings = DateTimeImmutable::getLastErrors();
        if (($warnings !== false && ($warnings['warning_count'] || $warnings['error_count']))
            || $date->format('Y-m-d') !== substr($value, 0, 10)) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }
        return $date->setTimezone(new DateTimeZone('Asia/Bangkok'));
    }

    public static function monthsBefore(DateTimeImmutable $date, int $months): DateTimeImmutable
    {
        $first = $date->modify('first day of this month')->modify('-' . $months . ' months');
        return $first->setDate((int) $first->format('Y'), (int) $first->format('m'),
            min((int) $date->format('d'), (int) $first->format('t')));
    }

    private static function unavailable(array $item, string $reason): array
    {
        $item['reason_code'] = $reason;
        return $item;
    }

    private static function covers(array $input, DateTimeImmutable $from, DateTimeImmutable $to, DateTimeImmutable $time): bool
    {
        $coverage = $input['coverage'] ?? [];
        return ($coverage['confirmed'] ?? false) === true && !empty($coverage['evidence_id'])
            && self::time($coverage['known_at']) < $time
            && self::time($coverage['from']) <= $from && self::time($coverage['to']) >= $to;
    }

    private static function state(array $input, DateTimeImmutable $time, int $vessel): ?array
    {
        $state = $input['state'] ?? [];
        if (($state['verified'] ?? false) !== true || ($state['confirmed_current'] ?? false) !== true
            || (int) ($state['vessel_id'] ?? 0) !== $vessel || empty($state['evidence_id'])
            || empty($state['source_revision']) || empty($state['source_id'])) {
            return null;
        }
        if (self::time($state['known_at']) >= $time || self::time($state['valid_from']) > $time
            || empty($state['valid_to']) || self::time($state['valid_to']) <= $time) {
            return null;
        }
        return $state;
    }

    private static function recency(array $item, array $settings, array $input, DateTimeImmutable $time, int $vessel, ?string $baselineDate): array
    {
        $state = in_array($item['code'], ['P04','P05'], true) ? self::state($input, $time, $vessel) : null;
        $requiredState = $item['code'] === 'P04' ? 'DETAINED' : 'REVOKED_NO_VALID_REPLACEMENT';
        if ($state !== null && ($state['status'] ?? null) === $requiredState) {
            $item['level'] = 'HIGH';
            if ($baselineDate !== null) $item['reason_code'] = 'CONFIRMED_CURRENT_STATE';
            $item['evidence'] = [$state];
            $item['override'] = ['code' => $item['code'] . '_CONFIRMED_CURRENT_STATE', 'parameter' => $item['code'], 'evidence' => $state];
            return $item;
        }
        $from = self::monthsBefore($time, (int) $settings['recency_low_months']);
        if ($baselineDate !== null) {
            $check = $input['history_check'] ?? null;
            if ($baselineDate > $time->format('Y-m-d')) {
                return self::unavailable($item, 'BASELINE_NOT_REACHED');
            }
            if (!is_array($check) || ($check['completed'] ?? false) !== true
                || ($check['scope'] ?? null) !== 'ALL_RECORDED_HISTORY'
                || !isset($check['reference_at']) || self::time($check['reference_at']) != $time
                || !isset($input['events']) || !is_array($input['events'])) {
                return self::unavailable($item, 'HISTORY_CHECK_UNCONFIRMED');
            }
        } elseif (!self::covers($input, $from, $time, $time)) {
            return self::unavailable($item, 'COVERAGE_UNCONFIRMED');
        }
        $latest = null;
        $seen = [];
        foreach ($input['events'] ?? [] as $event) {
            if ((int) ($event['vessel_id'] ?? 0) !== $vessel) {
                return self::unavailable($item, 'VESSEL_IDENTITY_MISMATCH');
            }
            if (empty($event['id']) || empty($event['source_revision'])) {
                return self::unavailable($item, 'SOURCE_REVISION_MISSING');
            }
            if (isset($seen[$event['id']])) {
                return self::unavailable($item, 'DUPLICATE_SOURCE_EVENT');
            }
            $seen[$event['id']] = true;
            if (($event['record_status'] ?? '') !== 'ACTIVE'
                || self::time($event['known_at']) >= $time || self::time($event['event_at']) >= $time) {
                continue;
            }
            if (($event['verified'] ?? false) !== true) {
                return self::unavailable($item, 'EVENT_ADMISSIBILITY_UNCONFIRMED');
            }
            $types = $event['event_types'] ?? [];
            $typeCodes = ['P03' => 'PORT_ENTRY_DENIED', 'P04' => 'VESSEL_DETAINED', 'P05' => 'LICENSE_REVOKED'];
            $match = isset($typeCodes[$item['code']]) ? in_array($typeCodes[$item['code']], $types, true)
                : ($event['group'] ?? null) === ['P01' => 'LEGAL_VIOLATION','P02' => 'ADMINISTRATIVE_ACTION','P06' => 'ABNORMAL_EVENT'][$item['code']];
            if ($item['code'] === 'P02' && array_intersect(['PORT_ENTRY_DENIED','VESSEL_DETAINED','LICENSE_REVOKED'], $types) !== []) {
                $match = false;
            }
            if ($match && ($latest === null || self::time($event['event_at']) > self::time($latest['event_at']))) {
                $latest = $event;
            }
        }
        if ($item['code'] === 'P04' && ($latest !== null || array_key_exists('state', $input))
            && ($state === null || (($state['status'] ?? null) !== 'RELEASED'
                && !($baselineDate !== null && $latest === null && ($state['status'] ?? null) === 'NOT_DETAINED'))
                || ($latest !== null && self::time($state['valid_from']) <= self::time($latest['event_at'])))) {
            return self::unavailable($item, 'DETENTION_STATE_UNCONFIRMED');
        }
        if ($baselineDate !== null && in_array($item['code'], ['P04','P05'], true)) {
            if (($check['current_state_checked'] ?? false) !== true) {
                return self::unavailable($item, $item['code'] === 'P04'
                    ? 'DETENTION_STATE_UNCONFIRMED' : 'LICENSE_STATE_UNCONFIRMED');
            }
            if ($item['code'] === 'P05' && ($latest !== null || array_key_exists('state', $input))
                && ($state === null || (($state['status'] ?? null) !== 'VALID_REPLACEMENT'
                    && !($latest === null && ($state['status'] ?? null) === 'NOT_REVOKED'))
                    || ($latest !== null && self::time($state['valid_from']) <= self::time($latest['event_at'])))) {
                return self::unavailable($item, 'LICENSE_STATE_UNCONFIRMED');
            }
        }
        $item['history_count'] = $latest === null ? 0 : 1;
        $item['reference_from'] = $baselineDate !== null ? null : $from->format(DATE_ATOM);
        $item['reference_to'] = $time->format(DATE_ATOM);
        $item['observed_value'] = $latest['event_at'] ?? null;
        $checkEvidence = $baselineDate !== null ? $check : $input['coverage'];
        $item['evidence'] = $latest === null ? [$checkEvidence] : [$latest, $checkEvidence];
        if ($latest === null || self::time($latest['event_at']) <= $from) {
            $item['level'] = 'LOW';
        } elseif (self::time($latest['event_at']) <= self::monthsBefore($time, (int) $settings['recency_high_months'])) {
            $item['level'] = 'MEDIUM';
        } else {
            $item['level'] = 'HIGH';
        }
        if ($baselineDate !== null) {
            $item['reason_code'] = $latest === null ? 'NO_RECORDED_HISTORY' : 'LATEST_EVENT_' . $item['level'];
        }
        return $item;
    }

    private static function catchVoyage(array $item, array $settings, array $input, DateTimeImmutable $time, int $vessel, $currentVoyage): array
    {
        $voyages = [];
        $seen = [];
        foreach ($input['voyages'] ?? [] as $voyage) {
            if ((int) ($voyage['vessel_id'] ?? 0) !== $vessel) {
                return self::unavailable($item, 'VESSEL_IDENTITY_MISMATCH');
            }
            if (empty($voyage['id']) || empty($voyage['source_revision'])) {
                return self::unavailable($item, 'SOURCE_REVISION_MISSING');
            }
            if (isset($seen[$voyage['id']])) {
                return self::unavailable($item, 'DUPLICATE_SOURCE_EVENT');
            }
            $seen[$voyage['id']] = true;
            if ((string) $voyage['id'] === (string) $currentVoyage || ($voyage['completed'] ?? false) !== true
                || self::time($voyage['known_at']) >= $time || self::time($voyage['completed_at']) >= $time) {
                continue;
            }
            if (($voyage['quantity_confirmed'] ?? false) !== true || !isset($voyage['quantity_kg'])
                || !is_numeric($voyage['quantity_kg']) || !is_finite((float) $voyage['quantity_kg']) || $voyage['quantity_kg'] < 0
                || self::time($voyage['start_at']) >= self::time($voyage['completed_at'])) {
                return self::unavailable($item, 'VOYAGE_QUANTITY_OR_CHRONOLOGY_INVALID');
            }
            $voyages[] = $voyage;
        }
        usort($voyages, static fn(array $a, array $b): int => self::time($a['completed_at']) <=> self::time($b['completed_at']));
        if ($voyages === []) {
            return self::unavailable($item, 'NO_COMPLETED_VOYAGE');
        }
        $target = array_pop($voyages);
        $anchor = self::time($target['start_at']);
        $from = self::monthsBefore($anchor, (int) $settings['reference_length']);
        if (!self::covers($input, $from, $time, $time)) {
            return self::unavailable($item, 'COVERAGE_UNCONFIRMED');
        }
        $history = array_values(array_filter($voyages, static fn(array $v): bool =>
            self::time($v['completed_at']) >= $from && self::time($v['completed_at']) < $anchor));
        $item['evidence'] = ['target' => $target, 'reference_ids' => array_column($history, 'id'), 'coverage' => $input['coverage']];
        return self::deviation($item, $settings, (float) $target['quantity_kg'],
            array_column($history, 'quantity_kg'), $from, $anchor);
    }

    private static function entries(array $item, array $settings, array $input, DateTimeImmutable $time, int $vessel, bool $exploratory): array
    {
        $events = [];
        $seen = [];
        foreach ($input['entries'] ?? [] as $event) {
            if ((int) ($event['vessel_id'] ?? 0) !== $vessel) {
                return self::unavailable($item, 'VESSEL_IDENTITY_MISMATCH');
            }
            if (empty($event['id']) || empty($event['source_revision'])) {
                return self::unavailable($item, 'SOURCE_REVISION_MISSING');
            }
            if (isset($seen[$event['id']])) {
                return self::unavailable($item, 'DUPLICATE_SOURCE_EVENT');
            }
            $seen[$event['id']] = true;
            if (($event['cancelled'] ?? false) === true || ($event['actual'] ?? false) !== true
                || self::time($event['known_at']) >= $time || self::time($event['event_at']) >= $time) {
                continue;
            }
            if (($event['precision'] ?? '') !== 'SECOND' && !$exploratory) {
                return self::unavailable($item, 'DATE_PRECISION_UNCONFIRMED');
            }
            $events[] = $event;
        }
        usort($events, static fn(array $a, array $b): int => self::time($a['event_at']) <=> self::time($b['event_at']));
        if ($item['code'] === 'P08') {
            $anchor = $time->modify('-' . (int) $settings['evaluation_days'] . ' days');
            $from = $anchor->modify('-' . (int) $settings['reference_length'] . ' days');
        } else {
            if (count($events) < 2) {
                return self::unavailable($item, 'FEWER_THAN_TWO_ACTUAL_ENTRIES');
            }
            $anchor = self::time($events[count($events) - 2]['event_at']);
            $from = $anchor->modify('-' . (int) $settings['reference_length'] . ' days');
        }
        $covered = self::covers($input, $from, $time, $time);
        if (!$covered && !$exploratory) {
            return self::unavailable($item, 'COVERAGE_UNCONFIRMED');
        }
        if ($exploratory && (empty($input['source_span_from']) || self::time($input['source_span_from']) > $from)) {
            return self::unavailable($item, 'DESCRIPTIVE_SOURCE_SPAN_INSUFFICIENT');
        }
        $relevant = array_values(array_filter($events, static fn(array $e): bool => self::time($e['event_at']) >= $from));
        $times = array_column($relevant, 'event_at');
        if (count(array_unique($times)) !== count($times)) {
            return self::unavailable($item, 'AMBIGUOUS_SAME_TIME_ENTRY');
        }
        if ($item['code'] === 'P08') {
            $counts = array_fill(0, (int) ((int) $settings['reference_length'] / (int) $settings['evaluation_days']), 0);
            $target = 0;
            $referenceIds = [];
            foreach ($relevant as $event) {
                $at = self::time($event['event_at']);
                if ($at >= $anchor) {
                    $target++;
                } else {
                    $block = (int) floor(($at->getTimestamp() - $from->getTimestamp()) / (86400 * (int) $settings['evaluation_days']));
                    $counts[$block]++;
                    $referenceIds[] = $event['id'];
                }
            }
            if (!$covered && ($target === 0 || in_array(0, $counts, true))) {
                return self::unavailable($item, 'UNCERTIFIED_ZERO_BLOCK');
            }
            $item['history_count'] = array_sum($counts);
            $item['evidence'] = ['reference_ids' => $referenceIds, 'reference_blocks' => $counts, 'target_count' => $target];
            if ($item['history_count'] < (int) $settings['min_history']) {
                return self::unavailable($item, 'INSUFFICIENT_HISTORY');
            }
            return self::deviation($item, $settings, $target, $counts, $from, $anchor, false);
        }
        $targetEnd = self::time($events[count($events) - 1]['event_at']);
        $referenceEvents = array_values(array_filter($events, static fn(array $e): bool =>
            self::time($e['event_at']) >= $from && self::time($e['event_at']) < $anchor));
        $intervals = [];
        for ($i = 1; $i < count($referenceEvents); $i++) {
            $intervals[] = (self::time($referenceEvents[$i]['event_at'])->getTimestamp()
                - self::time($referenceEvents[$i - 1]['event_at'])->getTimestamp()) / 86400;
        }
        $targetSeconds = $targetEnd->getTimestamp() - $anchor->getTimestamp();
        $target = $targetSeconds / 86400;
        if ($target <= 0 || in_array(0, $intervals, true)) {
            return self::unavailable($item, 'NONPOSITIVE_OR_AMBIGUOUS_INTERVAL');
        }
        $item['evidence'] = ['target_start' => $anchor->format(DATE_ATOM), 'target_end' => $targetEnd->format(DATE_ATOM),
            'reference_ids' => array_column($referenceEvents, 'id'), 'boundary_policy' => 'BOTH_ENDPOINTS_IN_HALF_OPEN_REFERENCE'];
        $item = self::deviation($item, $settings, $target, $intervals, $from, $anchor);
        if ($item['level'] !== null) {
            $referenceSeconds = self::time($referenceEvents[count($referenceEvents) - 1]['event_at'])->getTimestamp()
                - self::time($referenceEvents[0]['event_at'])->getTimestamp();
            $item['level'] = self::intervalLevel($targetSeconds, $referenceSeconds, count($intervals), $settings);
        }
        return $item;
    }

    private static function intervalLevel(int $targetSeconds, int $referenceSeconds, int $count, array $settings): string
    {
        // Compare |target * count - reference| * 100 against threshold * reference
        // in integer seconds and fixed-decimal units, without rounding the deviation.
        $targetTotal = self::multiplyIntegers((string) $targetSeconds, (string) $count);
        $reference = (string) $referenceSeconds;
        $comparison = self::compareIntegers($targetTotal, $reference);
        $larger = $comparison >= 0 ? $targetTotal : $reference;
        $smaller = $comparison >= 0 ? $reference : $targetTotal;
        $difference = '';
        $borrow = 0;
        for ($i = 1; $i <= strlen($larger); $i++) {
            $digit = (int) $larger[strlen($larger) - $i] - $borrow
                - ($i <= strlen($smaller) ? (int) $smaller[strlen($smaller) - $i] : 0);
            $borrow = $digit < 0 ? 1 : 0;
            $difference = (string) ($digit + 10 * $borrow) . $difference;
        }
        $difference = ltrim($difference, '0') ?: '0';
        foreach (['abs_lower' => 'LOW', 'abs_upper' => 'MEDIUM'] as $field => $level) {
            $value = $settings[$field];
            $decimal = (float) $value == 0.0 ? '0'
                : (is_float($value) ? json_encode($value, JSON_THROW_ON_ERROR) : (string) $value);
            if (!preg_match('/\A(\d+)(?:\.(\d+))?(?:[eE]([+-]?\d+))?\z/', $decimal, $parts)) {
                throw new LogicException('Invalid interval threshold.');
            }
            $fraction = $parts[2] ?? '';
            $scale = strlen($fraction) - (int) ($parts[3] ?? 0);
            $scaledThreshold = $parts[1] . $fraction . str_repeat('0', max(0, -$scale));
            $scaledThreshold = ltrim($scaledThreshold, '0') ?: '0';
            $numerator = self::multiplyIntegers($difference, '100' . str_repeat('0', max(0, $scale)));
            $boundary = self::multiplyIntegers($reference, $scaledThreshold);
            if (self::compareIntegers($numerator, $boundary) <= 0) {
                return $level;
            }
        }
        return 'HIGH';
    }

    private static function compareIntegers(string $a, string $b): int
    {
        return strlen($a) <=> strlen($b) ?: strcmp($a, $b);
    }

    private static function multiplyIntegers(string $a, string $b): string
    {
        $digits = array_fill(0, strlen($a) + strlen($b), 0);
        for ($i = strlen($a) - 1; $i >= 0; $i--) {
            for ($j = strlen($b) - 1; $j >= 0; $j--) {
                $sum = $digits[$i + $j + 1] + (int) $a[$i] * (int) $b[$j];
                $digits[$i + $j + 1] = $sum % 10;
                $digits[$i + $j] += intdiv($sum, 10);
            }
        }
        return ltrim(implode('', $digits), '0') ?: '0';
    }

    private static function deviation(array $item, array $settings, float $observed, array $history,
        DateTimeImmutable $from, DateTimeImmutable $to, bool $checkCount = true): array
    {
        $item['observed_value'] = $observed;
        $item['history_count'] = $checkCount ? count($history) : $item['history_count'];
        $item['reference_from'] = $from->format(DATE_ATOM);
        $item['reference_to'] = $to->format(DATE_ATOM);
        if ($history === [] || ($checkCount && count($history) < (int) $settings['min_history'])) {
            return self::unavailable($item, 'INSUFFICIENT_HISTORY');
        }
        $mean = array_sum($history) / count($history);
        if (!is_finite($mean)) {
            return self::unavailable($item, 'REFERENCE_MEAN_OUT_OF_RANGE');
        }
        $item['reference_mean'] = $mean;
        if ($mean <= 0) {
            return self::unavailable($item, 'NONPOSITIVE_REFERENCE_MEAN');
        }
        $signed = 100 * ($observed - $mean) / $mean;
        if (!is_finite($signed)) {
            return self::unavailable($item, 'DEVIATION_OUT_OF_RANGE');
        }
        $item['signed_deviation'] = $signed;
        $item['absolute_deviation'] = abs($signed);
        $item['level'] = abs($signed) <= (float) $settings['abs_lower'] ? 'LOW'
            : (abs($signed) <= (float) $settings['abs_upper'] ? 'MEDIUM' : 'HIGH');
        return $item;
    }
}
