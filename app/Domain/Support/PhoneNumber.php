<?php

namespace App\Domain\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/** Phone numbers are stored as E.164 (+919840012345) and shown as "+91 98400 12345". */
final class PhoneNumber
{
    /** Normalizes any typed number to E.164. Numbers without a country code are read as Indian. */
    public static function toE164(?string $input): ?string
    {
        $input = trim((string) $input);

        if ($input === '') {
            return null;
        }

        $util = PhoneNumberUtil::getInstance();

        try {
            $number = $util->parse($input, 'IN');
        } catch (NumberParseException) {
            return null;
        }

        return $util->isValidNumber($number) ? $util->format($number, PhoneNumberFormat::E164) : null;
    }

    /** Ten digits starting 6–9, with or without +91, 91 or a leading 0. */
    public static function isIndianMobile(?string $input): bool
    {
        return preg_match('/^\+91[6-9]\d{9}$/', (string) self::toE164($input)) === 1;
    }

    public static function display(?string $e164): string
    {
        if (preg_match('/^\+91(\d{5})(\d{5})$/', (string) $e164, $parts) === 1) {
            return "+91 {$parts[1]} {$parts[2]}";
        }

        return (string) $e164;
    }
}
