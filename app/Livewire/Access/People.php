<?php

namespace App\Livewire\Access;

use App\Actions\Access\CreateUser;
use App\Actions\Access\ResetUserTwoFactor;
use App\Actions\Access\SendUserInvite;
use App\Actions\Access\SetUserActive;
use App\Actions\Access\UpdateUser;
use App\Domain\Support\PhoneNumber;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Team;
use App\Models\User;
use App\Rules\UserRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('People')]
class People extends Component
{
    use WithFormFeedback, WithPagination;

    public const LABELS = ['name' => 'Name', 'email' => 'Email', 'phone' => 'Mobile', 'whatsapp_phone' => 'WhatsApp', 'role' => 'Role', 'team_id' => 'Team'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'role', except: '')]
    public string $roleFilter = '';

    #[Url(as: 'status', except: 'active')]
    public string $status = 'active';

    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public ?string $phone = '';

    public ?string $whatsapp_phone = '';

    public string $role = '';

    public ?int $team_id = null;

    public bool $takes_new_leads = true;

    public bool $booking_documents = false;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'roleFilter', 'status'], true)) {
            $this->resetPage();
        } elseif (array_key_exists($property, self::LABELS)) {
            $this->validateOnly($property, UserRules::rules($this->editing()), UserRules::messages());
        }
    }

    public function create(): void
    {
        $this->authorize('create', User::class);

        $this->reset('editingId', 'name', 'email', 'phone', 'whatsapp_phone', 'role', 'team_id', 'takes_new_leads', 'booking_documents');
        $this->role = RoleName::Executive->value;
        $this->openForm();
    }

    public function edit(int $id): void
    {
        $user = User::with('roles')->findOrFail($id);
        $this->authorize('update', $user);

        $this->editingId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->phone = PhoneNumber::display($user->phone);
        $this->whatsapp_phone = PhoneNumber::display($user->whatsapp_phone);
        $this->role = $user->roleName()->value ?? '';
        $this->team_id = $user->team_id;
        $this->takes_new_leads = $user->takes_new_leads;
        $this->booking_documents = $user->hasDirectPermission(PermissionName::ManageBookingDocuments->value);
        $this->openForm();
    }

    public function save(CreateUser $create, UpdateUser $update): void
    {
        $user = $this->editing();
        $user ? $this->authorize('update', $user) : $this->authorize('create', User::class);

        $this->submit(function () use ($user, $create, $update) {
            $data = $this->validate(UserRules::rules($user), UserRules::messages());

            $user ? $update->handle($user, $data, $this->actor()) : $create->handle($data, $this->actor());
        });

        $this->formOpen = false;
        $this->notify($user ? 'Changes saved' : "Added. An invitation is on its way to {$this->email}.");
    }

    public function setActive(int $id, bool $active, SetUserActive $action): void
    {
        $user = User::findOrFail($id);
        $this->authorize('update', $user);

        try {
            $action->handle($user, $active, $this->actor());
        } catch (ValidationException $exception) {
            $this->notify($exception->getMessage(), 'warning');

            return;
        }

        $this->formOpen = false;
        $this->notify($active ? "{$user->name} can sign in again" : "{$user->name} is deactivated and signed out");
    }

    public function sendInvite(int $id, SendUserInvite $action): void
    {
        $user = User::findOrFail($id);
        $this->authorize('update', $user);

        $action->handle($user);
        $this->notify("Invitation sent to {$user->email}");
    }

    public function resetTwoFactor(int $id, ResetUserTwoFactor $action): void
    {
        $user = User::findOrFail($id);
        $this->authorize('update', $user);

        $action->handle($user, $this->actor());
        $this->formOpen = false;
        $this->notify("{$user->name} will set up two-step sign-in again at next sign-in");
    }

    public function render(): View
    {
        $this->authorize('viewAny', User::class);

        return view('livewire.access.people', [
            'people' => User::query()->visibleTo($this->actor())->with(['roles', 'team'])
                ->when($this->status !== 'all', fn (Builder $query) => $query->where('is_active', $this->status !== 'inactive'))
                ->when(RoleName::tryFrom($this->roleFilter), fn (Builder $query, RoleName $role) => $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', $role->value)))
                ->when(trim($this->search), fn (Builder $query, string $term) => $query->where(fn (Builder $match) => $match
                    ->whereLike('name', "%{$term}%")
                    ->orWhereLike('email', "%{$term}%")
                    ->orWhereLike('phone', '%'.(preg_replace('/[\s-]+/', '', $term)).'%')))
                ->orderBy('name')
                ->paginate(20),
            'roles' => collect(RoleName::cases())->mapWithKeys(fn (RoleName $role) => [$role->value => $role->label()])->all(),
            'teams' => $this->formOpen ? Team::query()->orderBy('name')->pluck('name', 'id')->all() : [],
            'editing' => $this->editing(),
        ]);
    }

    private function openForm(): void
    {
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    private function editing(): ?User
    {
        return $this->editingId ? User::with('roles')->findOrFail($this->editingId) : null;
    }

    private function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
