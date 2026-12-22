@use(App\Enums\{EventStatus, IntegrationKind})
@use(App\Rules\IntegrationRules)
<div class="flex flex-col gap-5" wire:poll.30s>
    <x-layout.page-header title="Integrations" description="Where leads come in by themselves">
        <x-ui.button variant="secondary" icon="download" :href="route('imports')">Import from Excel</x-ui.button>
    </x-layout.page-header>

    <ul class="grid gap-3 sm:grid-cols-2">
        @foreach ($kinds as $kind)
            @php $integration = $integrations->get($kind->value); $isOn = $integration?->is_enabled; @endphp
            <li wire:key="kind-{{ $kind->value }}" class="flex min-w-0 flex-col gap-3 rounded-card border border-line bg-surface p-4 shadow-card">
                <div class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-control bg-brand-soft text-brand-ink"><x-ui.icon :name="$kind->icon()" /></span>
                    <div class="min-w-0 flex-1"><h2 class="text-[15px] font-semibold">{{ $kind->label() }}</h2><p class="text-xs text-muted">{{ $kind->how() }}</p></div>
                    <x-ui.badge :colour="$integration?->hasProblem() ? 'danger' : ($isOn ? 'success' : 'neutral')">{{ $integration?->hasProblem() ? 'Problem' : ($isOn ? 'On' : ($integration?->connected_at ? 'Off' : 'Not connected')) }}</x-ui.badge>
                </div>
                @if ($integration?->hasProblem())<p class="text-[13px] text-danger-ink">{{ $integration->last_error }} <span class="num text-muted">({{ $integration->last_error_at?->diffForHumans() }})</span></p>@endif
                @if ($isOn)<p class="num text-xs text-muted">{{ $today[$integration->id] ?? 0 }} today · {{ $integration->last_event_at ? 'last received '.$integration->last_event_at->diffForHumans() : 'nothing received yet' }}@if ($kind === IntegrationKind::PortalEmail && $integration->last_checked_at) · checked {{ $integration->last_checked_at->diffForHumans() }}@endif</p>@endif
                <div class="mt-auto flex gap-2">
                    <x-ui.button size="sm" :variant="$isOn ? 'secondary' : 'primary'" wire:click="connect('{{ $kind->value }}')" :aria-label="($integration?->connected_at ? 'Change ' : 'Connect ').$kind->label()">{{ $integration?->connected_at ? 'Change' : 'Connect' }}</x-ui.button>
                    @if ($isOn)<x-ui.button size="sm" variant="ghost" wire:click="test('{{ $kind->value }}')" loading="test('{{ $kind->value }}')" loading-text="Testing…" :aria-label="'Test '.$kind->label()">Test</x-ui.button>@endif
                </div>
            </li>
        @endforeach
    </ul>

    <livewire:integrations.review-queue />

    <x-ui.card title="Latest arrivals">
        @if ($events->isEmpty())
            <x-ui.empty-state title="Nothing received yet">Leads show here as soon as a connected source sends one.</x-ui.empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($events as $event)
                    <li wire:key="event-{{ $event->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2.5 text-sm">
                        <div class="min-w-0 flex-1 basis-52">
                            <p class="truncate font-semibold">@if ($event->lead)<a href="{{ route('leads.show', $event->lead) }}" class="hover:underline">{{ $event->title }}</a>@else{{ $event->title ?: 'Waiting to be read' }}@endif</p>
                            <p class="num truncate text-xs text-muted">{{ $sources[$event->source_key] ?? $event->integration->kind->label() }}@if ($event->form_name) · {{ $event->form_name }}@endif · {{ $event->received_at->format('d/m/Y, g:i a') }}</p>
                        </div>
                        <x-ui.badge :colour="$event->outcome?->colour() ?? ($event->status === EventStatus::Review ? 'warning' : 'neutral')">{{ $event->outcome?->label() ?? $event->status->label() }}</x-ui.badge>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    @if ($integrations->get('website')?->is_enabled)<livewire:integrations.hosted-form />@endif
    @if ($integrations->get('meta')?->connected_at)<livewire:integrations.meta-forms />@endif
    @if ($integrations->get('portal_email')?->connected_at)<livewire:integrations.inbox />@endif
    @if ($integrations->get('whatsapp')?->connected_at)<livewire:integrations.templates />@endif
    <livewire:integrations.project-names />

    <x-ui.slide-over :title="$editing?->kind->label() ?? 'Connection'" id="integration" wire:model="open">
        @if ($editing)
            @php $fields = IntegrationRules::fields($editing->kind); $generated = IntegrationRules::GENERATED[$editing->kind->value] ?? null; @endphp
            <x-crm.sheet-form :labels="collect($fields)->mapWithKeys(fn ($field, $name) => ['values.'.$name => $field['label']])->put('connection', 'Connection')->all()" :show="$showErrorSummary" save="Save and test" busy="Testing…">
                @error('connection')<x-ui.banner type="danger">{{ $message }}</x-ui.banner>@enderror
                <x-ui.toggle label="Switched on" name="enabled" hint="Off means nothing is received or sent" wire:model="enabled" />
                @foreach ($fields as $name => $field)
                    @if ($field['options'] ?? null)
                        <x-ui.select :label="$field['label']" name="values.{{ $name }}" required :options="$field['options']" wire:model="values.{{ $name }}" />
                    @else
                        <x-ui.input :label="$field['label']" name="values.{{ $name }}" :required="! ($field['optional'] ?? false)" :optional="$field['optional'] ?? false" :type="$field['secret'] ? 'password' : 'text'" autocomplete="{{ $field['secret'] ? 'new-password' : 'off' }}" :hint="$field['hint'] ?: null"
                            :placeholder="$field['secret'] && $editing->credential($name) !== '' ? 'Saved. Type a new one to replace it' : ''" wire:model="values.{{ $name }}" />
                    @endif
                @endforeach
                @if ($editing->kind === IntegrationKind::Website)
                    <x-ui.copy label="Form address" :value="route('api.leads')" />
                    <p class="text-xs text-muted">No web developer? Save, close this and copy the ready-made form further down the page. The address and secret are only for a website that sends its own forms; docs/integrations.md explains how.</p>
                @elseif (in_array($editing->kind, [IntegrationKind::Meta, IntegrationKind::WhatsApp], true))
                    <x-ui.copy label="Callback URL" :value="route('webhooks.receive', $editing->kind->value)" :hint="$editing->kind === IntegrationKind::Meta ? 'Meta app › Webhooks › Page › leadgen' : 'Meta app › WhatsApp › Configuration › messages'" />
                @endif
                @if ($generated && $editing->credential($generated) !== '')
                    <x-ui.copy :label="$generated === 'secret' ? 'Secret' : 'Verify token'" :value="$editing->credential($generated)" />
                    <x-ui.button size="sm" variant="ghost" class="self-start" wire:click="renewSecret" wire:confirm="Make a new one? The old one stops working at once.">Make a new one</x-ui.button>
                @elseif ($generated)
                    <p class="text-xs text-muted">Save first. The {{ $generated === 'secret' ? 'secret for your website' : 'verify token for Meta' }} is made then, and shown here to copy.</p>
                @endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>
