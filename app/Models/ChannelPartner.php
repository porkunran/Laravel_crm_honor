<?php

namespace App\Models;

use Database\Factories\ChannelPartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A broker who brings customers.
 *
 * @property int $id
 * @property string $name
 * @property string|null $firm
 * @property string $phone
 * @property string|null $email
 * @property string|null $rera_number
 * @property bool $is_active
 */
#[Fillable(['name', 'firm', 'phone', 'email', 'rera_number', 'is_active'])]
class ChannelPartner extends Model
{
    /** @use HasFactory<ChannelPartnerFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<ChannelPartnerRate, $this> */
    public function rates(): HasMany
    {
        return $this->hasMany(ChannelPartnerRate::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** @return HasMany<PartnerCommission, $this> */
    public function commissions(): HasMany
    {
        return $this->hasMany(PartnerCommission::class);
    }

    public function label(): string
    {
        return $this->name.($this->firm ? " ({$this->firm})" : '');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('partners')->logOnly(['name', 'firm', 'phone', 'email', 'rera_number', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /** @return array<int, string> active brokers, for a list to choose from */
    public static function choices(): array
    {
        return self::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (self $partner) => [$partner->id => $partner->label()])->all();
    }
}
