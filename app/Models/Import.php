<?php

namespace App\Models;

use App\Enums\DuplicateChoice;
use App\Enums\ImportKind;
use App\Enums\ImportStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One uploaded Excel file, from matching its columns to the finished import.
 *
 * @property int $id
 * @property int $user_id
 * @property ImportKind $kind
 * @property string $original_name
 * @property string|null $path
 * @property ImportStatus $status
 * @property array<string, array<string, int|null>>|null $mapping
 * @property array<string, array<int|string, mixed>>|null $old_names
 * @property DuplicateChoice $duplicates
 * @property bool $starts_timer
 * @property CarbonImmutable|null $review_on
 * @property string|null $problem
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $undone_at
 * @property-read User $user
 */
#[Fillable(['user_id', 'kind', 'original_name', 'path', 'status', 'mapping', 'old_names', 'duplicates', 'starts_timer', 'review_on', 'problem', 'started_at', 'finished_at', 'undone_at', 'undone_by'])]
class Import extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => ImportKind::class,
            'status' => ImportStatus::class,
            'mapping' => 'array',
            'old_names' => 'array',
            'review_on' => 'immutable_date',
            'duplicates' => DuplicateChoice::class,
            'starts_timer' => 'boolean',
            'created_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'undone_at' => 'immutable_datetime',
        ];
    }

    public const UNDO_HOURS = 24;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return HasMany<ImportRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }

    public function canStillBeUndone(): bool
    {
        return $this->status === ImportStatus::Done && $this->finished_at?->gt(now()->subHours(self::UNDO_HOURS));
    }

    /** @return array<string, int> how many rows have each status */
    public function counts(): array
    {
        return $this->rows()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn (mixed $total) => (int) $total)->all();
    }
}
