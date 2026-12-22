<?php

use Illuminate\Support\Facades\Route;

test('pages cannot be framed, and secure ones stay secure', function () {
    $this->get('/login')->assertHeader('Content-Security-Policy')->assertHeader('X-Frame-Options')->assertHeaderMissing('Strict-Transport-Security');
    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

test('the enquiry form may still be shown inside the company website', function () {
    $answer = $this->get('/enquiry-form')->assertHeaderMissing('X-Frame-Options');

    expect($answer->headers->get('Content-Security-Policy'))->not->toContain('frame-ancestors');
});

test('private files have no address of their own', function () {
    expect(Route::has('storage.local'))->toBeFalse();
});

test('downloads stop after 20 in a minute', function () {
    $this->actingAs(manager());
    $codes = collect(range(1, 21))->map(fn () => $this->get(route('visits.export'))->getStatusCode());

    expect($codes->take(20)->unique()->all())->toBe([200])->and($codes->last())->toBe(429);
});

test('every page of the CRM needs a signed-in person', function () {
    $open = collect(Route::getRoutes()->getRoutes())->reject(fn ($route) => str_starts_with($route->uri(), 'livewire-') || preg_grep('/^auth(:|$)/', $route->gatherMiddleware()))->map(fn ($route) => $route->uri())->unique()->sort()->values();

    // Livewire checks its own requests against the signed page they came from. The rest is sign-in, health and signed intake.
    expect($open->all())->toBe(['api/leads', 'enquiry-form', 'forgot-password', 'login', 'reset-password', 'reset-password/{token}', 'two-factor-challenge', 'up', 'webhooks/{source}']);
});
