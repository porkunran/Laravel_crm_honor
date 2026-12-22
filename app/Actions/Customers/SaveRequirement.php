<?php

namespace App\Actions\Customers;

use App\Actions\Activities\LogActivity;
use App\Actions\Leads\MoveToStage;
use App\Domain\Support\MasterData;
use App\Enums\ActivityType;
use App\Enums\SystemStage;
use App\Events\RequirementChanged;
use App\Models\Customer;
use App\Models\CustomerRequirement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Adds or changes what a customer is looking for. A complete one qualifies a contacted lead. */
class SaveRequirement
{
    private const FIELDS = ['bhk', 'budget_min', 'budget_max', 'area_min_sqft', 'area_max_sqft', 'rate_max', 'purpose_id', 'timeline_id', 'notes'];

    public function __construct(private readonly LogActivity $log, private readonly MoveToStage $move, private readonly MasterData $masterData) {}

    /** @param  array<string, mixed>  $data  any of the requirement's columns, and locality_ids */
    public function handle(Customer $customer, ?CustomerRequirement $requirement, array $data, ?User $actor): CustomerRequirement
    {
        return DB::transaction(function () use ($customer, $requirement, $data, $actor) {
            $isNew = $requirement === null;
            $requirement ??= new CustomerRequirement(['customer_id' => $customer->id]);
            $requirement->fill(array_intersect_key($data, array_flip(self::FIELDS)));

            // They bought, so the old need was met. Changed, it is a new one.
            if (! $isNew && ! $requirement->is_active && $requirement->isDirty()) {
                $requirement->fill(['is_active' => true, 'fulfilled_by_booking_id' => null]);
            }

            $requirement->save();

            if (array_key_exists('locality_ids', $data)) {
                $requirement->localities()->sync($data['locality_ids']);
            }

            $requirement->load('localities');
            event(new RequirementChanged($requirement));

            if ($isNew || ! $actor) {
                return $requirement;
            }

            foreach ($customer->leads()->open()->where('requirement_id', $requirement->id)->get() as $lead) {
                $this->log->handle($lead, ActivityType::Details, 'Requirement updated', $actor, $requirement->summary());

                if ($lead->stage->system_meaning === SystemStage::Contacted && $this->isComplete($requirement)) {
                    $this->move->handle($lead, $this->masterData->option('stage.qualified'), $actor);
                }
            }

            return $requirement;
        });
    }

    private function isComplete(CustomerRequirement $requirement): bool
    {
        return $requirement->bhk !== null && ($requirement->budget_min || $requirement->budget_max) && $requirement->localities->isNotEmpty();
    }
}
