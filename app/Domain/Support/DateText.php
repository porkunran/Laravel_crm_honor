<?php

namespace App\Domain\Support;

use Carbon\CarbonInterface;

/** Dates the way people say them: "Today, 7:30 pm", "Tomorrow, 10 am", "28/12/2026, 11 am". */
final class DateText
{
    public static function day(CarbonInterface $date): string
    {
        return match (true) {
            $date->isToday() => 'Today',
            $date->isTomorrow() => 'Tomorrow',
            $date->isYesterday() => 'Yesterday',
            default => $date->format('d/m/Y'),
        };
    }

    public static function time(CarbonInterface $date): string
    {
        return $date->format($date->minute === 0 ? 'g a' : 'g:i a');
    }

    public static function moment(CarbonInterface $date): string
    {
        return self::day($date).', '.self::time($date);
    }

    /** "in 2 hours" or "3 days ago". */
    public static function relative(CarbonInterface $date): string
    {
        return $date->diffForHumans();
    }

    /** A length of working time: "12 min", "3 h 20 min". */
    public static function minutes(int $minutes): string
    {
        return $minutes < 60 ? "{$minutes} min" : intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.($minutes % 60).' min' : '');
    }
}
