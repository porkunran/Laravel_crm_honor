<?php

namespace App\Models;

use App\Enums\ImportRowStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of an uploaded file: what it says, what is wrong with it and what it became.
 *
 * @property int $id
 * @property int $import_id
 * @property string $sheet
 * @property int $row_number
 * @property array<string, string>|null $data
 * @property list<array{field: string, message: string, fix?: array{label: string, values: array<string, string>}}>|null $problems
 * @property ImportRowStatus $status
 * @property string|null $match_key
 * @property bool $is_existing
 * @property string|null $result
 * @property int|null $record_id
 * @property bool $created_record
 * @property int|null $customer_id
 * @property bool $created_customer
 * @property int|null $last_activity_id
 * @property-read Import $import
 */
#[Fillable(['import_id', 'sheet', 'row_number', 'data', 'problems', 'status', 'match_key', 'is_existing', 'result', 'record_id', 'created_record', 'customer_id', 'created_customer', 'last_activity_id'])]
class ImportRow extends Model
{
    protected function casts(): array
    {
        return [
            'data' => 'array',
            'problems' => 'array',
            'status' => ImportRowStatus::class,
            'is_existing' => 'boolean',
            'created_record' => 'boolean',
            'created_customer' => 'boolean',
        ];
    }

    /** @return BelongsTo<Import, $this> */
    public function import(): BelongsTo
    {
        return $this->belongsTo(Import::class);
    }
}
