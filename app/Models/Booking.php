<?php

namespace App\Models;

use App\Enums\BadgeColour;
use App\Enums\PermissionName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property int $lead_id
 * @property int $customer_id
 * @property int $project_id
 * @property int|null $unit_id
 * @property int $booked_by
 * @property string $unit_label
 * @property int $agreement_value
 * @property int $booking_amount
 * @property CarbonImmutable $booked_on
 * @property CarbonImmutable|null $agreement_on
 * @property CarbonImmutable|null $registered_on
 * @property string|null $registration_office
 * @property string|null $registration_number
 * @property CarbonImmutable|null $handed_over_on
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int|null $refund_amount
 * @property CarbonImmutable|null $refunded_on
 * @property-read string $code
 * @property-read Lead $lead
 * @property-read Customer $customer
 * @property-read Project $project
 * @property-read Unit|null $unit
 * @property-read User $booker
 * @property-read Loan|null $loan
 * @property-read PartnerCommission|null $commission
 */
#[Fillable(['lead_id', 'customer_id', 'project_id', 'unit_id', 'booked_by', 'unit_label', 'agreement_value', 'booking_amount', 'booked_on', 'agreement_on', 'registered_on', 'registration_office', 'registration_number', 'handed_over_on', 'cancelled_at', 'cancelled_by', 'cancel_reason', 'refund_amount', 'refunded_on'])]
class Booking extends Model
{
    use LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'booked_on' => 'immutable_date',
            'agreement_on' => 'immutable_date',
            'registered_on' => 'immutable_date',
            'handed_over_on' => 'immutable_date',
            'cancelled_at' => 'immutable_datetime',
            'refunded_on' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function booker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by')->withTrashed();
    }

    /** @return HasMany<BookingApplicant, $this> */
    public function applicants(): HasMany
    {
        return $this->hasMany(BookingApplicant::class)->orderByDesc('is_primary')->orderBy('id');
    }

    /** @return HasMany<PaymentMilestone, $this> */
    public function milestones(): HasMany
    {
        return $this->hasMany(PaymentMilestone::class)->orderBy('sort_order');
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('paid_on')->orderByDesc('id');
    }

    /** @return HasOne<Loan, $this> */
    public function loan(): HasOne
    {
        return $this->hasOne(Loan::class);
    }

    /** @return HasMany<BookingDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(BookingDocument::class)->orderBy('id');
    }

    /** @return HasOne<PartnerCommission, $this> */
    public function commission(): HasOne
    {
        return $this->hasOne(PartnerCommission::class);
    }

    /** @return Attribute<string, never> */
    protected function code(): Attribute
    {
        return Attribute::get(fn (): string => self::codeFor($this->id));
    }

    public static function codeFor(int $id): string
    {
        return sprintf('BK-%04d', $id);
    }

    public function isActive(): bool
    {
        return $this->cancelled_at === null;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'Cancelled',
            $this->handed_over_on !== null => 'Handed over',
            $this->registered_on !== null => 'Registered',
            $this->agreement_on !== null => 'Agreement signed',
            default => 'Booked',
        };
    }

    public function statusColour(): BadgeColour
    {
        return $this->cancelled_at ? BadgeColour::Danger : BadgeColour::Success;
    }

    /**
     * Bookings of the leads this person works; the CRM team (who may open documents) sees all.
     *
     * @param  Builder<Booking>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        if (! $viewer->can(PermissionName::ManageBookingDocuments->value)) {
            $query->whereIn('bookings.lead_id', Lead::query()->visibleTo($viewer)->select('id'));
        }
    }

    /** @param  Builder<Booking>  $query */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('bookings.cancelled_at');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('bookings')->logOnly(['unit_label', 'agreement_value', 'booking_amount', 'booked_on', 'agreement_on', 'registered_on', 'registration_number', 'handed_over_on', 'cancelled_at', 'cancel_reason', 'refund_amount', 'refunded_on'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
