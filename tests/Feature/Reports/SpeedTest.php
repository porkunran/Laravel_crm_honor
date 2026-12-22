<?php

use App\Models\Integration;
use Illuminate\Support\Facades\DB;

/** Time depends on the computer, so this counts queries: a page must not need more of them when there is more data. */
test('screens with 240 leads stay far below one query per lead', function (string $path, int $most) {
    demoMonth();
    $this->actingAs(admin());
    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $this->get($path)->assertOk();

    expect($queries)->toBeLessThanOrEqual($most);
})->with([['/', 115], ['/leads', 45], ['/customers', 30], ['/follow-ups', 35], ['/follow-ups?view=month', 30], ['/pipeline', 90], ['/bookings', 35], ['/visits', 30], ['/reports', 85]]);

test('Home tells an admin when the last backup is late', function (?int $hoursAgo, string $says) {
    Integration::query()->delete();
    $file = storage_path('framework/last-backup');
    $kept = is_file($file) ? file_get_contents($file) : null;

    try {
        $hoursAgo === null ? @unlink($file) : file_put_contents($file, now()->subHours($hoursAgo)->getTimestamp()." 120\n");
        $this->actingAs(admin())->get('/')->assertSeeInOrder(['Last backup', $says]);
        $this->actingAs(manager())->get('/')->assertDontSee('Last backup');
    } finally {
        $kept === null ? @unlink($file) : file_put_contents($file, $kept);
    }
})->with([[null, 'Late'], [30, 'Late'], [3, 'Done']]);
