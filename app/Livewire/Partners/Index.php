<?php

namespace App\Livewire\Partners;

use App\Actions\Partners\DecidePartnerClaim;
use App\Enums\CommissionStatus;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\ChannelPartner;
use App\Models\PartnerClaim;
use App\Queries\PartnerPage;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Brokers')]
#[On('partners-updated')]
class Index extends Component
{
    use WithActor, WithFormFeedback, WithPagination;

    public const TABS = ['brokers' => 'Brokers', 'commissions' => 'Commissions'];

    #[Url(except: 'brokers')]
    public string $tab = 'brokers';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', ChannelPartner::class);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function choose(string $status): void
    {
        $this->status = CommissionStatus::tryFrom($status)->value ?? '';
        $this->resetPage();
    }

    public function decide(int $id, bool $accept, DecidePartnerClaim $action): void
    {
        $claim = PartnerClaim::with(['lead', 'partner'])->findOrFail($id);
        $this->authorize('update', $claim);

        $this->attempt(fn () => $action->handle($claim, $accept, $this->actor()), $accept ? "{$claim->partner->name} has credit for this customer" : 'Claim refused');
    }

    public function render(PartnerPage $page): View
    {
        $viewer = $this->actor();
        $this->authorize('viewAny', ChannelPartner::class);
        $showsBrokers = $this->tab !== 'commissions';

        return view('livewire.partners.index', [
            'totals' => $page->totals($viewer),
            'claims' => $page->claims($viewer),
            'showsBrokers' => $showsBrokers,
            'partners' => $showsBrokers ? $page->partners($viewer, $this->search)->paginate(20) : null,
            'commissions' => $showsBrokers ? null : $page->commissions($viewer)->when(CommissionStatus::tryFrom($this->status), fn ($query, CommissionStatus $status) => $query->where('status', $status))
                ->with(['booking.customer', 'partner', 'project'])->latest('id')->paginate(25),
        ]);
    }
}
