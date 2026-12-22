<?php

namespace Database\Seeders;

use App\Actions\Matches\RunMatching;
use App\Actions\Reports\RebuildDailyMetrics;
use App\Models\Lead;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * 50,000 made-up leads, to measure speed with (see scripts/speed.php). Copies the demo leads inside the database, which takes seconds.
 * For an empty development database only.
 */
class LoadSeeder extends Seeder
{
    /** Copied tables, with the columns that point to another copied record. */
    private const TABLES = [
        'customers' => [], 'customer_requirements' => ['customer_id'], 'requirement_localities' => ['requirement_id'],
        'leads' => ['customer_id', 'requirement_id'], 'lead_status_history' => ['lead_id'], 'follow_ups' => ['lead_id', 'customer_id'],
        'site_visits' => ['lead_id', 'customer_id'], 'visit_feedback' => ['site_visit_id'], 'bookings' => ['lead_id', 'customer_id'],
        'customer_project_matches' => ['customer_id', 'requirement_id'],
    ];

    /** Copies get ids this far apart. */
    private const STEP = 10_000;

    public function run(int $leads = 50_000): void
    {
        if (app()->isProduction() || Lead::query()->exists()) {
            throw new RuntimeException('Load data goes only into an empty development database');
        }

        config(['queue.default' => 'sync']); // Matching runs as queued jobs, and its result is copied too.
        $this->call(DemoSeeder::class);
        app(RunMatching::class)->all();
        $copies = intdiv($leads, Lead::query()->count());

        DB::transaction(function () use ($copies) {
            DB::statement('create temporary table copies (n int unsigned primary key)');
            DB::table('copies')->insert(array_map(fn (int $n) => ['n' => $n], range(1, $copies)));

            foreach (self::TABLES as $table => $links) {
                $this->copy($table, $links);
            }

            DB::statement("insert into activities (customer_id, lead_id, type, title, user_id, occurred_at)
                select l.customer_id, l.id, 'call', 'Call: answered', l.owner_id, date_add(l.created_at, interval c.n hour) from leads l join copies c on c.n <= 5");
            DB::statement('drop temporary table copies');
        });

        foreach (array_keys(self::TABLES + ['activities' => []]) as $table) {
            DB::select("analyze table {$table}");
        }

        app(RebuildDailyMetrics::class)->handle();
    }

    /** @param  list<string>  $links */
    private function copy(string $table, array $links): void
    {
        $columns = array_column(array_filter(Schema::getColumns($table), fn (array $column) => $column['generation'] === null), 'name');
        $values = array_map(fn (string $column) => match (true) {
            $column === 'id', in_array($column, $links, true) => "t.{$column} + c.n * ".self::STEP,
            $column === 'primary_phone' => "concat('+91', 6000000000 + t.id + c.n * ".self::STEP.')',
            $column === 'email' => 'if(t.email is null, null, concat(c.n, t.email))',
            $column === 'unit_id' => 'null',
            default => "t.{$column}",
        }, $columns);

        DB::statement("insert into {$table} (".implode(', ', $columns).') select '.implode(', ', $values)." from {$table} t cross join copies c");
    }
}
