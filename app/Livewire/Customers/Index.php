<?php

namespace App\Livewire\Customers;

use App\Enums\PermissionName;
use App\Models\Customer;
use App\Models\User;
use App\Queries\CustomerListQuery;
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

    public function mount(): void
    {
        $this->authorize('viewAny', Customer::class);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function choose(string $chip): void
    {
        $this->show = array_key_exists($chip, CustomerListQuery::CHIPS) ? $chip : 'all';
        $this->resetPage();
    }

    public function render(CustomerListQuery $customers): View
    {
        /** @var User $user */
        $user = Auth::user();
        $isManager = $user->can(PermissionName::ViewTeam->value);

        return view('livewire.customers.index', [
            'customers' => $customers->get($user, $this->show, $this->search, (string) $this->owner)->paginate(25),
            'counts' => $customers->counts($user, $this->search, (string) $this->owner),
            'people' => $isManager ? ['none' => 'No owner'] + User::withTrashed()->visibleTo($user)->orderBy('name')->pluck('name', 'id')->all() : [],
        ]);
    }
}
