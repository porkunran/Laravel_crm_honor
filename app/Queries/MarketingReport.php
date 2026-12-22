<?php

namespace App\Queries;

use App\Domain\Reports\Numbers;
use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\CommissionStatus;
use App\Enums\LeadFact;
use App\Enums\Measure;
use App\Models\Campaign;
use App\Models\CampaignSpend;
use App\Models\PartnerCommission;

/** What each source and campaign cost and brought in. Whole months, because spend is entered by month. */
final class MarketingReport
{
    public function __construct(private readonly GrowthReport $growth, private readonly LeadFacts $facts) {}

    /**
     * What brokers earned on bookings of the period counts as spend on their source.
     *
     * @return list<array{id: int, name: string, numbers: Numbers, spend: int, commission: int}> highest spend first
     */
    public function sources(ReportScope $scope, Period $period): array
    {
        $spend = CampaignSpend::query()->join('campaigns', 'campaigns.id', '=', 'campaign_spend.campaign_id')->whereBetween('month', [$period->from->startOfMonth()->toDateString(), $period->to->toDateString()])
            ->toBase()->selectRaw('campaigns.source_id as source, sum(campaign_spend.amount) as total')->groupBy('source')->pluck('total', 'source')->map(fn (mixed $total) => (int) $total);
        $commission = PartnerCommission::query()->where('partner_commissions.status', '!=', CommissionStatus::Reversed)
            ->join('bookings', 'bookings.id', '=', 'partner_commissions.booking_id')->join('leads', 'leads.id', '=', 'bookings.lead_id')->whereNull('bookings.deleted_at')
            ->whereBetween('bookings.booked_on', [$period->from->toDateString(), $period->to->toDateString()])
            ->toBase()->selectRaw('leads.source_id as source, sum(partner_commissions.amount) as total')->groupBy('source')->pluck('total', 'source')->map(fn (mixed $total) => (int) $total);

        $names = $this->facts->labels(LeadFact::Source);
        $numbers = collect($this->growth->split('source_id', $scope, $period))->pluck('numbers', 'id');
        $rows = [];

        foreach ($numbers->keys()->merge($spend->keys())->merge($commission->keys())->unique() as $id) {
            $rows[] = ['id' => (int) $id, 'name' => $names[(int) $id] ?? 'Unknown', 'numbers' => $numbers->get($id) ?? new Numbers, 'spend' => $spend->get($id, 0) + $commission->get($id, 0), 'commission' => $commission->get($id, 0)];
        }

        usort($rows, fn (array $a, array $b) => [$b['spend'], $b['numbers']->get(Measure::Leads)] <=> [$a['spend'], $a['numbers']->get(Measure::Leads)]);

        return $rows;
    }

    /** @return list<array{campaign: Campaign, numbers: Numbers|null, spend: int}> numbers are null when its leads do not name it, as with a portal package */
    public function campaigns(ReportScope $scope, Period $period): array
    {
        $counts = [];

        foreach ([Measure::Leads, Measure::VisitsDone, Measure::Bookings, Measure::BookingValue] as $measure) {
            $records = MeasuredRecords::of($measure);
            $found = $records->within($scope, $period)->toBase()->whereNotNull('leads.campaign_id')->select([])->selectRaw("leads.campaign_id as campaign, sum({$records->value}) as total")->groupBy('campaign')->pluck('total', 'campaign');

            foreach ($found as $campaign => $total) {
                $counts[$campaign][$measure->value] = (int) $total;
            }
        }

        $range = [$period->from->startOfMonth()->toDateString(), $period->to->toDateString()];
        $campaigns = Campaign::query()->with('source')->withSum(['spend' => fn ($query) => $query->whereBetween('month', $range)], 'amount')->withExists('leads')->orderBy('name')->get();

        return array_values($campaigns->map(fn (Campaign $campaign) => [
            'campaign' => $campaign, 'spend' => (int) $campaign->getAttribute('spend_sum_amount'),
            'numbers' => $campaign->getAttribute('leads_exists') ? new Numbers($counts[$campaign->id] ?? []) : null,
        ])->sortByDesc('spend')->all());
    }

    /**
     * The best and worst buys of the period, in words an owner can act on.
     *
     * @param  list<array{id: int, name: string, numbers: Numbers, spend: int, commission: int}>  $sources
     * @return array{best: array{name: string, cost: int}|null, none: list<array{name: string, spend: int}>}
     */
    public static function findings(array $sources): array
    {
        $paid = collect($sources)->where('spend', '>', 0);
        $best = $paid->filter(fn (array $row) => $row['numbers']->get(Measure::Bookings) > 0)->sortBy(fn (array $row) => $row['spend'] / $row['numbers']->get(Measure::Bookings))->first();

        return [
            'best' => $best ? ['name' => $best['name'], 'cost' => intdiv($best['spend'], $best['numbers']->get(Measure::Bookings))] : null,
            'none' => array_values($paid->filter(fn (array $row) => $row['numbers']->get(Measure::Bookings) === 0)->map(fn (array $row) => ['name' => $row['name'], 'spend' => $row['spend']])->all()),
        ];
    }
}
