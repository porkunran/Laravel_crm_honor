<?php

namespace App\Livewire\Integrations;

use App\Actions\WhatsApp\SaveWhatsAppTemplate;
use App\Actions\WhatsApp\SyncWhatsAppTemplates;
use App\Enums\IntegrationKind;
use App\Enums\TemplatePurpose;
use App\Integrations\Exceptions\MetaError;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Integration;
use App\Models\WhatsAppTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** What each approved WhatsApp template is used for, and what fills its blanks. */
#[On('integrations-changed')]
class Templates extends Component
{
    use WithActor, WithFormFeedback;

    public bool $open = false;

    #[Locked]
    public ?int $templateId = null;

    public string $purpose = '';

    /** @var list<string> */
    public array $variables = [];

    public function mount(): void
    {
        $this->authorize('viewAny', WhatsAppTemplate::class);
    }

    public function refresh(SyncWhatsAppTemplates $action): void
    {
        $integration = Integration::of(IntegrationKind::WhatsApp);
        $this->authorize('update', $integration);

        $this->attempt(function () use ($action, $integration) {
            try {
                $action->handle($integration);
            } catch (MetaError $exception) {
                throw ValidationException::withMessages(['connection' => $exception->getMessage()]);
            }
        }, 'Templates are up to date');
    }

    public function edit(int $id): void
    {
        $template = $this->template($id);
        $this->templateId = $template->id;
        $this->purpose = $template->purpose->value ?? '';
        $this->variables = array_pad($template->variables ?? [], $template->blanks(), '');
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function save(SaveWhatsAppTemplate $action): void
    {
        $template = $this->template((int) $this->templateId);

        $this->submit(function () use ($action, $template) {
            $purpose = TemplatePurpose::tryFrom($this->purpose);
            $this->validate([
                'purpose' => ['nullable', Rule::enum(TemplatePurpose::class)],
                'variables' => ['array', 'size:'.$template->blanks()],
                'variables.*' => $purpose ? ['required', Rule::in(array_keys($purpose->variables()))] : ['nullable'],
            ], ['purpose.*' => 'Choose what it is used for', 'variables.*' => 'Choose what goes here']);
            $action->handle($template, $purpose, $this->variables, $this->actor());
        });

        $this->open = false;
        $this->notify('Template saved');
    }

    public function render(): View
    {
        return view('livewire.integrations.templates', [
            'templates' => WhatsAppTemplate::query()->orderByRaw('purpose is null')->orderBy('name')->get(),
            'template' => $this->open && $this->templateId ? $this->template($this->templateId) : null,
            'purposes' => collect(TemplatePurpose::cases())->mapWithKeys(fn (TemplatePurpose $purpose) => [$purpose->value => $purpose->label()])->all(),
            'choices' => TemplatePurpose::tryFrom($this->purpose)?->variables() ?? [],
        ]);
    }

    private function template(int $id): WhatsAppTemplate
    {
        $template = WhatsAppTemplate::findOrFail($id);
        $this->authorize('update', $template);

        return $template;
    }
}
