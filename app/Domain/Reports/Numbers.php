<?php

namespace App\Domain\Reports;

use App\Enums\Measure;

/** The counts of one period, person, source or project, and the rates that follow from them. */
final readonly class Numbers
{
    /** @param  array<string, int>  $counts  by measure */
    public function __construct(private array $counts = []) {}

    public function get(Measure $measure): int
    {
        return $this->counts[$measure->value] ?? 0;
    }

    public function plus(self $other): self
    {
        $sum = [];

        foreach (Measure::cases() as $measure) {
            $sum[$measure->value] = $this->get($measure) + $other->get($measure);
        }

        return new self($sum);
    }

    /** Bookings out of the leads that were real enquiries. */
    public function conversion(): ?float
    {
        return self::percent($this->get(Measure::Bookings), $this->get(Measure::ValidLeads));
    }

    /** Won out of all leads that closed as won or lost. */
    public function winRate(): ?float
    {
        return self::percent($this->get(Measure::Won), $this->get(Measure::Won) + $this->get(Measure::Lost));
    }

    public function inTime(): ?float
    {
        return self::percent($this->get(Measure::InTime), $this->get(Measure::InTime) + $this->get(Measure::Late));
    }

    public static function percent(int $part, int $whole): ?float
    {
        return $whole === 0 ? null : round(100 * $part / $whole, 1);
    }

    /** "12%", or "4.5%" where one decimal matters. */
    public static function percentText(?float $percent): string
    {
        return $percent === null ? '–' : ($percent < 10 && fmod($percent, 1.0) !== 0.0 ? number_format($percent, 1) : number_format($percent)).'%';
    }
}
