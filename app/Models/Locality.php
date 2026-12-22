<?php

namespace App\Models;

use App\Enums\LocalityType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string|null $system_key
 * @property int|null $parent_id
 * @property string $name
 * @property LocalityType $type
 * @property list<string>|null $aliases
 * @property bool $is_active
 */
#[Fillable(['system_key', 'parent_id', 'name', 'type', 'aliases', 'is_active'])]
class Locality extends Model
{
    use LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'type' => LocalityType::class,
            'aliases' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Locality, $this> */
    public function corridor(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Locality, $this> */
    public function localities(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('localities')->logOnly(['name', 'corridor.name', 'aliases', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
