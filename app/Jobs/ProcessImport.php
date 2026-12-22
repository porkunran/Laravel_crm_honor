<?php

namespace App\Jobs;

use App\Actions\Imports\ImportHistoryRow;
use App\Actions\Imports\ImportLeadRow;
use App\Actions\Imports\ImportProjectRows;
use App\Enums\ImportKind;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Events\ImportFinished;
use App\Models\Import;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Works through the ready rows for a short while, then queues itself again: the queue only runs for 55 seconds
 * a minute on shared hosting. Every row is saved with its result, so a crash never adds one twice.
 */
class ProcessImport implements ShouldQueue
{
    use Queueable;

    private const SECONDS = 25;

    private const AT_ONCE = 50;

    private const UNITS_AT_ONCE = 500;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $importId) {}

    public function handle(ImportLeadRow $leads, ImportProjectRows $projects, ImportHistoryRow $history): void
    {
        $import = Import::query()->with('user')->findOrFail($this->importId);
        $stopAt = microtime(true) + self::SECONDS;

        while ($import->status === ImportStatus::Running) {
            $first = $import->rows()->where('status', ImportRowStatus::Ready)->orderBy('id')->first();

            if (! $first) {
                // Only one of two workers finishes it, so there is one alert.
                if (Import::query()->whereKey($import->id)->where('status', ImportStatus::Running)->update(['status' => ImportStatus::Done, 'finished_at' => now()])) {
                    event(new ImportFinished($import->refresh()));
                }

                return;
            }

            $rows = $import->rows()->where('status', ImportRowStatus::Ready)->where('sheet', $first->sheet)->orderBy('id')->limit($first->sheet === 'units' ? self::UNITS_AT_ONCE : self::AT_ONCE)->pluck('id');

            match ($import->kind) {
                ImportKind::Leads => $rows->each(fn (int $id) => $leads->handle($import, $id)),
                ImportKind::History => $rows->each(fn (int $id) => $history->handle($import, $id)),
                ImportKind::Projects => $projects->handle($import, $first->sheet, array_values($rows->all())),
            };

            if (microtime(true) >= $stopAt) {
                self::dispatch($this->importId);

                return;
            }
        }
    }

    public function failed(?Throwable $exception): void
    {
        Import::query()->whereKey($this->importId)->where('status', ImportStatus::Running)
            ->update(['status' => ImportStatus::Failed, 'problem' => 'The import stopped because something went wrong on our side. The rows done so far are saved. Press Continue to go on.', 'finished_at' => now()]);
    }
}
