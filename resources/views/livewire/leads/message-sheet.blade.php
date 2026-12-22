<div>
    <x-ui.slide-over :title="$channel === 'email' ? 'Send an email' : 'Send a WhatsApp message'" id="message" wire:model="open">
        @if ($lead)
            <x-crm.sheet-form :labels="\App\Livewire\Leads\MessageSheet::LABELS" :show="$showErrorSummary" :save="$channel === 'email' ? 'Send email' : ($via === 'crm' ? 'Send WhatsApp' : 'Open WhatsApp')" busy="Sending…">
                @if ($channel === 'email')
                    @if ($lead->customer->email)
                        <p class="text-sm text-muted">To {{ $lead->customer->email }}</p>
                    @else
                        <x-ui.banner type="warning">No email for this customer yet. Add it in their details first.</x-ui.banner>
                    @endif
                    <x-ui.input label="Subject" name="subject" required wire:model="subject" autocomplete="off" />
                @endif
                @if ($via === 'crm' && $errors->has('message') && ($template_id || ! $windowOpen))<x-ui.banner type="danger">{{ $errors->first('message') }}</x-ui.banner>@endif
                @if ($canSend)
                    <x-ui.segments label="Send from" name="via" :options="['crm' => 'Send from the CRM', 'app' => 'Open WhatsApp']" wire:model.live="via" />
                    @if ($via === 'crm')
                        @if (! $windowOpen && ! $templates)
                            <x-ui.banner type="warning">It is more than 24 hours since they wrote, and no template is ready. Use "Open WhatsApp", or ask an admin to set up a template.</x-ui.banner>
                        @else
                            <x-ui.select label="Template" name="template_id" :placeholder="$windowOpen ? 'No template: write freely' : null" :options="$templates" wire:model.live="template_id" :hint="$windowOpen ? 'They wrote in the last 24 hours, so you can write freely.' : 'WhatsApp only allows a template until they write to us.'" />
                        @endif
                        @if ($preview !== null)<p class="whitespace-pre-line rounded-control bg-sunken p-3 text-sm" aria-label="Preview">{{ $preview }}</p>@endif
                        @if ($template_id && ! $hasAgreed)
                            <x-ui.toggle label="They agreed to WhatsApp messages" name="agreed" hint="Ask first. This is kept as a record with your name." wire:model="agreed" />
                            @error('agreed')<p class="text-xs text-danger-ink">{{ $message }}</p>@enderror
                        @endif
                    @endif
                @endif
                @if ($channel === 'email' || $via === 'app' || ($windowOpen && ! $template_id))<x-ui.textarea label="Message" name="message" required rows="8" :max="2000" wire:model="message" />@endif
                @if ($channel === 'whatsapp' && $via === 'app')<p class="text-xs text-muted">WhatsApp opens with this text ready. Press Send there. The timeline records that it was opened.</p>@endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>
