<?php

namespace App\Livewire\Integrations;

use App\Actions\Integrations\RefreshLeadForms;
use App\Actions\Integrations\SaveLeadForm;
use App\Actions\Integrations\SendTestLead;
use App\Enums\IntegrationKind;
use App\Integrations\Adapters\MetaLeadAds;
use App\Integrations\Exceptions\MetaError;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Integration;
use App\Models\LeadForm;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The lead forms of the Facebook page: which project each is for, and which field each answer fills. */
#[On('integrations-changed')]
class MetaForms extends Component
{
    use WithActor, WithFormFeedback;

    public const PART_OF_NAME = 'part_of_name';

    public bool $open = false;

    #[Locked]
    public ?int $formId = null;

    public ?int $project_id = null;

    public bool $is_active = true;

    /** @var list<string> the field of each question, in the order of the questions */
    public array $fields = [];

    public function mount(): void
    {
        $this->authorize('viewAny', LeadForm::class);
    }

    public function refresh(RefreshLeadForms $action): void
    {
        $integration = Integration::of(IntegrationKind::Meta);
        $this->authorize('update', $integration);

        $this->attempt(function () use ($action, $integration) {
            try {
                $action->handle($integration);
            } catch (MetaError $exception) {
                throw ValidationException::withMessages(['connection' => $exception->getMessage()]);
            }
        }, 'Forms are up to date');
    }

    public function edit(int $id): void
    {
        $form = $this->form($id);
        $this->formId = $form->id;
        $this->project_id = $form->project_id;
        $this->is_active = $form->is_active;
        $this->fields = array_map(fn (array $question) => $form->field_map[$question['key']] ?? (in_array($question['key'], ['first_name', 'last_name'], true) ? self::PART_OF_NAME : MetaLeadAds::guess($question['key'], $question['label'])), $form->questions ?? []);
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function save(SaveLeadForm $action): void
    {
        $form = $this->form((int) $this->formId);

        $this->submit(function () use ($action, $form) {
            $this->validate([
                'project_id' => ['nullable', Rule::exists('projects', 'id')->whereNull('deleted_at')],
                'is_active' => ['boolean'],
                'fields' => ['array', 'size:'.count($form->questions ?? [])],
                'fields.*' => [Rule::in(array_keys($this->choices()))],
            ], ['project_id.*' => 'Choose a project from the list', 'fields.*' => 'Choose what this answer fills']);

            $chosen = array_count_values($this->fields);

            foreach ($this->fields as $index => $field) {
                if (! in_array($field, ['message', self::PART_OF_NAME], true) && $chosen[$field] > 1) {
                    throw ValidationException::withMessages(["fields.{$index}" => 'Two questions fill the same field. Put one of them in the message.']);
                }
            }

            $action->handle($form, ['project_id' => $this->project_id ?: null, 'is_active' => $this->is_active, 'field_map' => array_combine(array_column($form->questions ?? [], 'key'), $this->fields)], $this->actor());
        });

        $this->open = false;
        $this->notify('Form saved. It counts from the next lead on.');
    }

    public function sendTest(int $id, SendTestLead $action): void
    {
        $form = $this->form($id);
        $this->attempt(fn () => $action->handle($form), 'Test lead asked for. It shows under Latest arrivals within a minute.');
    }

    public function render(): View
    {
        return view('livewire.integrations.meta-forms', [
            'forms' => LeadForm::query()->with('project')->withCount(['events as month_count' => fn ($query) => $query->whereNotNull('lead_id')->where('received_at', '>=', now()->startOfMonth())])->orderByDesc('is_active')->orderBy('name')->get(),
            'form' => $this->open && $this->formId ? $this->form($this->formId) : null,
            'projects' => Project::query()->takingEnquiries()->orderBy('name')->pluck('name', 'id')->all(),
            'choices' => $this->choices(),
        ]);
    }

    /** @return array<string, string> */
    private function choices(): array
    {
        return MetaLeadAds::FIELDS + [self::PART_OF_NAME => 'First or last name'];
    }

    private function form(int $id): LeadForm
    {
        $form = LeadForm::findOrFail($id);
        $this->authorize('update', $form);

        return $form;
    }
}
