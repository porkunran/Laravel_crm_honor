<?php

namespace App\Domain\Bookings;

use App\Models\Project;
use Carbon\CarbonImmutable;

/** Turns a project's payment plan template into dated amounts for one booking. */
final class PaymentPlan
{
    /** @return list<array{title: string, percent: float|int, days: int|null}> the project's own plan, or the standard one */
    public static function templateFor(Project $project): array
    {
        return $project->payment_plan ?: config('crm.payment_plan');
    }

    /**
     * Whole rupees that add up to the agreement value exactly; rounding goes into the last line.
     *
     * @param  list<array{title: string, percent: float|int, days: int|null}>  $template
     * @return list<array{title: string, amount: int, due_on: string|null}>
     */
    public static function build(array $template, int $agreementValue, CarbonImmutable $bookedOn): array
    {
        $left = $agreementValue;
        $last = count($template) - 1;
        $lines = [];

        foreach ($template as $index => $line) {
            $amount = $index === $last ? $left : (int) round($agreementValue * $line['percent'] / 100);
            $left -= $amount;
            $lines[] = ['title' => $line['title'], 'amount' => $amount, 'due_on' => $line['days'] === null ? null : $bookedOn->addDays((int) $line['days'])->toDateString()];
        }

        return $lines;
    }
}
