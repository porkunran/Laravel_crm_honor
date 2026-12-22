<?php

namespace App\Livewire\Leads;

use App\Actions\Leads\ReassignLeads;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Managers give many leads to another person: the ones they ticked, or everything one person has. */
class ReassignSheet extends Component
{
    use WithFormFeedback;

    public const LABELS = ['from_id' => 'Move everything from', 'to_id' => 'Give to'];

    public bool $open = false;

    /** @var list<int> empty when moving everything of one person */
    #[Locked]
    public array $leadIds = [];

    public ?int $from_id = null;

    public ?int $to_id = null;

    /** @param  list<int|string>  $leads */
    #[On('open-reassign')]
    public function show(array $leads = []): void
    {
        $this->authorize('reassign', Lead::class);

        $this->reset('from_id', 'to_id');
        $this->leadIds = array_map(intval(...), $leads);
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function updatedFromId(): void
    {
        $this->resetValidation('from_id');
    }

    public function save(ReassignLeads $action): void
    {
        $this->authorize('reassign', Lead::class);

        $moved = $this->submit(function () use ($action) {
            $this->validate([
                'from_id' => $this->leadIds ? ['nullable'] : ['required', 'integer', Rule::in(array_keys($this->people(leaversToo: true)))],
                'to_id' => ['required', 'integer', Rule::in(array_keys($this->people()))],
            ], ['from_id.*' => 'Choose whose leads to move', 'to_id.*' => 'Choose who gets them']);

            $to = User::findOrFail($this->to_id);

            return $this->leadIds
                ? $action->chosen($this->leadIds, $to, $this->actor())
                : $action->everythingOf(User::withTrashed()->findOrFail($this->from_id), $to, $this->actor());
        });

        $this->open = false;
        $this->notify(self::amount($moved['leads'], $moved['customers']).' moved to '.User::findOrFail($this->to_id)->name);
        $this->dispatch('leads-reassigned');
    }

    public function render(): View
    {
        $from = $this->open && ! $this->leadIds && array_key_exists((int) $this->from_id, $people = $this->people(leaversToo: true)) ? $this->from_id : null;

        return view('livewire.leads.reassign-sheet', [
            'leavers' => $this->open && ! $this->leadIds ? ($people ?? $this->people(leaversToo: true)) : [],
            'people' => $this->open ? array_diff_key($this->people(), [(int) $from => true]) : [],
            'preview' => $from ? self::amount(Lead::query()->open()->where('owner_id', $from)->count(), Customer::query()->where('owner_id', $from)->count()) : null,
        ]);
    }

    public static function amount(int $leads, int $customers): string
    {
        return $leads.' '.Str::plural('lead', $leads).' and '.$customers.' '.Str::plural('customer', $customers);
    }

    /** @return array<int, string> */
    private function people(bool $leaversToo = false): array
    {
        return User::query()->when($leaversToo, fn ($query) => $query->withTrashed(), fn ($query) => $query->where('is_active', true))
            ->visibleTo($this->actor())->orderBy('name')->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->name.($user->is_active && ! $user->trashed() ? '' : ' (deactivated)')])->all();
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
