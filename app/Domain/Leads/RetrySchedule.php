<?php

namespace App\Domain\Leads;

use App\Domain\Support\Settings;
use App\Domain\Support\WorkingHours;
use Carbon\CarbonImmutable;

/**
 * When to try again after a call nobody answers. The "leads.retry_gaps" setting lists one gap
 * per retry, such as "2h, 1d, 3d", so the length of the list is the number of retries.
 */
final class RetrySchedule
{
    public function __construct(private readonly WorkingHours $hours, private readonly Settings $settings) {}

    /** @return CarbonImmutable|null null once the retries are used up and the manager takes a look */
    public function after(int $missedCalls, CarbonImmutable $now): ?CarbonImmutable
    {
        $gap = $this->gaps()[$missedCalls - 1] ?? null;

        if ($gap === null) {
            return null;
        }

        [$amount, $unit] = $gap;

        return $this->hours->clamp($unit === 'h' ? $now->addHours($amount) : $now->addDays($amount));
    }

    /** @return list<array{0: int, 1: string}> */
    private function gaps(): array
    {
        preg_match_all('/(\d+)\s*([hd])/i', $this->settings->string('leads.retry_gaps'), $found, PREG_SET_ORDER);

        return array_map(fn (array $gap) => [(int) $gap[1], strtolower($gap[2])], $found);
    }
}
