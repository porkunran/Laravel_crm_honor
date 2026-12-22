<div class="flex flex-col gap-5">
    @php $canManage = auth()->user()->can('create', \App\Models\User::class); @endphp
    <x-layout.page-header title="People" :description="$canManage ? 'Everyone who can sign in' : 'You and your team'">
        @if ($canManage)<x-ui.button icon="plus" wire:click="create">Add person</x-ui.button>@endif
    </x-layout.page-header>

    <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_10rem]">
        <x-ui.input label="Search" name="search" type="search" placeholder="Name, email or mobile" wire:model.live.debounce.300ms="search" />
        <x-ui.select label="Role" name="roleFilter" placeholder="All roles" :options="$roles" wire:model.live="roleFilter" />
        <x-ui.select label="Status" name="status" :options="['active' => 'Active', 'inactive' => 'Deactivated', 'all' => 'All']" wire:model.live="status" />
    </div>

    @if ($people->isEmpty())
        <x-ui.card as="div"><x-ui.empty-state title="No one matches" icon="users">Try a different name, role or status.</x-ui.empty-state></x-ui.card>
    @else
        <x-ui.table label="People" :columns="array_merge(['Name', 'Role', 'Team', 'Mobile', 'Last sign-in', 'Status'], $canManage ? [''] : [])" class="hidden md:block">
            @foreach ($people as $person)
                <tr wire:key="row-{{ $person->id }}">
                    <td><p class="font-semibold">{{ $person->name }}</p><p class="text-xs text-muted">{{ $person->email }}</p></td>
                    <td class="whitespace-nowrap">{{ $person->roleName()?->label() ?? 'None' }}</td>
                    <td>{{ $person->team->name ?? '—' }}</td>
                    <td class="num whitespace-nowrap">{{ \App\Domain\Support\PhoneNumber::display($person->phone) ?: '—' }}</td>
                    <td class="num whitespace-nowrap">{{ $person->last_login_at?->format('d/m/Y, g:i a') ?? 'Never' }}</td>
                    <td><x-ui.badge :colour="$person->is_active ? 'success' : 'neutral'">{{ $person->is_active ? 'Active' : 'Deactivated' }}</x-ui.badge></td>
                    @if ($canManage)<td class="text-right"><x-ui.button size="sm" variant="secondary" :aria-label="'Edit '.$person->name" wire:click="edit({{ $person->id }})">Edit</x-ui.button></td>@endif
                </tr>
            @endforeach
        </x-ui.table>

        <ul class="flex flex-col gap-3 md:hidden">
            @foreach ($people as $person)
                <li wire:key="card-{{ $person->id }}" class="flex items-center gap-3 rounded-card border border-line bg-surface p-3.5">
                    <x-ui.avatar :name="$person->name" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-semibold">{{ $person->name }}</p>
                        <p class="truncate text-xs text-muted">{{ $person->roleName()?->label() ?? 'No role' }}{{ $person->team ? ' · '.$person->team->name : '' }}</p>
                        @unless ($person->is_active)<x-ui.badge class="mt-1">Deactivated</x-ui.badge>@endunless
                    </div>
                    @if ($canManage)<x-ui.button size="sm" variant="secondary" :aria-label="'Edit '.$person->name" wire:click="edit({{ $person->id }})">Edit</x-ui.button>@endif
                </li>
            @endforeach
        </ul>

        {{ $people->links() }}
    @endif

    @if ($canManage)
        <x-ui.slide-over :title="$editing ? 'Edit person' : 'Add person'" id="person-form" wire:model="formOpen">
            <form wire:submit="save" data-guard novalidate class="flex min-h-0 flex-1 flex-col">
                <div class="flex flex-1 flex-col gap-4 overflow-y-auto p-5">
                    <x-ui.error-summary :show="$showErrorSummary" :labels="\App\Livewire\Access\People::LABELS" />
                    <x-ui.input label="Name" name="name" wire:model.live.blur="name" required autocomplete="off" />
                    <x-ui.input label="Email" name="email" type="email" wire:model.live.blur="email" required autocomplete="off" hint="Used to sign in and for alerts" />
                    <x-ui.input label="Mobile" name="phone" inputmode="tel" wire:model.live.blur="phone" optional autocomplete="off" placeholder="98400 12345" />
                    <x-ui.input label="WhatsApp" name="whatsapp_phone" inputmode="tel" wire:model.live.blur="whatsapp_phone" optional autocomplete="off" hint="Leave empty if it is the same as the mobile" />
                    <x-ui.select label="Role" name="role" :options="$roles" wire:model.live="role" required />
                    <x-ui.select label="Team" name="team_id" placeholder="No team" :options="$teams" wire:model="team_id" optional />
                    <x-ui.toggle label="Gets new leads automatically" name="takes_new_leads" wire:model="takes_new_leads" hint="Switch off during leave" />
                    @if ($role === \App\Enums\RoleName::Admin->value)<p class="text-xs text-muted">Admins can always open booking documents.</p>
                    @else<x-ui.toggle label="CRM team: opens booking documents" name="booking_documents" wire:model="booking_documents" hint="Sees every booking, updates payments and downloads KYC files" />@endif

                    @if ($editing)
                        <div class="flex flex-col items-start gap-2 border-t border-line pt-4">
                            <p class="text-[13px] font-semibold">Account</p>
                            @if (! $editing->last_login_at && $editing->is_active)
                                <x-ui.button size="sm" variant="secondary" icon="mail" wire:click="sendInvite({{ $editing->id }})" loading="sendInvite" loading-text="Sending…">Send invitation again</x-ui.button>
                            @endif
                            @if ($editing->hasEnabledTwoFactorAuthentication() && ! $editing->is(auth()->user()))
                                <x-ui.button size="sm" variant="secondary" icon="shield" wire:click="resetTwoFactor({{ $editing->id }})" wire:confirm="Reset two-step sign-in for {{ $editing->name }}? They will be signed out and must set it up again.">Reset two-step sign-in</x-ui.button>
                            @endif
                            @if ($editing->is_active && ! $editing->is(auth()->user()))
                                <x-ui.button size="sm" variant="danger" icon="lock" wire:click="setActive({{ $editing->id }}, false)" wire:confirm="Deactivate {{ $editing->name }}? They will be signed out and can't sign in. Their records are kept.">Deactivate</x-ui.button>
                            @elseif (! $editing->is_active)
                                <x-ui.button size="sm" variant="secondary" icon="check" wire:click="setActive({{ $editing->id }}, true)">Activate</x-ui.button>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="flex gap-2.5 border-t border-line p-4">
                    <x-ui.button size="lg" variant="secondary" class="flex-1" x-on:click="close()">Cancel</x-ui.button>
                    <x-ui.button size="lg" type="submit" class="flex-[2]" loading="save">{{ $editing ? 'Save changes' : 'Add and send invitation' }}</x-ui.button>
                </div>
            </form>
        </x-ui.slide-over>
    @endif
</div>
