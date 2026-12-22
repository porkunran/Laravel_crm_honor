<?php

namespace App\Livewire\Integrations;

use App\Actions\Integrations\SaveIntegration;
use App\Actions\Integrations\TestConnection;
use App\Enums\EventStatus;
use App\Enums\IntegrationKind;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\InboundEvent;
use App\Models\Integration;
use App\Models\LeadSource;
use App\Rules\IntegrationRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Where leads come in by themselves: how each source is doing, its keys, and the latest arrivals. */
#[Title('Integrations')]
#[On('integrations-changed')]
class Index extends Component
{
    use WithActor, WithFormFeedback;

    public bool $open = false;

    #[Locked]
    public ?string $kind = null;

    public bool $enabled = false;

    /** @var array<string, string> what is typed; a stored secret is never sent to the page */
    public array $values = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Integration::class);
    }

    public function connect(string $kind): void
    {
        $integration = $this->integration($kind);

        $this->kind = $integration->kind->value;
        $this->enabled = $integration->is_enabled || $integration->connected_at === null;
        $this->values = collect(IntegrationRules::fields($integration->kind))->map(fn (array $field, string $name) => $field['secret'] ? '' : $integration->setting($name, $field['default'] ?? ''))->all();
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function save(SaveIntegration $action, TestConnection $test): void
    {
        $integration = $this->integration((string) $this->kind);

        $integration = $this->submit(function () use ($action, $integration) {
            $this->validate(['enabled' => ['boolean']] + IntegrationRules::rules($integration, $this->enabled), IntegrationRules::messages($integration->kind));

            return $action->handle($integration->kind, $this->values, $this->enabled, $this->actor());
        });

        $this->values = array_replace($this->values, array_map(fn () => '', array_filter(IntegrationRules::fields($integration->kind), fn (array $field) => $field['secret'])));

        if (! $this->enabled) {
            $this->open = false;
            $this->notify("{$integration->kind->label()} switched off");

            return;
        }

        // The keys are saved either way. When they don't work, the sheet stays open with the reason.
        $result = $this->submit(fn () => $test->handle($integration));
        $this->notify($result);
        $this->dispatch('integrations-changed');
    }

    public function test(string $kind, TestConnection $test): void
    {
        $integration = $this->integration($kind);
        $result = '';
        $works = $this->attempt(function () use ($test, $integration, &$result) {
            $result = $test->handle($integration);
        }, 'The connection works');

        if ($works) {
            $this->dispatch('integrations-changed');
        }
    }

    public function renewSecret(SaveIntegration $action): void
    {
        $action->renewSecret($this->integration((string) $this->kind), $this->actor());
        $this->notify('New secret made. Copy it to the other side now; the old one no longer works.', 'warning');
    }

    public function render(): View
    {
        $integrations = Integration::query()->get()->keyBy(fn (Integration $integration) => $integration->kind->value);
        $today = InboundEvent::query()->toBase()->where('received_at', '>=', today())->where('status', EventStatus::Processed)->whereNotNull('lead_id')
            ->selectRaw('integration_id, count(*) as total')->groupBy('integration_id')->pluck('total', 'integration_id');

        return view('livewire.integrations.index', [
            'kinds' => IntegrationKind::cases(),
            'integrations' => $integrations,
            'today' => $today,
            'editing' => $this->open && $this->kind ? $integrations->get($this->kind) : null,
            'events' => InboundEvent::query()->with(['integration', 'lead'])->where('status', '!=', EventStatus::Ignored)->latest('received_at')->latest('id')->limit(10)->get(),
            'sources' => LeadSource::withTrashed()->pluck('name', 'system_key')->all(),
        ]);
    }

    private function integration(string $kind): Integration
    {
        $integration = Integration::of(IntegrationKind::tryFrom($kind) ?? abort(404));
        $this->authorize('update', $integration);

        return $integration;
    }
}
