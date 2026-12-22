<?php

/*
| How long each screen takes and how many queries it runs, with the data in the database it is pointed at.
|
|   DB_DATABASE=honour_crm_speed php artisan migrate:fresh --seed
|   DB_DATABASE=honour_crm_speed php artisan db:seed --class=LoadSeeder
|   DB_DATABASE=honour_crm_speed php scripts/speed.php [--slow]     --slow also prints the slowest queries
|
| Reads only. "Repeated" is the same query with other values more than 5 times in one page: a sign of an N+1 problem.
*/

use App\Enums\RoleName;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Console::class)->bootstrap();
config(['session.driver' => 'array', 'cache.default' => 'array', 'debugbar.enabled' => false]);

if ($app->isProduction()) {
    exit("Run this on a development copy\n");
}

$lead = Lead::query()->open()->latest('id')->firstOrFail();
$paths = ['/', '/leads', '/leads?show=overdue', '/leads?show=closed', '/leads?q=Priya', '/leads?page=200', "/leads/{$lead->id}", '/pipeline', '/customers', "/customers/{$lead->customer_id}", '/follow-ups', '/follow-ups?view=month', '/visits', '/matches', '/bookings', '/projects', '/projects/'.Project::query()->value('id'), '/reports', '/reports/win-loss', '/reports/marketing', '/brokers', '/settings/audit', '/notifications'];
$queries = [];
DB::listen(function ($query) use (&$queries) {
    $queries[] = [$query->time, $query->sql];
});
$worst = 0;

printf("%d leads, %d open, %d customers\n", Lead::query()->count(), Lead::query()->open()->count(), Customer::query()->count());

foreach ([RoleName::Admin, RoleName::Manager, RoleName::Executive] as $role) {
    $user = User::query()->role($role->value)->when($role !== RoleName::Admin, fn ($query) => $query->whereHas('team'.($role === RoleName::Manager ? 's' : '')))->first() ?? User::query()->role($role->value)->firstOrFail();
    printf("\n%-34s %8s %8s %8s\n", $role->value, 'ms', 'queries', 'repeated');

    foreach ($paths as $path) {
        $best = INF;

        // The best of two: the first one also compiles the page.
        foreach ([1, 2] as $try) {
            $queries = [];
            $app->forgetScopedInstances();
            Auth::forgetGuards();
            Auth::setUser(User::findOrFail($user->id)->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()]));
            $start = hrtime(true);
            $response = $app->make(Kernel::class)->handle(Request::create($path));
            $best = min($best, (hrtime(true) - $start) / 1e6);
        }

        $repeated = max([0, ...array_values(array_filter(array_count_values(array_column($queries, 1)), fn (int $times) => $times > 5))]);
        $worst = max($worst, $response->getStatusCode() === 200 ? $best : 0);
        printf("%-34s %8d %8d %8s %s\n", $path, $best, count($queries), $repeated ?: '', $response->getStatusCode() === 200 ? '' : $response->getStatusCode().' '.$response->headers->get('Location'));

        if (in_array('--slow', $argv, true)) {
            rsort($queries);
            foreach (array_slice($queries, 0, 3) as [$time, $sql]) {
                $time > 40 && printf("    %5d ms  %s\n", $time, substr($sql, 0, 420));
            }
        }
    }
}

printf("\nSlowest: %d ms\n", $worst);
