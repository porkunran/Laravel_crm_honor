<?php

namespace App\Enums;

use App\Domain\Reports\Period;
use Carbon\CarbonImmutable;

/** The reports that go out by email. When and to whom is in the settings. */
enum ReportKind: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return ucfirst($this->value).' report';
    }

    public function goesOutOn(CarbonImmutable $day): bool
    {
        return match ($this) {
            self::Daily => ! $day->isSunday(),
            self::Weekly => $day->isMonday(),
            self::Monthly => $day->day === 1,
        };
    }

    /** What the report of this day looks back on. Monday's daily report covers the weekend. */
    public function period(CarbonImmutable $day): Period
    {
        return match ($this) {
            self::Daily => new Period($day->subDays($day->isMonday() ? 2 : 1)->startOfDay(), $day->subDay()->startOfDay()),
            self::Weekly => Period::week($day->subWeek()),
            self::Monthly => Period::month($day->subMonthNoOverflow()),
        };
    }

    /** The same report in the CRM. */
    public function url(Period $period): string
    {
        return route('reports', ['tab' => ['daily' => 'day', 'weekly' => 'week', 'monthly' => 'month'][$this->value], 'date' => $period->to->toDateString()]);
    }
}
