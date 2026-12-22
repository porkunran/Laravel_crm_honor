<?php

use App\Livewire\Access\Teams;
use App\Models\Team;
use Livewire\Livewire;

test('an admin adds and edits a team', function () {
    $manager = manager();
    $screen = Livewire::actingAs(admin())->test(Teams::class)->assertSee('No teams yet')
        ->call('create')->set(['name' => 'OMR sales', 'manager_id' => $manager->id])->call('save')->assertHasNoErrors()->assertSee('OMR sales');

    $team = Team::sole();
    expect($team->manager_id)->toBe($manager->id);

    $screen->call('edit', $team->id)->assertSet('name', 'OMR sales')->set('name', 'OMR')->call('save')->assertHasNoErrors();
    expect($team->fresh()->name)->toBe('OMR');
});

test('team names are unique and only managers or admins can manage', function () {
    Team::factory()->create(['name' => 'OMR']);

    Livewire::actingAs(admin())->test(Teams::class)->call('create')
        ->set(['name' => 'OMR', 'manager_id' => executive()->id])->call('save')->assertHasErrors(['name', 'manager_id']);
    expect(Team::count())->toBe(1);
});

test('managers and executives cannot open teams', function (string $role) {
    $this->actingAs($role())->get('/teams')->assertForbidden();
})->with(['manager', 'executive']);
