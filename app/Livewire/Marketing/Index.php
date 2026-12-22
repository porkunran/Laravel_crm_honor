<?php

namespace App\Livewire\Marketing;

use App\Actions\Marketing\SaveCampaign;
use App\Actions\Marketing\SaveMonthlySpend;
use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Campaign;
use App\Models\CampaignSpend;
use App\Models\LeadSource;
use App\Queries\MarketingReport;
use App\Rules\CampaignRules;
use App\Rules\SpendAmount;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** What we pay per lead, visit and booking, and where the monthly spend is entered. */
#[Title('Marketing')]
class Index extends Component
{
    use WithActor, WithFormFeedback;

    public const PERIODS = ['this_month' => 'This month', 'last_month' => 'Last month', '3' => 'Last 3 months', '6' => 'Last 6 months', '12' => 'Last 12 months'];

    public const LABELS = ['source_id' => 'Source', 'name' => 'Name', 'starts_on' => 'Starts on', 'ends_on' => 'Ends on', 'month' => 'Month'];

    #[Url(except: '3')]
    public string $period = '3';

    /** Which form is open: campaign or spend. */
    #[Locked]
    public string $form = 'campaign';

    public bool $open = false;

    #[Locked]
    public ?int $campaignId = null;

    public string $source_id = '';

    public string $name = '';

    public ?string $starts_on = null;

    public ?string $ends_on = null;

    /** The month spend is entered for, as Y-m. */
    public string $month = '';

    /** @var array<int, string> by campaign */
    public array $amounts = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Campaign::class);
    }

    public function editCampaign(?int $id = null): void
    {
        $campaign = $id ? Campaign::findOrFail($id) : null;
        $campaign ? $this->authorize('update', $campaign) : $this->authorize('create', Campaign::class);

        $this->form = 'campaign';
        $this->campaignId = $campaign?->id;
        $this->source_id = (string) $campaign?->source_id;
        $this->name = (string) $campaign?->name;
        $this->starts_on = $campaign?->starts_on?->toDateString();
        $this->ends_on = $campaign?->ends_on?->toDateString();
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function enterSpend(): void
    {
        $this->authorize('create', CampaignSpend::class);
        $this->form = 'spend';
        $this->month = CarbonImmutable::today()->format('Y-m');
        $this->fillAmounts();
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function updatedMonth(): void
    {
        $this->fillAmounts();
        $this->resetValidation();
    }

    public function save(SaveCampaign $saveCampaign, SaveMonthlySpend $saveSpend): void
    {
        if ($this->form === 'spend') {
            $this->authorize('create', CampaignSpend::class);
            $this->submit(function () use ($saveSpend) {
                $this->validate(['month' => ['required', 'date_format:Y-m', 'in:'.implode(',', array_keys($this->months()))], 'amounts.*' => ['nullable', 'string', new SpendAmount]], ['month.*' => 'Choose a month']);
                $allowed = $this->running()->modelKeys();
                $saveSpend->handle($this->monthStart(), collect($this->amounts)->only($allowed)->map(fn (?string $text) => trim((string) $text) === '' ? null : SpendAmount::parse((string) $text))->all(), $this->actor());
            });
        } else {
            $campaign = $this->campaignId ? Campaign::findOrFail($this->campaignId) : null;
            $campaign ? $this->authorize('update', $campaign) : $this->authorize('create', Campaign::class);
            $this->submit(fn () => $saveCampaign->handle($campaign, $this->validate(CampaignRules::rules($campaign, $this->source_id), CampaignRules::messages())));
        }

        $this->open = false;
        $this->notify($this->form === 'spend' ? 'Spend saved' : 'Campaign saved');
    }

    public function render(MarketingReport $report): View
    {
        $today = CarbonImmutable::today();
        $period = match ($this->period) {
            'this_month' => Period::month($today),
            'last_month' => Period::month($today->subMonthNoOverflow()),
            '6', '12' => Period::months($today->startOfMonth()->subMonths((int) $this->period - 1), $today),
            default => Period::months($today->startOfMonth()->subMonths(2), $today),
        };
        $scope = ReportScope::for($this->actor());
        $sources = $report->sources($scope, $period);

        return view('livewire.marketing.index', [
            'shown' => $period,
            'scope' => $scope,
            'sources' => $sources,
            'campaigns' => $report->campaigns($scope, $period),
            'findings' => MarketingReport::findings($sources),
            'missing' => $this->withoutSpend($today->startOfMonth()->subMonth()),
            'options' => LeadSource::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all(),
            'months' => $this->months(),
            'running' => $this->open && $this->form === 'spend' ? $this->running() : new Collection,
        ]);
    }

    private function fillAmounts(): void
    {
        $known = CampaignSpend::query()->where('month', $this->monthStart()->toDateString())->pluck('amount', 'campaign_id');
        $this->amounts = $this->running()->mapWithKeys(fn (Campaign $campaign) => [$campaign->id => $known->has($campaign->id) ? (string) $known[$campaign->id] : ''])->all();
    }

    /** @return Collection<int, Campaign> campaigns that ran in the chosen month */
    private function running(): Collection
    {
        return $this->ranIn($this->monthStart())->with('source')->orderBy('source_id')->orderBy('name')->get();
    }

    /** @return Builder<Campaign> */
    private function ranIn(CarbonImmutable $month): Builder
    {
        return Campaign::query()->where(fn (Builder $query) => $query->whereNull('starts_on')->orWhere('starts_on', '<=', $month->endOfMonth()->toDateString()))
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>=', $month->toDateString()));
    }

    /** @return Collection<int, Campaign> that ran in this month without an amount for it */
    private function withoutSpend(CarbonImmutable $month): Collection
    {
        return $this->ranIn($month)->where(fn (Builder $query) => $query->whereNotNull('starts_on')->orWhere('created_at', '<', $month->addMonth()))->whereDoesntHave('spend', fn (Builder $query) => $query->where('month', $month->toDateString()))->orderBy('name')->get();
    }

    private function monthStart(): CarbonImmutable
    {
        return CarbonImmutable::canBeCreatedFromFormat($this->month, 'Y-m') ? CarbonImmutable::parse("{$this->month}-01") : CarbonImmutable::today()->startOfMonth();
    }

    /** @return array<string, string> the last 13 months, newest first */
    private function months(): array
    {
        $first = CarbonImmutable::today()->startOfMonth();

        return collect(range(0, 12))->mapWithKeys(fn (int $back) => [$first->subMonths($back)->format('Y-m') => $first->subMonths($back)->format('F Y')])->all();
    }
}
