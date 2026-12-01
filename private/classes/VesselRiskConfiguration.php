<?php
declare(strict_types=1);

final class VesselRiskConfiguration
{
    public const ENGINE = 'VESSEL_WEIGHTED_V2';
    public const CODES = ['P01','P02','P03','P04','P05','P06','P07','P08','P09'];

    public static function defaults(): array
    {
        $parameters = [];
        foreach (array_combine(self::CODES, [15,10,15,15,15,10,10,5,5]) as $code => $weight) {
            $p = ['weight' => $weight, 'score_low' => 0, 'score_medium' => 50, 'score_high' => 100];
            if ($code <= 'P06') {
                $p += ['recency_high_months' => 6, 'recency_low_months' => 12];
            } else {
                $p += ['reference_length' => $code === 'P07' ? 12 : 360,
                    'reference_unit' => $code === 'P07' ? 'MONTH' : 'DAY',
                    'min_history' => $code === 'P07' ? 10 : 20,
                    'abs_lower' => $code === 'P07' ? 30 : 55,
                    'abs_upper' => $code === 'P07' ? 65 : 95,
                    'percentile_lower' => 75, 'percentile_upper' => 95];
                if ($code === 'P08') {
                    $p['evaluation_days'] = 60;
                }
            }
            $parameters[$code] = $p;
        }
        return ['engine_version' => self::ENGINE, 'final_medium_start' => 25, 'final_high_start' => 50,
            'min_coverage' => 80, 'final_override_policy' => 'CONFIRMED_HARD', 'parameters' => $parameters];
    }

    public static function validate(array $payload): array
    {
        $errors = [];
        $defaults = self::defaults();
        $keys = array_keys($payload);
        sort($keys);
        $expected = array_keys($defaults);
        if (array_key_exists('baseline_date', $payload)) {
            $expected[] = 'baseline_date';
            $date = $payload['baseline_date'];
            if (!is_string($date) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts)
                || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                $errors[] = 'INVALID_BASELINE_DATE';
            }
        }
        sort($expected);
        if ($keys !== $expected || ($payload['engine_version'] ?? null) !== self::ENGINE
            || ($payload['final_override_policy'] ?? null) !== 'CONFIRMED_HARD') {
            $errors[] = 'INVALID_ENGINE_OR_LOCKED_POLICY';
        }
        $number = static function ($value, float $min, float $max, bool $integer = false): bool {
            return (is_int($value) || is_float($value) || (is_string($value) && preg_match('/\A\d+(?:\.\d{1,8})?\z/', $value)))
                && is_finite((float) $value) && (float) $value >= $min && (float) $value <= $max
                && (!$integer || floor((float) $value) === (float) $value);
        };
        foreach (['final_medium_start','final_high_start','min_coverage'] as $field) {
            $precision = $field === 'min_coverage' ? 2 : 8;
            if (!$number($payload[$field] ?? null, 0, 100)
                || round((float) ($payload[$field] ?? 0), $precision) != (float) ($payload[$field] ?? 0)) {
                $errors[] = 'INVALID_' . strtoupper($field);
            }
        }
        if ((float) ($payload['final_medium_start'] ?? 0) <= 0
            || (float) ($payload['final_medium_start'] ?? 0) >= (float) ($payload['final_high_start'] ?? 0)) {
            $errors[] = 'INVALID_FINAL_BOUNDARIES';
        }
        $parameters = $payload['parameters'] ?? null;
        if (!is_array($parameters)) {
            return array_merge($errors, ['EXACTLY_NINE_PARAMETERS_REQUIRED']);
        }
        $codes = array_keys($parameters);
        sort($codes);
        if ($codes !== self::CODES) {
            $errors[] = 'EXACTLY_NINE_PARAMETERS_REQUIRED';
        }
        $weightBp = 0;
        foreach (self::CODES as $code) {
            $p = $parameters[$code] ?? [];
            if (!is_array($p)) {
                $errors[] = $code . ':INVALID_PARAMETER';
                continue;
            }
            $actualFields = array_keys($p);
            $allowedFields = array_keys($defaults['parameters'][$code]);
            sort($actualFields);
            sort($allowedFields);
            if ($actualFields !== $allowedFields) {
                $errors[] = $code . ':INVALID_FIELDS';
            }
            foreach (['weight','score_low','score_medium','score_high'] as $field) {
                if (!$number($p[$field] ?? null, 0, 100) || round((float) ($p[$field] ?? 0), 2) != (float) ($p[$field] ?? 0)) {
                    $errors[] = $code . ':INVALID_' . strtoupper($field);
                }
            }
            $weightBp += (int) round((float) ($p['weight'] ?? 0) * 100);
            if ((float) ($p['score_low'] ?? 0) >= (float) ($p['score_medium'] ?? 0)
                || (float) ($p['score_medium'] ?? 0) >= (float) ($p['score_high'] ?? 0)) {
                $errors[] = $code . ':SCORES_MUST_ASCEND';
            }
            if ($code <= 'P06') {
                if (!$number($p['recency_high_months'] ?? null, 1, 1200, true)
                    || !$number($p['recency_low_months'] ?? null, 1, 1200, true)
                    || (int) ($p['recency_high_months'] ?? 0) >= (int) ($p['recency_low_months'] ?? 0)) {
                    $errors[] = $code . ':INVALID_RECENCY';
                }
                if (array_key_exists('baseline_date', $payload)
                    && ((int) ($p['recency_high_months'] ?? 0) !== 6 || (int) ($p['recency_low_months'] ?? 0) !== 12)) {
                    $errors[] = $code . ':INVALID_COLD_START_RECENCY';
                }
            } else {
                foreach (['reference_length','min_history'] as $field) {
                    if (!$number($p[$field] ?? null, 1, 10000, true)) {
                        $errors[] = $code . ':INVALID_' . strtoupper($field);
                    }
                }
                if (($p['reference_unit'] ?? null) !== ($code === 'P07' ? 'MONTH' : 'DAY')) {
                    $errors[] = $code . ':INVALID_REFERENCE_UNIT';
                }
                foreach (['abs_lower','abs_upper','percentile_lower','percentile_upper'] as $field) {
                    if (!$number($p[$field] ?? null, 0, str_starts_with($field, 'abs_') ? 999999999999 : 100)) {
                        $errors[] = $code . ':INVALID_' . strtoupper($field);
                    }
                }
                if ((float) ($p['abs_lower'] ?? 0) >= (float) ($p['abs_upper'] ?? 0)
                    || (float) ($p['percentile_lower'] ?? 0) >= (float) ($p['percentile_upper'] ?? 0)) {
                    $errors[] = $code . ':BOUNDARIES_MUST_ASCEND';
                }
                if ($code === 'P08' && (!$number($p['evaluation_days'] ?? null, 1, 10000, true)
                    || (int) ($p['reference_length'] ?? 0) % max(1, (int) ($p['evaluation_days'] ?? 0)) !== 0)) {
                    $errors[] = $code . ':INVALID_EQUAL_REFERENCE_BLOCKS';
                }
            }
        }
        if ($weightBp !== 10000) {
            $errors[] = 'WEIGHTS_MUST_TOTAL_100';
        }
        return $errors;
    }

    public static function canonical(array $payload): string
    {
        $errors = self::validate($payload);
        if ($errors !== []) {
            throw new InvalidArgumentException(implode('; ', $errors));
        }
        $normalize = static function (array $value) use (&$normalize): array {
            ksort($value, SORT_STRING);
            foreach ($value as &$entry) {
                if (is_array($entry)) {
                    $entry = $normalize($entry);
                } elseif (is_numeric($entry)) {
                    $entry = rtrim(rtrim(number_format((float) $entry, 8, '.', ''), '0'), '.');
                }
            }
            unset($entry);
            return $value;
        };
        return json_encode($normalize($payload), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function hash(array $payload): string
    {
        return hash('sha256', self::canonical($payload));
    }
}
