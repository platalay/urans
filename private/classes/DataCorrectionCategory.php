<?php

class DataCorrectionCategory
{
    public const CODES = ['01', '02', '03', '04', '05', '06', '07'];

    public static function isValid($code): bool
    {
        return is_string($code) && in_array($code, self::CODES, true);
    }

    public static function label(?string $code): string
    {
        if ($code === null) {
            return t('data_correction_message', 'category_not_specified');
        }

        if (!self::isValid($code)) {
            throw new UnexpectedValueException('Invalid data correction category code.');
        }

        return $code . ' - ' . t('data_correction_message', 'category_' . $code);
    }
}
