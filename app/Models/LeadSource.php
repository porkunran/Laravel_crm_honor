<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string|null $system_key
 * @property string $name
 * @property int $sort_order
 * @property bool $is_active
 */
#[Fillable(['system_key', 'name', 'sort_order', 'is_active'])]
class LeadSource extends Model
{
    use LogsActivity, SoftDeletes;

    public const CHANNEL_PARTNER = 'channel_partner';

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('master_data')->logOnly(['name', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
