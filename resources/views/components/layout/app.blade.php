@props(['title' => null])
@php
    use App\Models\{AuditEntry, Booking, ChannelPartner, Customer, CustomFieldDefinition, Import, Integration, Lead, LeadSource, MasterDataOption, Project, ProjectMatch, Setting, SiteVisit, Team, User};

    // Only screens that exist are listed; later milestones add theirs here.
    $user = auth()->user();
    $settings = $user->can('viewAny', Setting::class);
    $items = array_filter([
        ['Home', 'home', 'home', 'home', true],
        ['Leads', 'leads.index', 'list', 'leads.*', $user->can('viewAny', Lead::class)],
        ['Follow-ups', 'follow-ups', 'calendar', 'follow-ups', true],
        ['Matches', 'matches', 'star', 'matches', $user->can('viewAny', ProjectMatch::class)],
        ['Reports', 'reports', 'chart', 'reports*', $user->can('viewAny', Lead::class)],
        ['Customers', 'customers.index', 'inbox', 'customers.*', $user->can('viewAny', Customer::class)],
        ['Pipeline', 'pipeline', 'board', 'pipeline', $user->can('viewAny', Lead::class)],
        ['Site visits', 'visits', 'flag', 'visits', $user->can('viewAny', SiteVisit::class)],
        ['Projects', 'projects', 'building', 'projects*', $user->can('viewAny', Project::class)],
        ['Bookings', 'bookings.index', 'rupee', 'bookings.*', $user->can('viewAny', Booking::class)],
        ['Brokers', 'partners', 'briefcase', 'partners', $user->can('viewAny', ChannelPartner::class)],
        ['Import', 'imports', 'download', 'imports*', $user->can('viewAny', Import::class)],
        ['People', 'people', 'users', 'people', $user->can('viewAny', User::class)],
        ['Teams', 'teams', 'team', 'teams', $user->can('viewAny', Team::class)],
        ['Lists', 'settings.lists', 'palette', 'settings.lists', $user->can('viewAny', MasterDataOption::class)],
        ['Lead sources', 'settings.sources', 'megaphone', 'settings.sources', $user->can('create', LeadSource::class)],
        ['Custom fields', 'settings.fields', 'edit', 'settings.fields', $user->can('viewAny', CustomFieldDefinition::class)],
        ['Locations', 'settings.locations', 'map-pin', 'settings.locations', $user->can('viewAny', MasterDataOption::class)],
        ['Integrations', 'settings.integrations', 'mail', 'settings.integrations', $user->can('viewAny', Integration::class)],
        ['Settings', 'settings.general', 'settings', 'settings.general', $settings],
        ['Audit log', 'settings.audit', 'history', 'settings.audit', $user->can('viewAny', AuditEntry::class)],
    ], fn (array $item) => $item[4]);
    $phone = array_slice($items, 0, 5);
    $overflow = array_slice($items, count($phone));
    $link = 'flex min-h-control items-center gap-3 rounded-control px-3 text-sm text-ink hover:bg-sunken aria-[current=page]:bg-brand-soft aria-[current=page]:font-semibold aria-[current=page]:text-brand-ink';
@endphp
<x-layout.base :$title>
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:left-3 focus:top-3 focus:z-50 focus:rounded-control focus:bg-surface focus:px-4 focus:py-3 focus:font-semibold">Skip to content</a>

    {{-- Sheets that open WhatsApp send the link here. --}}
    <div class="flex min-h-dvh" x-data x-on:open-link.window="window.open($event.detail.url, '_blank', 'noopener') || (window.location.href = $event.detail.url)">
        {{-- Sidebar: icons only on tablets, labels from 1024px --}}
        <aside class="sticky top-0 hidden h-dvh w-[4.5rem] shrink-0 flex-col gap-1 overflow-y-auto border-r border-line bg-surface p-3 sm:flex lg:w-60">
            <a href="{{ route('home') }}" class="mb-4 flex min-h-control items-center gap-2.5 px-1.5 font-bold">
                <span class="flex size-8 shrink-0 items-center justify-center rounded-[9px] bg-brand font-bold text-on-brand">H</span>
                <span class="sr-only lg:not-sr-only lg:text-[15px]">{{ app(\App\Domain\Support\Settings::class)->string('company.name') }}</span>
            </a>
            <nav aria-label="Main" class="flex flex-col gap-1">
                @foreach ($items as [$label, $route, $icon, $active])
                    <a href="{{ route($route) }}" @if (request()->routeIs($active)) aria-current="page" @endif title="{{ $label }}" class="{{ $link }} justify-center lg:justify-start"><x-ui.icon :name="$icon" /><span class="sr-only lg:not-sr-only">{{ $label }}</span></a>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <x-ui.connection-banners />
            <header class="flex items-center gap-1 px-4 pt-4 sm:gap-3 sm:px-7">
                <a href="{{ route('home') }}" aria-label="Home" class="mr-auto flex size-control items-center sm:hidden"><span class="flex size-8 items-center justify-center rounded-[9px] bg-brand font-bold text-on-brand">H</span></a>
                <livewire:search.global-search />
                <x-ui.button icon="plus" :href="route('leads.create')" class="ml-auto max-sm:hidden">Add lead</x-ui.button>
                <livewire:notifications.bell />
                <div x-data="{ open: false }" class="relative" x-on:click.outside="open = false" x-on:keydown.escape="open = false; $refs.trigger.focus()">
                    <button type="button" x-ref="trigger" x-on:click="open = ! open" x-bind:aria-expanded="open" class="flex min-h-control items-center gap-2 rounded-control pl-1 pr-2 hover:bg-sunken">
                        <x-ui.avatar :name="$user->name" class="size-9" />
                        <span class="text-sm font-semibold max-lg:sr-only">{{ $user->name }}</span>
                        <x-ui.icon name="chevron-down" class="size-4 text-muted" />
                    </button>
                    <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 z-30 mt-1 w-60 rounded-control border border-line bg-surface p-1.5 shadow-pop">
                        <p class="truncate px-3 py-2 text-xs text-muted">{{ $user->email }}<br>{{ $user->roleName()?->label() }}</p>
                        <a href="{{ route('security') }}" class="{{ $link }}"><x-ui.icon name="shield" />Security and theme</a>
                        @can(\App\Enums\PermissionName::ViewStyleguide->value)<a href="{{ route('styleguide') }}" class="{{ $link }}"><x-ui.icon name="palette" />Styleguide</a>@endcan
                        <form method="post" action="{{ route('logout') }}">@csrf<button type="submit" class="{{ $link }} w-full"><x-ui.icon name="logout" />Sign out</button></form>
                    </div>
                </div>
            </header>
            <main id="main" tabindex="-1" @class(['mx-auto flex w-full flex-1 flex-col gap-5 px-4 pb-28 pt-3 outline-none sm:px-7 sm:pb-10', 'max-w-6xl' => ! request()->routeIs('pipeline')])>
                {{ $slot }}
            </main>
        </div>
    </div>

    {{-- New matches pop up on any screen but the one that lists them. --}}
    @unless (request()->routeIs('matches'))<livewire:matches.popup />@endunless

    {{-- Bottom navigation on phones --}}
    <nav aria-label="Main" class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface pb-[env(safe-area-inset-bottom)] sm:hidden" x-data="{ more: false }" x-on:click.outside="more = false" x-on:keydown.escape="more = false">
        @if ($overflow)
            <div x-show="more" x-cloak x-transition.opacity id="more-menu" class="absolute bottom-full right-2 mb-2 max-h-[70dvh] w-60 overflow-y-auto rounded-control border border-line bg-surface p-1.5 shadow-pop">
                @foreach ($overflow as [$label, $route, $icon, $active])
                    <a href="{{ route($route) }}" @if (request()->routeIs($active)) aria-current="page" @endif class="{{ $link }}"><x-ui.icon :name="$icon" />{{ $label }}</a>
                @endforeach
            </div>
        @endif
        <div class="grid h-16 auto-cols-fr grid-flow-col text-[11px]">
            @foreach ($phone as [$label, $route, $icon, $active])
                <a href="{{ route($route) }}" @if (request()->routeIs($active)) aria-current="page" @endif class="flex flex-col items-center justify-center gap-1 text-muted aria-[current=page]:font-semibold aria-[current=page]:text-brand-ink"><x-ui.icon :name="$icon" />{{ $label }}</a>
            @endforeach
            @if ($overflow)
                <button type="button" x-on:click="more = ! more" x-bind:aria-expanded="more" aria-controls="more-menu" class="flex flex-col items-center justify-center gap-1 text-muted"><x-ui.icon name="more" />More</button>
            @endif
        </div>
    </nav>
</x-layout.base>
