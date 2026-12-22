<?php

namespace App\Livewire\Customers;

use App\Enums\CustomFieldEntity;
use App\Enums\PermissionName;
use App\Models\Customer;
use App\Models\User;
use App\Queries\CustomerListQuery;
use App\Queries\CustomFieldAnswers;
use App\Queries\CustomFieldFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Customers')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $show = 'all';

    #[Url(except: '')]
    public ?string $owner = '';

    /** @var array<string, string|null> filters on custom fields, by form name */
    #[Url(as: 'f', except: [])]
    public array $custom = [];

    public bool $filtersOpen = false;

    public function mount(): void
    {
        $this->authorize('viewAny', Customer::class);
    }

    public function updated(string $property): void
    {
        if ($property !== 'filtersOpen') {
            $this->resetPage();
        }
    }

    public function choose(string $chip): void
    {
        $this->show = array_key_exists($chip, CustomerListQuery::CHIPS) ? $chip : 'all';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('custom');
        $this->resetPage();
    }

    public function render(CustomerListQuery $customers, CustomFieldAnswers $answers): View
    {
        $custom = CustomFieldFilter::only($this->custom);

        /** @var User $user */
        $user = Auth::user();
        $isManager = $user->can(PermissionName::ViewTeam->value);

        return view('livewire.customers.index', [
            'customers' => $customers->get($user, $this->show, $this->search, (string) $this->owner, $custom)->paginate(25),
            'counts' => $customers->counts($user, $this->search, (string) $this->owner, $custom),
            'customFields' => $answers->fields(CustomFieldEntity::Customer),
            'activeFilters' => count($custom),
            'people' => $isManager ? ['none' => 'No owner'] + User::withTrashed()->visibleTo($user)->orderBy('name')->pluck('name', 'id')->all() : [],
        ]);
    }
}
