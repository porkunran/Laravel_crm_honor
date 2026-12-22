<?php

namespace App\Models;

use App\Enums\IntegrationKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One connected lead source. Its keys and passwords are stored encrypted and never shown again.
 *
 * @property int $id
 * @property IntegrationKind $kind
 * @property bool $is_enabled
 * @property array<string, string>|null $credentials
 * @property array<string, mixed>|null $settings
 * @property CarbonImmutable|null $connected_at
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $last_event_at
 * @property string|null $last_error
 * @property CarbonImmutable|null $last_error_at
 * @property-read User|null $connector
 */
#[Fillable(['kind', 'is_enabled', 'credentials', 'settings', 'connected_at', 'connected_by', 'last_checked_at', 'last_event_at', 'last_error', 'last_error_at'])]
class Integration extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'kind' => IntegrationKind::class,
            'is_enabled' => 'boolean',
            'credentials' => 'encrypted:array',
            'settings' => 'array',
            'connected_at' => 'immutable_datetime',
            'last_checked_at' => 'immutable_datetime',
            'last_event_at' => 'immutable_datetime',
            'last_error_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function connector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'connected_by')->withTrashed();
    }

    /** @return HasMany<LeadForm, $this> */
    public function forms(): HasMany
    {
        return $this->hasMany(LeadForm::class);
    }

    /** @return HasMany<InboundEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(InboundEvent::class);
    }

    public static function of(IntegrationKind $kind): self
    {
        return self::query()->firstOrCreate(['kind' => $kind]);
    }

    /** The integration when it is switched on; null means nothing may be sent or received. */
    public static function enabled(IntegrationKind $kind): ?self
    {
        return self::query()->where('kind', $kind)->where('is_enabled', true)->first();
    }

    public function credential(string $key): string
    {
        return (string) ($this->credentials[$key] ?? '');
    }

    public function setting(string $key, string $default = ''): string
    {
        return (string) ($this->settings[$key] ?? $default);
    }

    public function hasProblem(): bool
    {
        return $this->is_enabled && $this->last_error !== null;
    }
}
