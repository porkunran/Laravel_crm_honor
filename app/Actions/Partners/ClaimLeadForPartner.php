<?php

namespace App\Actions\Partners;

use App\Actions\Activities\LogActivity;
use App\Domain\Leads\LeadLock;
use App\Enums\ActivityType;
use App\Enums\ClaimStatus;
use App\Enums\PermissionName;
use App\Events\PartnerClaimRaised;
use App\Models\ChannelPartner;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\PartnerClaim;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A broker says they brought this customer. The credit is per customer and lasts while a
 * broker-credited lead is open: a second broker is refused, with the reason kept. If the
 * customer already had an open lead without a broker, a manager decides, unless that lead
 * came from a broker whose name was still missing.
 */
class ClaimLeadForPartner
{
    public function __construct(private readonly LogActivity $log) {}

    /** @param  bool  $isNewLead  claimed with the enquiry itself, so nobody worked this lead before the broker */
    public function handle(Lead $lead, ChannelPartner $partner, ?User $actor, bool $isNewLead = false): PartnerClaim
    {
        if (! $partner->is_active) {
            throw ValidationException::withMessages(['channel_partner_id' => "{$partner->name} is inactive. Choose another broker or make them active first."]);
        }

        return DB::transaction(function () use ($lead, $partner, $actor, $isNewLead) {
            Customer::query()->lockForUpdate()->findOrFail($lead->customer_id);
            $lead = LeadLock::open($lead);

            $others = $lead->customer->leads()->open()->whereKeyNot($lead->id)->with(['channelPartner', 'source', 'partnerClaims'])->get();
            $holder = $lead->channelPartner ?? $others->firstWhere('channel_partner_id', '!=', null)?->channelPartner;

            if ($holder && ! $holder->is($partner)) {
                $claim = $this->record($lead, $partner, ClaimStatus::Refused, "{$holder->name} already has credit for this customer, until that lead closes", $actor);
                $this->log->handle($lead, ActivityType::Details, "Broker claim refused: {$partner->name}", $actor, $claim->reason);

                return $claim;
            }

            if ($lead->channelPartner?->is($partner)) {
                throw ValidationException::withMessages(['channel_partner_id' => "{$partner->name} already has credit for this lead"]);
            }

            $wasOursFirst = ! $holder && ($others->reject->missingBroker()->isNotEmpty() || ! ($isNewLead || $lead->missingBroker()));

            if ($wasOursFirst && ! $actor?->can(PermissionName::ViewTeam->value)) {
                $claim = $lead->pendingClaim()->first();

                if ($claim) {
                    throw ValidationException::withMessages(['channel_partner_id' => 'A manager is already deciding on a broker for this lead']);
                }

                $claim = $this->record($lead, $partner, ClaimStatus::Pending, 'The customer already had a lead without a broker', $actor);
                $this->log->handle($lead, ActivityType::Details, "Broker claim waiting for a manager: {$partner->name}", $actor, $claim->reason);
                event(new PartnerClaimRaised($claim, $actor));

                return $claim;
            }

            $claim = $this->record($lead, $partner, ClaimStatus::Accepted, null, $actor);
            $this->credit($lead, $partner, $actor);

            return $claim;
        });
    }

    public function credit(Lead $lead, ChannelPartner $partner, ?User $actor): void
    {
        $lead->update(['channel_partner_id' => $partner->id, 'partner_registered_at' => now()]);
        $lead->setRelation('channelPartner', $partner);

        $this->log->handle($lead, ActivityType::Details, "Broker: {$partner->name}", $actor, 'Has credit for this customer until the lead closes');
    }

    private function record(Lead $lead, ChannelPartner $partner, ClaimStatus $status, ?string $reason, ?User $actor): PartnerClaim
    {
        $decided = $status === ClaimStatus::Pending ? [] : ['decided_by' => $actor?->id, 'decided_at' => now()];

        return PartnerClaim::create(['lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'channel_partner_id' => $partner->id, 'status' => $status, 'reason' => $reason, 'created_by' => $actor?->id] + $decided);
    }
}
