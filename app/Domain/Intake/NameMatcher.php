<?php

namespace App\Domain\Intake;

/** Compares names the way people write them: "Skyline-OMR", "skyline omr" and "SKYLINE OMR " are the same. */
final class NameMatcher
{
    public static function key(?string $text): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string) $text));
    }

    /**
     * The entry whose name is closest, when it is close enough to be a spelling mistake.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, string>  $names
     * @return TKey|null
     */
    public static function closest(string $text, array $names): int|string|null
    {
        $wanted = self::key($text);
        $best = null;
        $bestDistance = PHP_INT_MAX;

        if (strlen($wanted) < 3) {
            return null;
        }

        foreach ($names as $id => $name) {
            $distance = levenshtein(substr($wanted, 0, 200), substr(self::key($name), 0, 200));

            if ($distance < $bestDistance) {
                [$best, $bestDistance] = [$id, $distance];
            }
        }

        return $bestDistance <= max(1, intdiv(strlen($wanted), 4)) ? $best : null;
    }
}
