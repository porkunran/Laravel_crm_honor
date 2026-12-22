<?php

namespace App\Models;

use App\Enums\CommissionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $channel_partner_id
 * @property int $project_id
 * @property CommissionType $commission_type
 * @property string $commission_value
 * @property-read Project $project
 */
#[Fillable(['channel_partner_id', 'project_id', 'commission_type', 'commission_value'])]
class ChannelPartnerRate extends Model
{
    protected function casts(): array
    {
        return ['commission_type' => CommissionType::class, 'commission_value' => 'decimal:2'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
