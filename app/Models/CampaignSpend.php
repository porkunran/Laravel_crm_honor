<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * What a campaign cost in one month.
 *
 * @property int $id
 * @property int $campaign_id
 * @property CarbonImmutable $month always the 1st
 * @property int $amount
 * @property-read Campaign $campaign
 */
#[Fillable(['campaign_id', 'month', 'amount', 'entered_by'])]
class CampaignSpend extends Model
{
    use LogsActivity, SoftDeletes;

    protected $table = 'campaign_spend';

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'amount' => 'integer'];
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('marketing')->logOnly(['campaign.name', 'month', 'amount'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
