<?php

namespace App\Actions\Partners;

use App\Enums\CommissionType;
use App\Models\ChannelPartner;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Gives a broker their own rate on one project, or puts them back on the project's rate. New bookings use it. */
class SavePartnerRate
{
    public function handle(ChannelPartner $partner, Project $project, ?CommissionType $type, float $value, User $actor): void
    {
        DB::transaction(function () use ($partner, $project, $type, $value, $actor) {
            if ($type === null) {
                $partner->rates()->where('project_id', $project->id)->delete();
            } else {
                $partner->rates()->updateOrCreate(['project_id' => $project->id], ['commission_type' => $type, 'commission_value' => $value]);
            }

            activity('partners')->performedOn($partner)->causedBy($actor)->event('rate_changed')
                ->withProperties(['attributes' => ['project' => $project->name, 'commission' => $type?->describe($value) ?? "The project's rate"]])->log("Changed the commission of {$partner->name}");
        });
    }
}
