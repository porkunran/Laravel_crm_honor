<?php

namespace App\Providers;

use App\Domain\Support\MasterData;
use App\Domain\Support\RequestReference;
use App\Domain\Support\Settings;
use App\Http\Middleware\EnsureAccountIsReady;
use App\Listeners\RecordAuthentication;
use App\Listeners\SendLeadAlerts;
use App\Listeners\SendSalesAlerts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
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
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        Event::subscribe(RecordAuthentication::class);
        Event::subscribe(SendLeadAlerts::class);
        Event::subscribe(SendSalesAlerts::class);

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Livewire updates re-check the same page middleware as the first load.
        Livewire::addPersistentMiddleware([EnsureAccountIsReady::class]);
    }
}
