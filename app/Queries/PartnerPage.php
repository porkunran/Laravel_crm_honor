<?php

namespace App\Queries;

use App\Enums\ClaimStatus;
use App\Enums\CommissionStatus;
use App\Enums\VisitStatus;
use App\Models\Booking;
use App\Models\ChannelPartner;
use App\Models\Lead;
use App\Models\PartnerClaim;
use App\Models\PartnerCommission;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Brokers, what they bring and what they are owed. Managers count their own team's leads. */
final class PartnerPage
{
    /** @return array{leads: int, share: int, bookings: int, due: int, pending: int, paid: int} */
    public function totals(User $viewer): array
    {
        $all = Lead::query()->visibleTo($viewer)->count();
        $leads = Lead::query()->visibleTo($viewer)->whereNotNull('channel_partner_id')->count();

        return [
            'leads' => $leads,
            'share' => $all ? (int) round(100 * $leads / $all) : 0,
            'bookings' => Booking::query()->visibleTo($viewer)->active()->whereHas('commission')->count(),
            'due' => (int) $this->commissions($viewer)->whereIn('status', [CommissionStatus::Pending, CommissionStatus::Approved])->sum('amount'),
            'pending' => $this->commissions($viewer)->where('status', CommissionStatus::Pending)->count(),
            'paid' => (int) $this->commissions($viewer)->where('status', CommissionStatus::Paid)->whereYear('paid_on', now()->year)->sum('amount'),
        ];
    }

    /** @return Builder<ChannelPartner> with open_leads_count, visits_count, bookings_count and due_sum */
    public function partners(User $viewer, string $search = ''): Builder
    {
        $term = trim($search);
        $digits = (string) preg_replace('/\D+/', '', $term);
        $leads = fn (): Builder => Lead::query()->visibleTo($viewer)->whereColumn('leads.channel_partner_id', 'channel_partners.id');

        return ChannelPartner::query()->select('channel_partners.*')
            ->selectSub($leads()->open()->selectRaw('count(*)'), 'open_leads_count')
            ->selectSub(SiteVisit::query()->where('status', VisitStatus::Done)->whereIn('lead_id', $leads()->select('leads.id'))->selectRaw('count(*)'), 'visits_count')
            ->selectSub(Booking::query()->active()->whereIn('lead_id', $leads()->select('leads.id'))->selectRaw('count(*)'), 'bookings_count')
            ->selectSub($this->commissions($viewer)->whereColumn('partner_commissions.channel_partner_id', 'channel_partners.id')->whereIn('status', [CommissionStatus::Pending, CommissionStatus::Approved])->selectRaw('coalesce(sum(amount), 0)'), 'due_sum')
            ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match->whereLike('name', "%{$term}%")->orWhereLike('firm', "%{$term}%")
                ->when(strlen($digits) >= 4, fn (Builder $query) => $query->orWhereLike('phone', "%{$digits}%"))))
            ->orderByDesc('is_active')->orderBy('name');
    }

    /** @return Builder<PartnerCommission> */
    public function commissions(User $viewer): Builder
    {
        return PartnerCommission::query()->whereIn('booking_id', Booking::query()->visibleTo($viewer)->select('id'));
    }

    /** @return Collection<int, PartnerClaim> claims waiting for this manager */
    public function claims(User $viewer): Collection
    {
        return PartnerClaim::query()->where('status', ClaimStatus::Pending)->whereIn('lead_id', Lead::query()->visibleTo($viewer)->select('id'))->with(['lead.customer', 'lead.project', 'partner'])->oldest('id')->get();
    }
}
