<?php

namespace App\Domain\Support;

/**
 * One short reference per request, such as ERR-7F3K2. It is written to the log and
 * the audit trail, and shown to the user when something fails.
 */
final class RequestReference
{
    // No 0/O, 1/I/L, so it can be read out over the phone.
    private const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    private ?string $value = null;

    public function value(): string
    {
        if ($this->value === null) {
            $this->value = 'ERR-';

            for ($i = 0; $i < 6; $i++) {
                $this->value .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        }

        return $this->value;
    }
}
