<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Enums\ActivityType;
use App\Events\LeadsReassigned;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves many open leads to one person in a single step: chosen leads, or everything someone has,
 * including customers whose leads are all closed. Each timeline records it; the new owner gets one alert.
 */
class ReassignLeads
{
    public function __construct(private readonly AssignLead $assign, private readonly LogActivity $log) {}

    /**
     * @param  list<int>  $leadIds
     * @return array{leads: int, customers: int}
     */
    public function chosen(array $leadIds, User $to, User $actor): array
    {
        return $this->move($leadIds, null, $to, $actor);
    }

    /** @return array{leads: int, customers: int} */
    public function everythingOf(User $from, User $to, User $actor): array
    {
        if ($from->is($to)) {
            throw ValidationException::withMessages(['to_id' => "Choose someone other than {$from->name}"]);
        }

        return $this->move(null, $from, $to, $actor);
    }

    /**
     * @param  list<int>|null  $leadIds
     * @return array{leads: int, customers: int}
     */
    private function move(?array $leadIds, ?User $from, User $to, User $actor): array
    {
        if (! $to->is_active) {
            throw ValidationException::withMessages(['to_id' => "{$to->name} no longer uses the CRM. Choose someone else."]);
        }

        return DB::transaction(function () use ($leadIds, $from, $to, $actor) {
            $before = Customer::query()->where('owner_id', $to->id)->count();

            $leads = Lead::query()->visibleTo($actor)->open()
                ->when($from, fn ($query, User $from) => $query->where('owner_id', $from->id))
                ->when($leadIds !== null, fn ($query) => $query->whereKey($leadIds))
                ->where(fn ($query) => $query->whereNull('owner_id')->orWhere('owner_id', '!=', $to->id))
                ->orderBy('id')->get();

            foreach ($leads as $lead) {
                $this->assign->handle($lead, $to, $actor, inBulk: true);
            }

            // Customers without an open lead of this person: past enquiries they still look after.
            if ($from) {
                foreach (Customer::query()->where('owner_id', $from->id)->lockForUpdate()->get() as $customer) {
                    $customer->update(['owner_id' => $to->id]);
                    $this->log->handle($customer, ActivityType::Assignment, "Now looked after by {$to->name}", $actor, "Was with {$from->name}");
                    activity('customers')->performedOn($customer)->causedBy($actor)->event('reassigned')
                        ->withProperties(['old' => ['owner' => $from->name], 'attributes' => ['owner' => $to->name]])->log("Reassigned {$customer->name}");
                }
            }

            $moved = ['leads' => $leads->count(), 'customers' => Customer::query()->where('owner_id', $to->id)->count() - $before];

            if ($moved['leads'] + $moved['customers'] === 0) {
                throw ValidationException::withMessages($from
                    ? ['from_id' => "{$from->name} has no open leads or customers to move"]
                    : ['to_id' => "Nothing to move: these leads are closed, or already with {$to->name}"]);
            }

            event(new LeadsReassigned($to, $actor, $from, $moved['leads'], $moved['customers']));

            return $moved;
        });
    }
}
