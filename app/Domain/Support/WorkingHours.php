<?php

namespace App\Domain\Support;

use Carbon\CarbonImmutable;

/** The team's working day (default 9 am–8 pm, all 7 days). The first-response clock runs only inside it. */
final class WorkingHours
{
    public function __construct(private readonly Settings $settings) {}

    /** The same moment if the team is working, otherwise the next opening time. */
    public function clamp(CarbonImmutable $time): CarbonImmutable
    {
        return match (true) {
            $time->lt($this->opens($time)) => $this->opens($time),
            $time->gt($this->closes($time)) => $this->opens($time->addDay()),
            default => $time,
        };
    }

    /** Counts working minutes only: 15 minutes from 7:55 pm is 9:10 am the next day. */
    public function addMinutes(CarbonImmutable $from, int $minutes): CarbonImmutable
    {
        $time = $this->clamp($from);

        while ($time->addMinutes($minutes)->gt($closes = $this->closes($time))) {
            $minutes -= (int) floor($time->diffInMinutes($closes));
            $time = $this->opens($time->addDay());
        }

        return $time->addMinutes($minutes);
    }

    public function opens(CarbonImmutable $day): CarbonImmutable
    {
        return $day->setTime($this->settings->integer('hours.start'), 0);
    }

    public function closes(CarbonImmutable $day): CarbonImmutable
    {
        return $day->setTime($this->settings->integer('hours.end'), 0);
    }
}
