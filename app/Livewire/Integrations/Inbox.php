<?php

namespace App\Livewire\Integrations;

use App\Actions\Integrations\SaveSenderRule;
use App\Enums\IntegrationKind;
use App\Integrations\Adapters\PortalEmail;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Integration;
use App\Models\LeadSource;
use App\Rules\IntegrationRules;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Whose emails are read as portal leads. Everything else in the mailbox is ignored. */
class Inbox extends Component
{
    use WithActor, WithFormFeedback;

    public string $pattern = '';

    public string $portal = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Integration::class);
    }

    public function add(SaveSenderRule $action): void
    {
        $integration = $this->integration();

        $this->submit(function () use ($action, $integration) {
            $this->validate(IntegrationRules::sender(), IntegrationRules::senderMessages());
            $action->handle($integration, $this->pattern, $this->portal, $this->actor());
        });

        $this->reset('pattern', 'portal');
        $this->notify('Sender added');
    }

    public function remove(string $pattern, SaveSenderRule $action): void
    {
        $action->remove($this->integration(), $pattern, $this->actor());
        $this->notify('Sender removed');
    }

    public function render(): View
    {
        return view('livewire.integrations.inbox', [
            'senders' => PortalEmail::extraSenders(Integration::of(IntegrationKind::PortalEmail)),
            'portals' => LeadSource::withTrashed()->whereIn('system_key', array_keys(PortalEmail::PARSERS))->orderBy('sort_order')->pluck('name', 'system_key')->all(),
        ]);
    }

    private function integration(): Integration
    {
        $integration = Integration::of(IntegrationKind::PortalEmail);
        $this->authorize('update', $integration);

        return $integration;
    }
}
