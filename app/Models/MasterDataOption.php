<?php

namespace App\Models;

use App\Enums\BadgeColour;
use App\Enums\StagePhase;
use App\Enums\SystemStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property int $group_id
 * @property string|null $system_key
 * @property string $label
 * @property SystemStage|null $system_meaning
 * @property StagePhase|null $phase
 * @property BadgeColour|null $colour
 * @property int $sort_order
 * @property bool $is_active
 * @property array<string, mixed>|null $meta
 * @property-read MasterDataGroup $group
 */
#[Fillable(['group_id', 'system_key', 'label', 'system_meaning', 'phase', 'colour', 'sort_order', 'is_active', 'meta'])]
class MasterDataOption extends Model
{
    use LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'system_meaning' => SystemStage::class,
            'phase' => StagePhase::class,
            'colour' => BadgeColour::class,
            'is_active' => 'boolean',
            'meta' => 'array',
        ];
    }

    /** @return BelongsTo<MasterDataGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MasterDataGroup::class, 'group_id');
    }

    /** Workflows depend on this option, so it can be renamed but never switched off. */
    public function isLocked(): bool
    {
        return (bool) ($this->meta['locked'] ?? false);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master_data')->logOnly(['label', 'colour', 'system_meaning', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
