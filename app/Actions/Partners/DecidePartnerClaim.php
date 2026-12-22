<?php

namespace App\Actions\Partners;

use App\Actions\Activities\LogActivity;
use App\Domain\Leads\LeadLock;
use App\Enums\ActivityType;
use App\Enums\ClaimStatus;
use App\Models\Customer;
use App\Models\PartnerClaim;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A manager accepts or refuses a broker's claim on a customer we already had. */
class DecidePartnerClaim
{
    public function __construct(private readonly ClaimLeadForPartner $claims, private readonly LogActivity $log) {}

    public function handle(PartnerClaim $claim, bool $accept, User $actor): PartnerClaim
    {
        return DB::transaction(function () use ($claim, $accept, $actor) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($claim->customer_id);
            $claim = PartnerClaim::query()->lockForUpdate()->findOrFail($claim->id);

            if ($claim->status !== ClaimStatus::Pending) {
                throw ValidationException::withMessages(['claim' => 'This claim has already been decided. Refresh the page.']);
            }

            $lead = $accept ? LeadLock::open($claim->lead) : $claim->lead;

            if ($accept && $customer->leads()->open()->whereNotNull('channel_partner_id')->where('channel_partner_id', '!=', $claim->channel_partner_id)->exists()) {
                throw ValidationException::withMessages(['claim' => 'Another broker has credit for this customer by now, so this claim can only be refused']);
            }

            $claim->update(['status' => $accept ? ClaimStatus::Accepted : ClaimStatus::Refused, 'decided_by' => $actor->id, 'decided_at' => now()]);

            if ($accept) {
                $this->claims->credit($lead, $claim->partner, $actor);
            } else {
                $this->log->handle($lead, ActivityType::Details, "Broker claim refused: {$claim->partner->name}", $actor);
            }

            return $claim;
        });
    }
}
