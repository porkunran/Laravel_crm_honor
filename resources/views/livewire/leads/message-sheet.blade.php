<div x-data x-on:open-link.window="window.open($event.detail.url, '_blank', 'noopener') || (window.location.href = $event.detail.url)">
    <x-ui.slide-over :title="$channel === 'email' ? 'Send an email' : 'Send a WhatsApp message'" id="message" wire:model="open">
        @if ($lead)
            <x-crm.sheet-form :labels="\App\Livewire\Leads\MessageSheet::LABELS" :show="$showErrorSummary" :save="$channel === 'email' ? 'Send email' : 'Open WhatsApp'" busy="Sending…">
                @if ($channel === 'email')
                    @if ($lead->customer->email)
                        <p class="text-sm text-muted">To {{ $lead->customer->email }}</p>
                    @else
                        <x-ui.banner type="warning">No email for this customer yet. Add it in their details first.</x-ui.banner>
                    @endif
                    <x-ui.input label="Subject" name="subject" required wire:model="subject" autocomplete="off" />
                @endif
                <x-ui.textarea label="Message" name="message" required rows="8" :max="2000" wire:model="message" />
                @if ($channel === 'whatsapp')<p class="text-xs text-muted">WhatsApp opens with this text ready. Press Send there. The timeline records that it was opened.</p>@endif
            </x-crm.sheet-form>
        @endif
    </x-ui.slide-over>
</div>
