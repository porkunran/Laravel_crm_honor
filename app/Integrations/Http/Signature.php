<?php

namespace App\Integrations\Http;

final class Signature
{
    /** Checks a "sha256=…" header against the body. Without a secret nothing is valid. */
    public static function matches(string $body, ?string $header, string $secret): bool
    {
        return $secret !== '' && is_string($header) && hash_equals(self::of($body, $secret), $header);
    }

    public static function of(string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }
}
