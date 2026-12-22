<?php

namespace App\Livewire\Settings;

use App\Actions\CustomFields\MoveCustomField;
use App\Actions\CustomFields\SaveCustomField;
use App\Actions\CustomFields\SetCustomFieldActive;
use App\Enums\CustomFieldEntity;
use App\Enums\CustomFieldType;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldOption;
use App\Rules\CustomFieldRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Extra details to ask for on leads and customers. */
#[Title('Custom fields')]
class CustomFields extends Component
{
    use WithFormFeedback;

    public const LABELS = ['label' => 'Name', 'type' => 'Kind of answer', 'options' => 'Choices'];

    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public string $entity = 'lead';

    public string $label = '';

    public string $type = 'text';

    /** @var list<array{id: int|null, label: string}> */
    public array $options = [];

    public function mount(): void
    {
        $this->authorize('viewAny', CustomFieldDefinition::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['label', 'type'], true)) {
            $this->validateOnly($property, $this->formRules(), CustomFieldRules::definitionMessages());
        }

        if ($property === 'type') {
            $this->options = $this->type === CustomFieldType::Choice->value ? array_fill(0, 2, ['id' => null, 'label' => '']) : [];
            $this->resetValidation('options');
        }
    }

    public function create(string $entity): void
    {
        $this->authorize('create', CustomFieldDefinition::class);
        abort_unless(CustomFieldEntity::tryFrom($entity) !== null, 404);

        $this->reset('editingId', 'label', 'type', 'options');
        $this->entity = $entity;
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $definition = $this->definition($id);

        $this->editingId = $definition->id;
        $this->entity = $definition->entity->value;
        $this->label = $definition->label;
        $this->type = $definition->type->value;
        $this->options = array_values($definition->options->where('is_active', true)->map(fn (CustomFieldOption $option) => ['id' => $option->id, 'label' => $option->label])->all());
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function addOption(): void
    {
        if (count($this->options) < 50) {
            $this->options[] = ['id' => null, 'label' => ''];
        }
    }

    public function removeOption(int $index): void
    {
        unset($this->options[$index]);
        $this->options = array_values($this->options);
        $this->resetValidation();
    }

    public function save(SaveCustomField $action): void
    {
        $definition = $this->editing();
        $definition ? $this->authorize('update', $definition) : $this->authorize('create', CustomFieldDefinition::class);

        $this->submit(fn () => $action->handle($definition, $this->validate($this->formRules(), CustomFieldRules::definitionMessages())));

        $this->formOpen = false;
        $this->notify('Field saved');
    }

    public function move(int $id, int $direction, MoveCustomField $action): void
    {
        $action->handle($this->definition($id), $direction);
    }

    public function setActive(int $id, bool $active, SetCustomFieldActive $action): void
    {
        $definition = $this->definition($id);
        $this->attempt(fn () => $action->handle($definition, $active), $active ? "{$definition->label} is shown again, with its old answers" : "{$definition->label} is hidden. Its answers are kept.");
    }

    public function render(): View
    {
        $this->authorize('viewAny', CustomFieldDefinition::class);

        return view('livewire.settings.custom-fields', [
            'groups' => CustomFieldDefinition::query()->with('options')->orderBy('sort_order')->orderBy('id')->get()->groupBy(fn (CustomFieldDefinition $definition) => $definition->entity->value),
            'editing' => $this->editing(),
        ]);
    }

    /** @return array<string, list<mixed>> */
    private function formRules(): array
    {
        return CustomFieldRules::definition($this->entity, $this->editing()->type->value ?? $this->type, $this->editing());
    }

    private function definition(int $id): CustomFieldDefinition
    {
        $definition = CustomFieldDefinition::with('options')->findOrFail($id);
        $this->authorize('update', $definition);

        return $definition;
    }

    private function editing(): ?CustomFieldDefinition
    {
        return $this->editingId ? CustomFieldDefinition::findOrFail($this->editingId) : null;
    }
}
