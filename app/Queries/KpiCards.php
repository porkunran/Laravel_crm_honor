<?php

namespace App\Queries;

use App\Domain\Reports\Change;
use App\Domain\Reports\Numbers;
use App\Domain\Reports\Period;
use App\Domain\Reports\RecordLink;
use App\Domain\Reports\ReportScope;
use App\Domain\Support\DateText;
use App\Domain\Support\Money;
use App\Enums\Measure;

/** The growth row: six numbers with their change, each leading to its list. The same on the dashboard, the reports and in the emails. */
final class KpiCards
{
    public function __construct(private readonly GrowthReport $growth) {}

    /**
     * @param  bool  $inTime  show the share contacted in time (for one person) instead of the usual response time
     * @return list<array{label: string, value: string, change: Change, url: string}>
     */
    public function get(ReportScope $scope, Period $period, Period $compare, bool $inTime = false): array
    {
        [$now, $before] = [$this->growth->total($scope, $period), $this->growth->total($scope, $compare)];
        $link = fn (Measure $measure) => RecordLink::to($measure, $scope, $period);
        $count = fn (Measure $measure) => ['label' => $measure->label(), 'value' => number_format($now->get($measure)), 'change' => Change::between($now->get($measure), $before->get($measure)), 'url' => $link($measure)];

        if ($inTime) {
            $response = ['label' => 'Contacted in time', 'value' => Numbers::percentText($now->inTime()), 'change' => Change::points($now->inTime(), $before->inTime()), 'url' => $link(Measure::Late)];
        } else {
            [$median, $earlier] = [$this->growth->medianResponse($scope, $period), $this->growth->medianResponse($scope, $compare)];
            $response = ['label' => 'Usual first response', 'value' => $median === null ? '–' : DateText::minutes($median), 'change' => Change::between($median, $earlier, moreIsBetter: false), 'url' => $link(Measure::Late)];
        }

        return [
            $count(Measure::Leads),
            $response,
            $count(Measure::VisitsDone),
            $count(Measure::Bookings),
            ['label' => 'Booking value', 'value' => $now->get(Measure::BookingValue) ? Money::short($now->get(Measure::BookingValue)) : '₹0', 'change' => Change::between($now->get(Measure::BookingValue), $before->get(Measure::BookingValue)), 'url' => $link(Measure::BookingValue)],
            ['label' => 'Conversion', 'value' => Numbers::percentText($now->conversion()), 'change' => Change::points($now->conversion(), $before->conversion()), 'url' => $link(Measure::ValidLeads)],
        ];
    }
}
