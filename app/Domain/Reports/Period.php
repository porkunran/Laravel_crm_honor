<?php

namespace App\Domain\Reports;

use Carbon\CarbonImmutable;

/** Whole days, both ends included. A running month or week stops at today, and is compared with as many days of the one before. */
final readonly class Period
{
    public const PRESETS = ['today' => 'Today', 'yesterday' => 'Yesterday', 'last_7' => 'Last 7 days', 'last_30' => 'Last 30 days', 'this_month' => 'This month', 'last_month' => 'Last month', 'custom' => 'Custom'];

    /** @param  'days'|'week'|'month'  $unit */
    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to, public string $unit = 'days') {}

    public static function preset(string $name, ?string $from = null, ?string $to = null): self
    {
        $today = CarbonImmutable::today();

        return match ($name) {
            'today' => new self($today, $today),
            'yesterday' => new self($today->subDay(), $today->subDay()),
            'last_7' => new self($today->subDays(6), $today),
            'last_30' => new self($today->subDays(29), $today),
            'last_month' => self::month($today->subMonthNoOverflow()),
            'custom' => self::custom(self::date($from) ?? $today->startOfMonth(), self::date($to) ?? $today),
            default => self::month($today),
        };
    }

    public static function day(CarbonImmutable $date): self
    {
        return new self($date->startOfDay(), $date->startOfDay());
    }

    /** Monday to Sunday. */
    public static function week(CarbonImmutable $date): self
    {
        return self::upToToday($date->startOfWeek(), $date->endOfWeek()->startOfDay(), 'week');
    }

    public static function month(CarbonImmutable $date): self
    {
        return self::upToToday($date->startOfMonth(), $date->endOfMonth()->startOfDay(), 'month');
    }

    /** From the first day of one month to the last of another. */
    public static function months(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return self::upToToday($from->startOfMonth(), $to->endOfMonth()->startOfDay(), 'days');
    }

    public static function custom(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return $from->gt($to) ? self::upToToday($to, $from) : self::upToToday($from, $to);
    }

    /** The same span just before. */
    public function previous(): self
    {
        if ($this->unit === 'month') {
            $from = $this->from->subMonthNoOverflow();
            $last = $from->endOfMonth()->startOfDay();

            return new self($from, $this->isWholeMonth() ? $last : $last->min($from->addDays($this->days() - 1)), 'month');
        }

        $back = $this->unit === 'week' ? 7 : $this->days();

        return new self($this->from->subDays($back), $this->to->subDays($back), $this->unit);
    }

    public function lastYear(): self
    {
        $to = $this->to->subYearNoOverflow();

        return new self($this->from->subYearNoOverflow(), $this->unit === 'month' && $this->isWholeMonth() ? $to->endOfMonth()->startOfDay() : $to, $this->unit);
    }

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    public function contains(string $date): bool
    {
        return $date >= $this->from->toDateString() && $date <= $this->to->toDateString();
    }

    public function label(): string
    {
        return match (true) {
            $this->from->equalTo($this->to) => $this->from->format('d/m/Y'),
            $this->unit === 'month' && $this->isWholeMonth() => $this->from->format('F Y'),
            default => $this->from->format('d/m/Y').' – '.$this->to->format('d/m/Y'),
        };
    }

    public static function date(?string $text): ?CarbonImmutable
    {
        return $text !== null && CarbonImmutable::canBeCreatedFromFormat($text, 'Y-m-d') ? CarbonImmutable::parse($text)->startOfDay() : null;
    }

    private function isWholeMonth(): bool
    {
        return $this->from->day === 1 && $this->to->isSameDay($this->from->endOfMonth());
    }

    /** @param  'days'|'week'|'month'  $unit */
    private static function upToToday(CarbonImmutable $from, CarbonImmutable $to, string $unit = 'days'): self
    {
        $today = CarbonImmutable::today();

        return new self($from->min($today), $to->min($today), $unit);
    }
}
