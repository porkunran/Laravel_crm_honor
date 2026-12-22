<?php

namespace App\Livewire\CustomFields;

use App\Actions\CustomFields\SaveCustomFieldValues;
use App\Enums\CustomFieldEntity;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Customer;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Queries\CustomFieldAnswers;
use App\Rules\CustomFieldRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Fills in the custom fields of one lead or customer. */
class Sheet extends Component
{
    use WithActor, WithFormFeedback;

    public bool $open = false;

    #[Locked]
    public string $entity = 'lead';

    #[Locked]
    public ?int $recordId = null;

    /** @var array<string, string|null> by the field's form name */
    public array $values = [];

    #[On('open-custom-fields')]
    public function show(string $entity, int $id, CustomFieldAnswers $answers): void
    {
        abort_unless(CustomFieldEntity::tryFrom($entity) !== null, 404);
        $this->entity = $entity;
        $this->recordId = $id;
        $this->values = $answers->inputs($this->record());
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function updated(string $property): void
    {
        if (str_starts_with($property, 'values.')) {
            $fields = $this->fields();
            $rules = $this->valueRules($fields);
            abort_unless(isset($rules[$property]), 404);
            $this->validateOnly($property, $rules, CustomFieldRules::valueMessages($fields));
        }
    }

    public function save(SaveCustomFieldValues $action): void
    {
        $record = $this->record();
        $fields = $this->fields();

        $this->submit(fn () => $action->handle($record, $this->validate($this->valueRules($fields), CustomFieldRules::valueMessages($fields))['values'] ?? [], $this->actor()));

        $this->open = false;
        $this->notify('Details saved');
        $this->dispatch('lead-updated');
    }

    public function render(): View
    {
        return view('livewire.custom-fields.sheet', ['fields' => $this->open ? $this->fields() : new Collection]);
    }

    /** @return Collection<int, CustomFieldDefinition> */
    private function fields(): Collection
    {
        return app(CustomFieldAnswers::class)->fields(CustomFieldEntity::from($this->entity));
    }

    /**
     * @param  Collection<int, CustomFieldDefinition>  $fields
     * @return array<string, list<mixed>>
     */
    private function valueRules(Collection $fields): array
    {
        return CustomFieldRules::values($fields, app(CustomFieldAnswers::class)->inputs($this->record()));
    }

    /** The lead or customer, with access checked again on every request. */
    private function record(): Lead|Customer
    {
        $record = $this->entity === CustomFieldEntity::Lead->value ? Lead::findOrFail($this->recordId) : Customer::findOrFail($this->recordId);
        $this->authorize('update', $record);

        return $record;
    }
}
