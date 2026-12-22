<?php

namespace Database\Factories;

use App\Enums\FollowUpType;
use App\Models\Customer;
use App\Models\CustomerRequirement;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A contacted lead with its next call due in two hours, as CreateLead and a first call would leave it.
 *
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'project_id' => Project::factory(),
            'source_id' => fn () => LeadSource::query()->where('system_key', 'walk_in')->value('id'),
            'stage_id' => fn () => self::option('stage.contacted'),
            'first_contacted_at' => now(),
            'last_activity_at' => now(),
            'stage_changed_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Lead $lead) {
            $lead->requirement_id ??= CustomerRequirement::create(['customer_id' => $lead->customer_id, 'bhk' => 2, 'budget_max' => 4_500_000])->id;
            $lead->save();
            $lead->customer->update(['owner_id' => $lead->customer->owner_id ?? $lead->owner_id]);

            if ($lead->isOpen() && ! $lead->nextFollowUp()->exists()) {
                FollowUp::create(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'assigned_to' => $lead->owner_id, 'type' => FollowUpType::Call, 'title' => 'Follow-up call', 'due_at' => now()->addHours(2)]);
            }

            $lead->unsetRelations();
        });
    }

    public function ownedBy(?User $owner): static
    {
        return $this->state(['owner_id' => $owner?->id]);
    }

    public function stage(string $key): static
    {
        return $this->state(fn () => ['stage_id' => self::option("stage.{$key}")]);
    }

    public function lost(string $reason = 'no_matching_project'): static
    {
        return $this->stage('lost')->state(fn () => ['closed_at' => now(), 'lost_reason_id' => self::option("lost_reason.{$reason}")]);
    }

    private static function option(string $key): int
    {
        return (int) MasterDataOption::query()->where('system_key', $key)->value('id');
    }
}
