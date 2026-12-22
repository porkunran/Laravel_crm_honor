<?php

namespace App\Integrations\Http;

use Illuminate\Support\Str;

/** Proves that a form was opened on our page, and when. Signed with the same secret as the website's own posts. */
final readonly class FormToken
{
    /** People need longer than this to type a name and a mobile. */
    private const FASTEST_SECONDS = 3;

    private const VALID_HOURS = 24;

    private function __construct(public string $id, private int $time) {}

    public static function make(string $secret): string
    {
        $content = now()->getTimestamp().'.'.Str::random(24);

        return $content.'.'.Signature::of("form.{$content}", $secret);
    }

    /** Null when the token was not made by us. */
    public static function read(string $token, string $secret): ?self
    {
        $parts = explode('.', $token);

        return count($parts) === 3 && ctype_digit($parts[0]) && Signature::matches("form.{$parts[0]}.{$parts[1]}", $parts[2], $secret) ? new self($parts[1], (int) $parts[0]) : null;
    }

    public function isTooFast(): bool
    {
        return now()->getTimestamp() - $this->time < self::FASTEST_SECONDS;
    }

    public function isOld(): bool
    {
        return now()->getTimestamp() - $this->time > self::VALID_HOURS * 3600;
    }
}
