<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Something we pay for on one lead source: an advert, or a portal package. Meta campaigns appear by themselves from the leads.
 *
 * @property int $id
 * @property int $source_id
 * @property string $name
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property-read LeadSource $source
 * @property-read Collection<int, CampaignSpend> $spend
 */
#[Fillable(['source_id', 'name', 'starts_on', 'ends_on'])]
class Campaign extends Model
{
    use LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    /** @return BelongsTo<LeadSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source_id')->withTrashed();
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** @return HasMany<CampaignSpend, $this> */
    public function spend(): HasMany
    {
        return $this->hasMany(CampaignSpend::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('marketing')->logOnly(['name', 'source.name', 'starts_on', 'ends_on'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
