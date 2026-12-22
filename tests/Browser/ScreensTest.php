<?php

use App\Enums\Theme;
use App\Models\Team;
use App\Models\User;

/** Screens open without script errors or sideways scrolling, on a phone and on a desktop, in both themes. */
test('screens fit and run cleanly', function (string $path, int $width, string $theme) {
    $admin = admin();
    $admin->update(['theme' => Theme::from($theme)]);
    User::factory()->executive(Team::factory()->managedBy(manager())->create())->create();
    $this->actingAs($admin);

    $page = visit($path)->resize($width, 900);

    $page->assertNoSmoke()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
        ->screenshot(filename: trim(str_replace('/', '-', $path), '-').'home'."-{$width}-{$theme}");
})->with(['/', '/people', '/teams', '/security', '/settings', '/settings/lists', '/settings/locations', '/settings/audit', '/styleguide'])
    ->with([375, 1440])->with(['light', 'dark']);

test('guest and error pages fit a phone', function (string $path) {
    visit($path)->resize(375, 800)->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->screenshot(filename: 'guest-'.trim(str_replace('/', '-', $path), '-'));
})->with(['/login', '/forgot-password', '/no-such-page']);
