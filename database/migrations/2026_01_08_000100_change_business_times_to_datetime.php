<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MariaDB before 10.10 silently adds ON UPDATE CURRENT_TIMESTAMP to the first "timestamp not null" of a table, so editing a
 * visit moved it to "now". Business times are DATETIME, which never gets that. Only bookkeeping (created_at and updated_at
 * from timestamps(), deleted_at, the reset tokens and failed jobs) stays TIMESTAMP, nullable.
 */
return new class extends Migration
{
    /** Bookkeeping by name; the tables below record when something happened, so there created_at is a business time. */
    private const BOOKKEEPING = ['created_at', 'updated_at', 'deleted_at', 'failed_at'];

    private const EVENT_TABLES = ['lead_status_history', 'lead_assignments', 'price_lists'];

    public function up(): void
    {
        $columns = DB::select('select table_name as `table`, column_name as `name`, is_nullable as `nullable`, datetime_precision as `digits`, extra as `extra`
            from information_schema.columns where table_schema = database() and data_type = ? order by table_name, ordinal_position', ['timestamp']);

        $changes = [];
        foreach ($columns as $column) {
            $digits = $column->digits ? "({$column->digits})" : '';
            $nullable = $column->nullable === 'YES';

            if (! in_array($column->name, self::BOOKKEEPING, true) || in_array($column->table, self::EVENT_TABLES, true)) {
                // The values keep their clock time: both types are read in the time zone of the connection (+05:30).
                $changes[$column->table][] = "modify `{$column->name}` datetime{$digits} ".($nullable ? 'null default null' : 'not null');
            } elseif (! $nullable || str_contains(strtolower($column->extra), 'on update')) {
                $default = $column->name === 'failed_at' ? "current_timestamp{$digits}" : 'null';
                $changes[$column->table][] = "modify `{$column->name}` timestamp{$digits} null default {$default}";
            }
        }

        // One statement per table, so a large table is rebuilt once.
        foreach ($changes as $table => $parts) {
            DB::statement("alter table `{$table}` ".implode(', ', $parts));
        }
    }

    public function down(): void
    {
        // Nothing to undo: the earlier migrations make DATETIME columns too, and TIMESTAMP would bring the fault back.
    }
};
