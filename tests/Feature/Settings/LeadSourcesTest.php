<?php

use App\Livewire\Settings\Sources;
use App\Models\LeadSource;
use Livewire\Livewire;

test('an admin adds, renames, orders and hides a source', function () {
    $screen = Livewire::actingAs(admin())->test(Sources::class)
        ->call('create')->call('save')->assertHasErrors('name')->set('name', source()->name)->call('save')->assertHasErrors('name')
        ->set('name', 'Hoarding on OMR')->call('save')->assertHasNoErrors();
    $hoarding = LeadSource::firstWhere('name', 'Hoarding on OMR');
    $place = $hoarding->sort_order;

    $screen->call('edit', $hoarding->id)->set('name', 'Hoardings')->call('save')->assertHasNoErrors()->call('move', $hoarding->id, -1)->call('setActive', $hoarding->id, false);

    expect($hoarding->fresh())->name->toBe('Hoardings')->is_active->toBeFalse()->sort_order->toBeLessThan($place);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'master_data', 'subject_id' => $hoarding->id]);
});

test('a built-in source keeps its key when it is renamed', function () {
    Livewire::actingAs(admin())->test(Sources::class)->call('edit', source()->id)->set('name', 'Came to the site')->call('save')->assertHasNoErrors();

    expect(source('walk_in')->name)->toBe('Came to the site');
});

test('the last source cannot be hidden', function () {
    LeadSource::whereKeyNot(source()->id)->update(['is_active' => false]);
    Livewire::actingAs(admin())->test(Sources::class)->call('setActive', source()->id, false);

    expect(source()->is_active)->toBeTrue();
});

test('only an admin manages sources', function (string $role) {
    $this->actingAs($role())->get('/settings/sources')->assertForbidden();

    $admin = admin();
    $open = Livewire::actingAs($admin)->test(Sources::class);
    $admin->syncRoles([$role]);
    $open->call('setActive', source()->id, false)->assertForbidden();
    expect(source()->is_active)->toBeTrue();
})->with(['manager', 'executive']);
