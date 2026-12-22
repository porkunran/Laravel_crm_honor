<?php

namespace App\Actions\Imports;

use App\Domain\Imports\ImportColumns;
use App\Domain\Imports\WorkbookReader;
use App\Enums\DuplicateChoice;
use App\Enums\ImportKind;
use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\ImportMapping;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Keeps the uploaded file and matches its columns, the way they were matched last time if the headings are the same. */
class StartImport
{
    public function __construct(private readonly WorkbookReader $reader) {}

    public function handle(ImportKind $kind, UploadedFile $file, User $actor): Import
    {
        $sheets = $this->reader->read($kind, (string) $file->getRealPath());
        $signature = self::signature($sheets);
        $saved = ImportMapping::query()->where('kind', $kind->value)->where('signature', $signature)->first();
        $mapping = $saved->mapping ?? collect($sheets)->map(fn (array $sheet, string $key) => ImportColumns::match($kind, $key, $sheet['headings']))->all();
        $path = $file->store('imports') ?: throw ValidationException::withMessages(['file' => "The file couldn't be saved. Try again."]);

        try {
            return DB::transaction(fn () => Import::create([
                'user_id' => $actor->id, 'kind' => $kind, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 190), 'path' => $path, 'status' => ImportStatus::Mapping,
                'mapping' => $mapping, 'duplicates' => $kind === ImportKind::Leads ? DuplicateChoice::Add : DuplicateChoice::Skip,
            ]));
        } catch (\Throwable $exception) {
            Storage::delete($path);

            throw $exception;
        }
    }

    /** @param  array<string, array{headings: list<string>, rows: array<int, list<string>>}>  $sheets */
    public static function signature(array $sheets): string
    {
        return hash('sha256', (string) json_encode(array_map(fn (array $sheet) => $sheet['headings'], $sheets)));
    }
}
