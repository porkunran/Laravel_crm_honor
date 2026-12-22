<?php

use App\Actions\CustomFields\SaveCustomField;
use App\Actions\CustomFields\SaveCustomFieldValues;
use App\Actions\CustomFields\SetCustomFieldActive;
use App\Enums\CustomFieldEntity;
use App\Livewire\Customers\Index as Customers;
use App\Livewire\CustomFields\Sheet;
use App\Livewire\Leads\Index as Leads;
use App\Livewire\Settings\CustomFields;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\Lead;
use App\Queries\CustomFieldAnswers;
use Livewire\Livewire;

/** @param  list<string>  $choices */
function customField(string $label, string $type = 'text', string $entity = 'lead', array $choices = []): CustomFieldDefinition
{
    return app(SaveCustomField::class)->handle(null, ['label' => $label, 'entity' => $entity, 'type' => $type, 'options' => array_map(fn (string $choice) => ['label' => $choice], $choices)])->load('options');
}

/** @param  array<string, string>  $values */
function answer(Lead $lead, array $values): void
{
    app(SaveCustomFieldValues::class)->handle($lead, $values, $lead->owner);
}

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->lead = enquire(actor: $this->priya);
});

test('an admin adds, renames, orders and hides fields', function () {
    $screen = Livewire::actingAs(admin())->test(CustomFields::class)
        ->call('create', 'lead')->set('label', 'Budget')->call('save')->assertHasErrors('label')
        ->set('label', 'Facing')->set('type', 'choice')->set('options.0.label', 'East')->call('save')->assertHasErrors('options')
        ->set('options.1.label', 'east')->call('save')->assertHasErrors('options')
        ->set('options.1.label', 'North')->call('save')->assertHasNoErrors()
        ->call('create', 'lead')->set('label', 'facing')->call('save')->assertHasErrors('label')->set('label', 'Vastu')->call('save')->assertHasNoErrors();
    [$facing, $vastu] = CustomFieldDefinition::with('options')->orderBy('id')->get()->all();

    $screen->call('move', $vastu->id, -1)->call('edit', $vastu->id)->set('label', 'Vastu wish')->call('save')->assertHasNoErrors()->call('setActive', $facing->id, false);

    expect($vastu->fresh()->label)->toBe('Vastu wish')->and($vastu->fresh()->sort_order)->toBeLessThan($facing->fresh()->sort_order)
        ->and($facing->options->pluck('label')->all())->toBe(['East', 'North'])
        ->and(app(CustomFieldAnswers::class)->fields(CustomFieldEntity::Lead)->pluck('label')->all())->toBe(['Vastu wish']);
});

test('only an admin manages fields', function (string $role) {
    $this->actingAs($role())->get('/settings/fields')->assertForbidden();

    $admin = admin();
    $open = Livewire::actingAs($admin)->test(CustomFields::class);
    $admin->syncRoles([$role]);
    $open->call('create', 'lead')->assertForbidden();
})->with(['manager', 'executive']);

test('answers of every kind are saved, checked and shown on the timeline', function () {
    $text = customField('Employer');
    $number = customField('Family size', 'number');
    $date = customField('Lease ends', 'date');
    $choice = customField('Facing', 'choice', choices: ['East', 'North']);
    $north = (string) $choice->options->firstWhere('label', 'North')->id;

    $sheet = Livewire::actingAs($this->priya)->test(Sheet::class)->dispatch('open-custom-fields', entity: 'lead', id: $this->lead->id)
        ->set("values.{$number->field()}", 'four')->assertHasErrors("values.{$number->field()}")
        ->set("values.{$date->field()}", '2027-02-30')->assertHasErrors("values.{$date->field()}")
        ->set("values.{$choice->field()}", '999999')->assertHasErrors("values.{$choice->field()}")->call('save')->assertHasErrors();
    expect(CustomFieldValue::count())->toBe(0);

    $sheet->set('values', [$text->field() => 'TCS', $number->field() => '4', $date->field() => '2027-03-31', $choice->field() => $north])->call('save')->assertHasNoErrors()->assertSet('open', false);

    expect(app(CustomFieldAnswers::class)->texts($this->lead))->toBe(['Employer' => 'TCS', 'Family size' => '4', 'Lease ends' => '31/03/2027', 'Facing' => 'North'])
        ->and(timelineOf($this->lead))->toContain('More details changed');
    $this->get(route('leads.show', $this->lead))->assertOk()->assertSee('Employer')->assertSee('TCS');

    $sheet->dispatch('open-custom-fields', entity: 'lead', id: $this->lead->id)->assertSet("values.{$text->field()}", 'TCS')->set("values.{$text->field()}", '')->call('save');
    expect(CustomFieldValue::count())->toBe(3);
});

test('a choice that was taken off the list stays on the records that have it', function () {
    $field = customField('Facing', 'choice', choices: ['East', 'North', 'West']);
    [$east, $north, $west] = $field->options->all();
    answer($this->lead, [$field->field() => (string) $east->id]);

    app(SaveCustomField::class)->handle($field, ['label' => 'Facing', 'entity' => 'lead', 'type' => 'choice', 'options' => [['id' => $north->id, 'label' => 'North'], ['id' => $west->id, 'label' => 'West']]]);

    Livewire::actingAs($this->priya)->test(Sheet::class)->dispatch('open-custom-fields', entity: 'lead', id: $this->lead->id)->call('save')->assertHasNoErrors();
    expect(app(CustomFieldAnswers::class)->texts($this->lead))->toBe(['Facing' => 'East']);

    app(SetCustomFieldActive::class)->handle($field, false);
    expect(app(CustomFieldAnswers::class)->texts($this->lead))->toBe([])->and(CustomFieldValue::count())->toBe(1);
});

test('nobody fills in fields of a record that is not theirs', function (string $entity) {
    customField('Employer', entity: $entity);
    $id = $entity === 'lead' ? $this->lead->id : $this->lead->customer_id;

    Livewire::actingAs(executive())->test(Sheet::class)->dispatch('open-custom-fields', entity: $entity, id: $id)->assertForbidden();
})->with(['lead', 'customer']);

test('the leads list is filtered by every kind of field', function () {
    $text = customField('Employer')->field();
    $number = customField('Family size', 'number')->field();
    $date = customField('Lease ends', 'date')->field();
    $facing = customField('Facing', 'choice', choices: ['East', 'North']);
    [$east, $north] = $facing->options->map(fn ($option) => (string) $option->id)->all();
    $other = enquire(['mobile' => '98400 55555'], $this->priya);
    answer($this->lead, [$text => 'TCS Siruseri', $number => '0', $date => '2027-03-31', $facing->field() => $east]);
    answer($other, [$text => '100% Foods', $number => '5', $date => '2027-06-30', $facing->field() => $north]);

    $found = fn (array $filters) => Livewire::actingAs($this->priya)->withQueryParams(['f' => $filters])->test(Leads::class)->viewData('leads')->pluck('id')->sort()->values()->all();

    expect($found([$text => 'siru']))->toBe([$this->lead->id])
        ->and($found([$text => '%']))->toBe([$other->id])
        ->and($found(["{$number}_from" => '1']))->toBe([$other->id])
        ->and($found(["{$number}_to" => '0']))->toBe([$this->lead->id])
        ->and($found(["{$date}_from" => '2027-04-01', "{$date}_to" => '2027-07-01']))->toBe([$other->id])
        ->and($found([$facing->field() => $east]))->toBe([$this->lead->id])
        // Half-typed or made-up values never break the list.
        ->and($found(["{$date}_from" => '2027-13-99', 'f999' => 'x', 'nonsense' => 'x']))->toBe([$this->lead->id, $other->id]);
});

test('the customers list is filtered, also for people who see only their own', function () {
    $field = customField('Employer', entity: 'customer')->field();
    app(SaveCustomFieldValues::class)->handle($this->lead->customer, [$field => 'TCS'], $this->priya);
    $found = fn ($user, string $value) => Livewire::actingAs($user)->withQueryParams(['f' => [$field => $value]])->test(Customers::class)->viewData('customers')->pluck('id')->all();

    expect($found($this->priya, 'TCS'))->toBe([$this->lead->customer_id])->and($found($this->priya, 'Infosys'))->toBe([])->and($found(executive(), 'TCS'))->toBe([]);
    $this->actingAs($this->priya)->get(route('customers.show', $this->lead->customer_id))->assertSee('Employer')->assertSee('TCS');
});
