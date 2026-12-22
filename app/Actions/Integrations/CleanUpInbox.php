<?php

namespace App\Actions\Integrations;

use App\Enums\EventStatus;
use App\Enums\ImportStatus;
use App\Integrations\Pipeline\IngestInboundEvent;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\InboundEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/** Forgets raw content on time, and picks up events whose job was lost. */
class CleanUpInbox
{
    public const KEEP_DAYS = 180;

    public const KEEP_IGNORED_DAYS = 30;

    /** Daily. Events still waiting for review keep their content: it is all we have of that enquiry. */
    public function handle(): void
    {
        InboundEvent::withTrashed()->where('status', EventStatus::Ignored)->where('received_at', '<', now()->subDays(self::KEEP_IGNORED_DAYS))->whereNotNull('payload')
            ->update(['payload' => null, 'title' => null]);

        InboundEvent::withTrashed()->where('status', EventStatus::Processed)->where('received_at', '<', now()->subDays(self::KEEP_DAYS))->whereNotNull('payload')
            ->update(['payload' => null]);

        // A file nobody went on to import is not kept as long as one that was.
        Import::withTrashed()->whereNotNull('path')->where('status', '!=', ImportStatus::Running)
            ->where(fn (Builder $query) => $query->where('created_at', '<', now()->subDays(self::KEEP_DAYS))
                ->orWhere(fn (Builder $query) => $query->whereIn('status', [ImportStatus::Mapping, ImportStatus::Preview])->where('created_at', '<', now()->subDays(self::KEEP_IGNORED_DAYS))))
            ->eachById(function (Import $import) {
                Storage::delete((string) $import->path);
                ImportRow::query()->where('import_id', $import->id)->update(['data' => null, 'problems' => null]);
                $import->update(['path' => null]);
            });
    }

    /** Every few minutes. An event is stored before its job is queued, so a crash in between leaves it waiting. */
    public function requeueLost(): void
    {
        InboundEvent::query()->where('status', EventStatus::Received)->where('attempts', 0)->where('updated_at', '<', now()->subMinutes(10))->limit(100)->pluck('id')
            ->each(fn (int $id) => IngestInboundEvent::dispatch($id));
    }
}
