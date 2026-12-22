<?php

namespace App\Livewire\Leads;

use App\Actions\Activities\LogWhatsAppOpened;
use App\Actions\Activities\SendLeadEmail;
use App\Actions\WhatsApp\SendWhatsAppMessage;
use App\Domain\Support\Settings;
use App\Domain\WhatsApp\TemplateText;
use App\Enums\IntegrationKind;
use App\Enums\TemplatePurpose;
use App\Livewire\Concerns\WithLeadSheet;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\WhatsAppTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** WhatsApp and email with a message ready to edit. */
class MessageSheet extends Component
{
    use WithLeadSheet;

    public const LABELS = ['subject' => 'Subject', 'template_id' => 'Template', 'message' => 'Message', 'agreed' => 'Agreement'];

    #[Locked]
    public string $channel = 'whatsapp';

    /** Sent by the CRM through the business number, or by opening WhatsApp on this device. */
    public string $via = 'app';

    /** Empty means free text, which WhatsApp allows for 24 hours after the customer wrote. */
    public ?int $template_id = null;

    public bool $agreed = false;

    public string $subject = '';

    public string $message = '';

    #[On('open-message')]
    public function show(Settings $settings, int $lead, string $channel): void
    {
        $record = $this->openFor($lead);

        $this->channel = $channel === 'email' ? 'email' : 'whatsapp';
        $this->via = $this->channel === 'whatsapp' && $this->canSendFromCrm() ? 'crm' : 'app';
        $this->reset('agreed', 'template_id');
        $this->template_id = $record->customer->whatsAppWindowOpen() ? null : array_key_first($this->templates());
        $this->subject = $record->project ? "About {$record->project->name}" : 'Your home enquiry';
        $this->message = $this->draft($record, $settings->string('company.name'));
    }

    public function save(LogWhatsAppOpened $whatsApp, SendLeadEmail $email, SendWhatsAppMessage $send): void
    {
        $lead = $this->lead();

        if ($this->channel === 'whatsapp' && $this->via === 'crm') {
            $this->submit(function () use ($lead, $send) {
                $this->validate([
                    'template_id' => ['nullable', Rule::in(array_keys($this->templates()))],
                    'message' => $this->template_id ? ['nullable'] : ['required', 'string', 'max:2000'],
                    'agreed' => ['boolean'],
                ], ['template_id.*' => 'Choose a template', 'message.required' => 'Write a message', 'message.max' => 'Shorten the message to 2,000 characters']);

                return $send->handle($lead, $this->template_id ? WhatsAppTemplate::findOrFail($this->template_id) : null, $this->message, $this->actor(), $this->agreed);
            });

            $this->saved('WhatsApp message sent');

            return;
        }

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

    public function render(TemplateText $templateText): View
    {
        $lead = $this->open ? $this->lead() : null;
        $isCrm = $lead && $this->channel === 'whatsapp' && $this->canSendFromCrm();
        $template = $isCrm && $this->template_id ? WhatsAppTemplate::find($this->template_id) : null;

        return view('livewire.leads.message-sheet', [
            'lead' => $lead,
            'canSend' => $isCrm,
            'windowOpen' => $isCrm && $lead->customer->whatsAppWindowOpen(),
            'hasAgreed' => $isCrm && $lead->customer->agreedToWhatsApp(),
            'templates' => $isCrm ? $this->templates() : [],
            'preview' => $lead && $template ? TemplateText::render($template, TemplateText::values($template, $templateText->forLead($lead, $this->actor()))) : null,
        ]);
    }

    private function canSendFromCrm(): bool
    {
        return Integration::enabled(IntegrationKind::WhatsApp) !== null;
    }

    /** @return array<int, string> */
    private function templates(): array
    {
        return WhatsAppTemplate::query()->where('purpose', TemplatePurpose::Outreach)->orderBy('name')->get()
            ->filter(fn (WhatsAppTemplate $template) => $template->isReady())->mapWithKeys(fn (WhatsAppTemplate $template) => [$template->id => $template->label()])->all();
    }

    private function draft(Lead $lead, string $company): string
    {
        $about = $lead->project ? " in {$lead->project->name}" : '';

        return "Hello {$lead->customer->name},\n\nThank you for your interest{$about}. This is {$this->actor()->name} from {$company}. When is a good time to talk?";
    }
}
