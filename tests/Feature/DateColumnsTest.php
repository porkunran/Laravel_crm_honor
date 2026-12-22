<?php

use Illuminate\Support\Facades\DB;

/** @return list<string> */
function dateColumns(string $condition): array
{
    return array_column(DB::select("select concat(table_name, '.', column_name) as `name` from information_schema.columns
        where table_schema = database() and {$condition} order by 1"), 'name');
}

test('no column changes to "now" by itself when its row is updated', function () {
    expect(dateColumns("extra like '%on update%'"))->toBe([]);
});

// MySQL never adds ON UPDATE by itself, so this one catches the mistake there too, before it reaches a MariaDB server.
test('business times are dateTime columns; only nullable bookkeeping is a timestamp', function () {
    expect(dateColumns("data_type = 'timestamp' and is_nullable = 'NO'"))->toBe([])
        ->and(dateColumns("data_type = 'timestamp' and column_name not in ('created_at', 'updated_at', 'deleted_at', 'failed_at')"))->toBe([]);
});

test('a connection to MariaDB reads Indian time and turns the hidden ON UPDATE off', function () {
    $server = DB::selectOne('select version() as `version`, @@session.time_zone as `zone`');
    expect($server->zone)->toBe('+05:30');

    if (DB::getDriverName() !== 'mariadb') {
        $this->markTestSkipped('Only for DB_CONNECTION=mariadb');
    }
    expect((int) DB::selectOne('select @@session.explicit_defaults_for_timestamp as `setting`')->setting)->toBe(1);
});
