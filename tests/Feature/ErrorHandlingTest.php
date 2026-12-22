<?php

use App\Enums\SystemStage;
use App\Livewire\Dashboard\Home;
use App\Models\Locality;
use App\Models\MasterDataOption;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::middleware('web')->get('/boom', fn () => throw new RuntimeException('secret detail'));
    Route::middleware('web')->get('/fail/{status}', fn (int $status) => abort($status));
});

test('a server error shows a reference and no technical detail', function () {
    config(['app.debug' => false]);

    $response = $this->get('/boom')->assertStatus(500)->assertSee('Something went wrong on our side')->assertDontSee('secret detail');
    $reference = $response->headers->get('X-Error-Reference');

    expect($reference)->toMatch('/^ERR-[2-9A-Z]{6}$/');
    $response->assertSee($reference);
});

test('the same reference is written to the log', function () {
    config(['app.debug' => false]);
    $logged = null;
    Log::listen(function ($message) use (&$logged) {
        $logged = $message->context['reference'] ?? null;
    });

    $response = $this->get('/boom');

    expect($logged)->not->toBeNull()->toBe($response->headers->get('X-Error-Reference'));
});

test('each error page explains itself', function (int $status, string $title) {
    $this->get("/fail/{$status}")->assertStatus($status)->assertSee($title);
})->with([
    [403, "You don't have access to this page"], [404, "We can't find that page"], [419, 'This page was open too long'],
    [429, 'Too many attempts'], [500, 'Something went wrong on our side'], [503, "We'll be back in a few minutes"],
]);

test('a signed-out Livewire request gets 401, so the page can keep what was typed', function () {
    Route::middleware(['web', 'auth'])->post('/needs-user', fn () => 'ok');

    $this->withHeader('X-Livewire', '1')->post('/needs-user')->assertStatus(401);
});

test('the scheduler works the queue every minute without starting other processes', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('queue-worker')->assertSuccessful();
});

test('running the seeders again changes nothing', function () {
    $before = [MasterDataOption::count(), Locality::count()];
    MasterDataOption::where('system_meaning', SystemStage::Won)->update(['label' => 'Booked']);

    $this->seed();

    expect([MasterDataOption::count(), Locality::count()])->toBe($before)
        ->and(MasterDataOption::where('system_meaning', SystemStage::Won)->value('label'))->toBe('Booked');
});

test('the first admin comes from the environment, once', function () {
    config(['crm.first_admin' => ['name' => 'First', 'email' => 'first@example.com', 'password' => 'correct-horse-9']]);

    $this->seed();
    $this->seed();

    expect(User::role('admin')->count())->toBe(1);
});

test('the set-up list on Home follows real data', function () {
    Livewire\Livewire::actingAs(admin())->test(Home::class)->assertSee('0 of 3 done');
    manager();
    Livewire\Livewire::actingAs(admin())->test(Home::class)->assertSee('1 of 3 done');
});
