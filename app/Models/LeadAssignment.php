<?php

namespace App\Models;

use App\Enums\AssignmentRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $lead_id
 * @property int|null $from_user_id
 * @property int|null $to_user_id
 * @property int|null $assigned_by
 * @property AssignmentRule $rule
 * @property CarbonImmutable $created_at
 */
#[Fillable(['lead_id', 'from_user_id', 'to_user_id', 'assigned_by', 'rule'])]
class LeadAssignment extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'rule' => AssignmentRule::class,
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }
}
