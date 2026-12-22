<?php

namespace App\Models;

use App\Enums\PermissionName;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A person who enquired once. Kept for good; leads come and go.
 *
 * @property int $id
 * @property string $name
 * @property string $primary_phone
 * @property string|null $email
 * @property int|null $owner_id
 * @property CarbonImmutable|null $do_not_contact_at
 * @property CarbonImmutable|null $erased_at
 * @property CarbonImmutable $created_at
 * @property-read User|null $owner
 */
#[Fillable(['name', 'primary_phone', 'email', 'owner_id', 'do_not_contact_at'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'do_not_contact_at' => 'immutable_datetime',
            'erased_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** @return HasMany<CustomerRequirement, $this> */
    public function requirements(): HasMany
    {
        return $this->hasMany(CustomerRequirement::class);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /** @return HasMany<CustomFieldValue, $this> */
    public function customFieldValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /** @return HasMany<WhatsAppMessage, $this> */
    public function whatsAppMessages(): HasMany
    {
        return $this->hasMany(WhatsAppMessage::class);
    }

    public function agreedToWhatsApp(): bool
    {
        return $this->consents()->where('channel', Consent::WHATSAPP)->whereNull('withdrawn_at')->exists();
    }

    /** WhatsApp lets us write freely for 24 hours after the customer's last message. */
    public function whatsAppWindowOpen(): bool
    {
        return $this->whatsAppMessages()->where('direction', WhatsAppMessage::IN)->where('created_at', '>', now()->subDay())->exists();
    }

    /**
     * Customers this person may read: their own, and anyone they (or their team) have a lead with.
     *
     * @param  Builder<Customer>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->can(PermissionName::ManageUsers->value)) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->whereIn('owner_id', User::withTrashed()->visibleTo($viewer)->select('id'))
            ->orWhereIn('id', Lead::query()->visibleTo($viewer)->select('customer_id')));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('customers')->logOnly(['name', 'primary_phone', 'email', 'do_not_contact_at'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
