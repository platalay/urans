<?php

class NotificationFormValidation
{
    public const MAX_WEIGHT = 9999999999.99;
    public const MAX_PERCENT = 999999.9999;
    public const MAX_TEXT_BYTES = 65535;
    public const MAX_PORT_ORDER = 2147483647;

    public static function text($value, array &$errors, string $section): string
    {
        if ($value === null) {
            return '';
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            $errors[] = t($section, 'invalid_input');
            return '';
        }
        return trim($value);
    }

    public static function positiveInteger(string $value, int $max = PHP_INT_MAX): bool
    {
        if (!ctype_digit($value)) {
            return false;
        }
        $digits = ltrim($value, '0');
        $limit = (string) $max;
        return $digits !== '' && (strlen($digits) < strlen($limit)
            || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) <= 0));
    }

    public static function ids($values, array &$errors, string $section, string $message): array
    {
        if (!is_array($values)) {
            $errors[] = t($section, $message);
            return [];
        }
        $ids = [];
        foreach ($values as $value) {
            if (!is_string($value) || !self::positiveInteger($value)) {
                $errors[] = t($section, $message);
                continue;
            }
            $ids[] = (int) $value;
        }
        return array_values(array_unique($ids));
    }

    public static function validDate(string $value): bool
    {
        if (!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}\z/', $value)) {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    public static function validTime(string $value): bool
    {
        return (bool) preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?\z/', $value);
    }

    public static function validWeight(string $value): bool
    {
        if (!is_numeric($value) || !is_finite((float) $value)
            || (float) $value < 0 || (float) $value > self::MAX_WEIGHT) {
            return false;
        }
        if (preg_match('/\A[+-]?([0-9]*)(?:\.([0-9]*))?(?:[eE]([+-]?[0-9]+))?\z/', $value, $parts) !== 1) {
            return false;
        }
        $digits = ltrim(($parts[1] ?? '') . ($parts[2] ?? ''), '0');
        if ($digits === '') {
            return true;
        }
        // Check decimal precision before converting to float, including exponent notation.
        $scale = strlen($parts[2] ?? '') - (int) ($parts[3] ?? 0);
        $trailingZeros = strlen($digits) - strlen(rtrim($digits, '0'));
        return $scale - $trailingZeros <= 2;
    }

    public static function calculateWeight(float $cc, float $estimated): array
    {
        $excess = $estimated - $cc;
        $percent = $estimated > 0 ? ($excess / $estimated) * 100 : 0;
        return [$excess, $percent];
    }

    public static function weightErrors(string $date, string $cc, string $estimated, string $remark): array
    {
        $errors = [];
        if ($date === '') {
            $errors[] = t('preliminary_weight', 'assessment_date_required');
        } elseif (!self::validDate($date)) {
            $errors[] = t('preliminary_weight', 'assessment_date_invalid');
        }
        $ccValid = self::validWeight($cc);
        $estimatedValid = self::validWeight($estimated);
        if (!$ccValid) {
            $errors[] = t('preliminary_weight', 'cc_weight_invalid');
        }
        if (!$estimatedValid) {
            $errors[] = t('preliminary_weight', 'estimated_weight_invalid');
        }
        if ($ccValid && $estimatedValid) {
            [$excess, $percent] = self::calculateWeight((float) $cc, (float) $estimated);
            if (!is_finite($excess) || abs($excess) > self::MAX_WEIGHT
                || !is_finite($percent) || abs($percent) > self::MAX_PERCENT) {
                $errors[] = t('preliminary_weight', 'calculated_weight_out_of_range');
            }
        }
        if (strlen($remark) > self::MAX_TEXT_BYTES) {
            $errors[] = t('preliminary_weight', 'remark_too_long');
        }
        return $errors;
    }

    public static function portErrors(array $row, int $rowNo): array
    {
        $errors = [];
        foreach (['arrival', 'unloading'] as $event) {
            $date = $row[$event . '_date'];
            $time = $row[$event . '_time'];
            if ($date !== '' && !self::validDate($date)) {
                $errors[] = sprintf(t('notification_port', $event . '_date_invalid'), $rowNo);
            }
            if ($time !== '' && !self::validTime($time)) {
                $errors[] = sprintf(t('notification_port', $event . '_time_invalid'), $rowNo);
            }
            if ($time !== '' && $date === '') {
                $errors[] = sprintf(t('notification_port', $event . '_time_requires_date'), $rowNo);
            }
        }
        if (empty($errors) && $row['arrival_date'] !== '' && $row['unloading_date'] !== '') {
            $arrival = $row['arrival_date'] . ' ' . str_pad($row['arrival_time'] ?: '00:00:00', 8, ':00');
            $unloading = $row['unloading_date'] . ' ' . str_pad($row['unloading_time'] ?: '00:00:00', 8, ':00');
            if ($unloading < $arrival) {
                $errors[] = sprintf(t('notification_port', 'unloading_before_arrival_datetime'), $rowNo);
            }
        }
        if (strlen($row['remark']) > self::MAX_TEXT_BYTES) {
            $errors[] = sprintf(t('notification_port', 'remark_too_long'), $rowNo);
        }
        return $errors;
    }

    public static function logFailure(?PDO $database, Throwable $exception, string $operation): void
    {
        if ($database !== null && $database->inTransaction()) {
            try {
                $database->rollBack();
            } catch (Throwable $rollbackException) {
                self::logException($rollbackException, $operation . '_rollback');
            }
        }
        self::logException($exception, $operation);
    }

    private static function logException(Throwable $exception, string $operation): void
    {
        error_log(json_encode([
            'event' => 'notification_form_save_failed',
            'operation' => $operation,
            'exception' => get_class($exception),
            'code' => (string) $exception->getCode(),
            'driver_code' => $exception instanceof PDOException ? ($exception->errorInfo[1] ?? null) : null,
            'file' => basename($exception->getFile()),
            'line' => $exception->getLine(),
        ], JSON_UNESCAPED_SLASHES));
    }

    public static function abortDatabaseRequest(PDOException $exception, string $section): void
    {
        self::logFailure(null, $exception, $section . '_query');
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<p role="alert">' . h(t($section, 'load_failed')) . '</p>';
        exit;
    }

    public static function messages(string $section, array $keys): string
    {
        $messages = [];
        foreach ($keys as $key) {
            $messages[$key] = t($section, $key);
        }
        return json_encode($messages, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}
