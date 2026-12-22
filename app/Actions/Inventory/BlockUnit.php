<?php

namespace App\Actions\Inventory;

use App\Actions\Activities\LogActivity;
use App\Domain\Inventory\UnitTransition;
use App\Domain\Leads\LeadLock;
use App\Domain\Support\DateText;
use App\Domain\Support\Settings;
use App\Enums\ActivityType;
use App\Enums\PermissionName;
use App\Enums\UnitStatus;
use App\Models\Lead;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Holds a unit for one lead: 48 hours, or longer when a manager says so. */
class BlockUnit
{
    public const HOURS = 48;

    public function __construct(private readonly LogActivity $log, private readonly Settings $settings) {}

    /** The last moment a manager may hold a unit until: the end of the last allowed day. */
    public function latest(): CarbonImmutable
    {
        return CarbonImmutable::now()->addDays($this->settings->integer('units.manager_block_days'))->endOfDay();
    }

    public function handle(Unit $unit, Lead $lead, User $actor, ?CarbonImmutable $until = null): Unit
    {
        $standard = CarbonImmutable::now()->addHours(self::HOURS);
        $until ??= $standard;

        if ($until->isPast() || $until->gt($this->latest())) {
            throw ValidationException::withMessages(['until' => "Choose a time in the next {$this->settings->integer('units.manager_block_days')} days"]);
        }

        if ($until->gt($standard) && ! $actor->can(PermissionName::ViewTeam->value)) {
            throw ValidationException::withMessages(['until' => 'You can block a unit for 48 hours. Ask your manager to hold it longer.']);
        }

        return DB::transaction(function () use ($unit, $lead, $actor, $until) {
            $lead = LeadLock::open($lead);
            $unit = UnitTransition::lock($unit->id);

            if ($lead->project_id !== null && $lead->project_id !== $unit->project_id) {
                throw ValidationException::withMessages(['lead_id' => 'This lead is for another project. Add the customer to this project first.']);
            }

            $extending = $unit->status === UnitStatus::Blocked && $unit->blocked_for_lead_id === $lead->id;

            if ($extending) {
                if (! $actor->can(PermissionName::ViewTeam->value)) {
                    throw ValidationException::withMessages(['until' => 'This unit is already blocked for this lead. Ask your manager to hold it longer.']);
                }

                $unit->update(['blocked_until' => $until]);
            } else {
                UnitTransition::apply($unit, UnitStatus::Blocked, ['blocked_for_lead_id' => $lead->id, 'blocked_by' => $actor->id, 'blocked_until' => $until]);
            }

            $this->log->handle($lead, ActivityType::Details, ($extending ? 'Unit held longer: ' : 'Unit blocked: ').$unit->number, $actor, null, 'Until '.DateText::moment($until));

            return $unit;
        });
    }
}
