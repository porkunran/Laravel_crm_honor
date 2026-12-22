<?php

use App\Models\AuditEntry;
use App\Models\Locality;
use App\Models\MasterDataGroup;
use App\Models\MasterDataOption;
use App\Models\Setting;
use App\Models\Team;
use App\Models\User;

test('only admins manage people, teams, lists, locations and settings', function (string $role, bool $allowed) {
    $actor = $role();
    $option = MasterDataOption::first();

    expect($actor->can('create', User::class))->toBe($allowed)
        ->and($actor->can('update', executive()))->toBe($allowed)
        ->and($actor->can('viewAny', Team::class))->toBe($allowed)
        ->and($actor->can('create', Team::class))->toBe($allowed)
        ->and($actor->can('update', Team::factory()->create()))->toBe($allowed);

    foreach ([MasterDataGroup::class, MasterDataOption::class, Locality::class, Setting::class] as $model) {
        expect($actor->can('viewAny', $model))->toBe($allowed)->and($actor->can('create', $model))->toBe($allowed);
    }

    expect($actor->can('update', $option))->toBe($allowed)
        ->and($actor->can('update', $option->group))->toBe($allowed)
        ->and($actor->can('update', Locality::first()))->toBe($allowed)
        ->and($actor->can('update', new Setting))->toBe($allowed)
        ->and($actor->can('viewAny', AuditEntry::class))->toBe($allowed);
})->with([['admin', true], ['manager', false], ['executive', false]]);

test('nobody can change or delete the audit log', function () {
    $entry = AuditEntry::create(['log_name' => 'auth', 'description' => 'Signed in']);
    $admin = admin();

    expect($admin->can('update', $entry))->toBeFalse()->and($admin->can('delete', $entry))->toBeFalse();
});

test('people are visible to themselves, their manager and admins', function () {
    $manager = manager();
    $team = Team::factory()->managedBy($manager)->create();
    $member = User::factory()->executive($team)->create();
    $colleague = User::factory()->executive($team)->create();
    $outsider = executive();

    expect($member->can('view', $member))->toBeTrue()
        ->and($member->can('view', $colleague))->toBeFalse()
        ->and($manager->can('view', $member))->toBeTrue()
        ->and($manager->can('view', $outsider))->toBeFalse()
        ->and(admin()->can('view', $outsider))->toBeTrue()
        ->and($member->can('view', $team))->toBeTrue()
        ->and($manager->can('view', $team))->toBeTrue()
        ->and($outsider->can('view', $team))->toBeFalse();
});
