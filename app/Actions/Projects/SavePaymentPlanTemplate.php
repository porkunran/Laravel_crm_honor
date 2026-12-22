<?php

namespace App\Actions\Projects;

use App\Domain\Inventory\ProjectLock;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The plan each new booking of this project starts with. Bookings already made keep theirs. */
class SavePaymentPlanTemplate
{
    /** @param  list<array{title: string, percent: float|int|string, days: int|string|null}>  $lines */
    public function handle(Project $project, array $lines, User $actor): Project
    {
        $plan = array_map(fn (array $line) => [
            'title' => trim($line['title']),
            'percent' => round((float) $line['percent'], 2),
            'days' => in_array($line['days'], [null, ''], true) ? null : (int) $line['days'],
        ], $lines);

        $total = round(array_sum(array_column($plan, 'percent')), 2);

        if ($total !== 100.0) {
            throw ValidationException::withMessages(['plan' => "The stages add up to {$total}%. They must add up to 100%."]);
        }

        return DB::transaction(function () use ($project, $plan, $actor) {
            $project = ProjectLock::editable($project);
            $project->update(['payment_plan' => $plan]);

            activity('projects')->performedOn($project)->causedBy($actor)->event('payment_plan_changed')->log("Changed the payment plan of {$project->name}");

            return $project;
        });
    }
}
