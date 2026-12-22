<?php

namespace App\Livewire\Leads;

use App\Actions\Activities\LogWhatsAppOpened;
use App\Actions\Activities\SendLeadEmail;
use App\Domain\Support\Settings;
use App\Livewire\Concerns\WithLeadSheet;
use App\Models\Lead;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** WhatsApp and email with a message ready to edit. */
class MessageSheet extends Component
{
    use WithLeadSheet;

    public const LABELS = ['subject' => 'Subject', 'message' => 'Message'];

    #[Locked]
    public string $channel = 'whatsapp';

    public string $subject = '';

    public string $message = '';

    #[On('open-message')]
    public function show(Settings $settings, int $lead, string $channel): void
    {
        $record = $this->openFor($lead);

        $this->channel = $channel === 'email' ? 'email' : 'whatsapp';
        $this->subject = $record->project ? "About {$record->project->name}" : 'Your home enquiry';
        $this->message = $this->draft($record, $settings->string('company.name'));
    }

    public function save(LogWhatsAppOpened $whatsApp, SendLeadEmail $email): void
    {
        $lead = $this->lead();

        $link = $this->submit(function () use ($lead, $whatsApp, $email) {
            $this->validate([
                'message' => ['required', 'string', 'max:2000'],
                'subject' => $this->channel === 'email' ? ['required', 'string', 'max:150'] : ['nullable'],
            ], ['message.required' => 'Write a message', 'message.max' => 'Shorten the message to 2,000 characters', 'subject.*' => 'Enter a subject of up to 150 characters']);

            if ($this->channel === 'email') {
                $email->handle($lead, $this->subject, $this->message, $this->actor());

                return null;
            }

            return $whatsApp->handle($lead, $this->message, $this->actor());
        });

        if ($link) {
            $this->dispatch('open-link', url: $link);
        }

        $this->saved($link ? 'WhatsApp opened. Press Send there.' : 'Email on its way');
    }

    public function render(): View
    {
        return view('livewire.leads.message-sheet', ['lead' => $this->open ? $this->lead() : null]);
    }

    private function draft(Lead $lead, string $company): string
    {
        $about = $lead->project ? " in {$lead->project->name}" : '';

        return "Hello {$lead->customer->name},\n\nThank you for your interest{$about}. This is {$this->actor()->name} from {$company}. When is a good time to talk?";
    }
}
