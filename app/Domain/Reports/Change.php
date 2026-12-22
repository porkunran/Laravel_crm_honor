<?php

namespace App\Domain\Reports;

/** How a number moved against the period it is compared with. */
final readonly class Change
{
    /** @param  'up'|'down'|null  $direction */
    private function __construct(public string $text, public ?string $direction, public ?bool $isGood) {}

    public static function between(int|float|null $now, int|float|null $before, bool $moreIsBetter = true): self
    {
        if ($now === null || $before === null || ($now === $before && $before == 0)) {
            return new self('No earlier data', null, null);
        }

        if ($now == $before) {
            return new self('No change', null, null);
        }

        $up = $now > $before;

        return new self($before == 0 ? 'from 0' : self::size(abs($now - $before) * 100 / $before), $up ? 'up' : 'down', $up === $moreIsBetter);
    }

    /** Between two percentages: in points, because "up 50%" from 2% to 3% misleads. */
    public static function points(?float $now, ?float $before): self
    {
        if ($now === null || $before === null) {
            return new self('No earlier data', null, null);
        }

        $difference = round($now - $before, 1);

        return $difference === 0.0 ? new self('No change', null, null)
            : new self(rtrim(rtrim(number_format(abs($difference), 1), '0'), '.').' points', $difference > 0 ? 'up' : 'down', $difference > 0);
    }

    private static function size(float $percent): string
    {
        return ($percent < 10 ? rtrim(rtrim(number_format($percent, 1), '0'), '.') : number_format($percent)).'%';
    }
}
