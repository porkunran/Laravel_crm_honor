<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $lead_id
 * @property int|null $from_stage_id
 * @property int $to_stage_id
 * @property int|null $changed_by
 * @property string|null $note
 * @property CarbonImmutable $created_at
 */
#[Fillable(['lead_id', 'from_stage_id', 'to_stage_id', 'changed_by', 'note'])]
class LeadStatusChange extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lead_status_history';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
