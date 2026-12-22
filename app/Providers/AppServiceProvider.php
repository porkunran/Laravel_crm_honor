<?php

namespace App\Providers;

use App\Domain\Support\MasterData;
use App\Domain\Support\RequestReference;
use App\Domain\Support\Settings;
use App\Http\Middleware\EnsureAccountIsReady;
use App\Integrations\Contracts\Mailbox;
use App\Integrations\Mail\ImapMailbox;
use App\Listeners\KeepMatchesCurrent;
use App\Listeners\RecordAuthentication;
use App\Listeners\SendIntakeAlerts;
use App\Listeners\SendLeadAlerts;
use App\Listeners\SendSalesAlerts;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(RequestReference::class);
        $this->app->scoped(Settings::class);
        $this->app->scoped(MasterData::class);
        $this->app->bind(Mailbox::class, ImapMailbox::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        Event::subscribe(RecordAuthentication::class);
        Event::subscribe(SendLeadAlerts::class);
        Event::subscribe(SendSalesAlerts::class);

        Event::subscribe(SendIntakeAlerts::class);
        Event::subscribe(KeepMatchesCurrent::class);

        RateLimiter::for('public-api', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(3000)->by($request->ip()));

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Livewire updates re-check the same page middleware as the first load.
        Livewire::addPersistentMiddleware([EnsureAccountIsReady::class]);
    }
}
