<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use App\Enums\FollowUpStatus;
use App\Enums\PermissionName;
use App\Enums\SystemStage;
use App\Enums\UnitStatus;
use App\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use Database\Factories\LeadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One opportunity: a customer interested in one project (or none in particular yet).
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $project_id
 * @property int|null $requirement_id
 * @property int|null $previous_lead_id
 * @property bool $project_unknown
 * @property bool $is_history from the old CRM: how fast and how often they were called is not known
 * @property int $source_id
 * @property string|null $form_name
 * @property int|null $campaign_id
 * @property int|null $channel_partner_id
 * @property CarbonImmutable|null $partner_registered_at
 * @property int|null $owner_id
 * @property int|null $created_by
 * @property int $stage_id
 * @property int|null $call_status_id
 * @property int $missed_calls
 * @property bool $is_high_priority
 * @property string|null $message
 * @property CarbonImmutable|null $stage_changed_at
 * @property CarbonImmutable|null $first_response_due_at
 * @property CarbonImmutable|null $first_contacted_at
 * @property CarbonImmutable|null $last_activity_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_from_stage_id
 * @property int|null $lost_reason_id
 * @property int|null $disqualify_reason_id
 * @property CarbonImmutable $created_at
 * @property-read string $code
 * @property-read Customer $customer
 * @property-read Project|null $project
 * @property-read CustomerRequirement|null $requirement
 * @property-read Lead|null $previousLead
 * @property-read LeadSource $source
 * @property-read User|null $owner
 * @property-read MasterDataOption $stage
 * @property-read MasterDataOption|null $callStatus
 * @property-read MasterDataOption|null $lostReason
 * @property-read MasterDataOption|null $disqualifyReason
 * @property-read FollowUp|null $nextFollowUp
 * @property-read Booking|null $booking
 * @property-read ChannelPartner|null $channelPartner
 * @property-read Campaign|null $campaign
 * @property-read SiteVisit|null $nextVisit
 * @property-read PartnerClaim|null $pendingClaim
 * @property-read Collection<int, PartnerClaim> $partnerClaims
 */
#[Fillable(['customer_id', 'project_id', 'requirement_id', 'project_unknown', 'previous_lead_id', 'source_id', 'form_name', 'campaign_id', 'channel_partner_id', 'partner_registered_at', 'owner_id', 'created_by', 'stage_id', 'call_status_id', 'missed_calls', 'is_high_priority', 'message', 'stage_changed_at', 'first_response_due_at', 'first_response_escalates_at', 'first_response_alerted_at', 'first_response_escalated_at', 'first_contacted_at', 'last_activity_at', 'closed_at', 'closed_from_stage_id', 'lost_reason_id', 'disqualify_reason_id'])]
class Lead extends Model
{
    /** @use HasFactory<LeadFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = ['missed_calls' => 0, 'is_high_priority' => false, 'project_unknown' => false, 'is_history' => false];

    protected function casts(): array
    {
        return [
            'is_high_priority' => 'boolean',
            'project_unknown' => 'boolean',
            'is_history' => 'boolean',
            'missed_calls' => 'integer',
            'partner_registered_at' => 'immutable_datetime',
            'stage_changed_at' => 'immutable_datetime',
            'first_response_due_at' => 'immutable_datetime',
            'first_response_escalates_at' => 'immutable_datetime',
            'first_response_alerted_at' => 'immutable_datetime',
            'first_response_escalated_at' => 'immutable_datetime',
            'first_contacted_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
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

    /** @return BelongsTo<CustomerRequirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(CustomerRequirement::class, 'requirement_id');
    }

    /** @return BelongsTo<Lead, $this> */
    public function previousLead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'previous_lead_id');
    }

    /** @return BelongsTo<LeadSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(LeadSource::class, 'source_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id')->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'stage_id')->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function callStatus(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'call_status_id')->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function lostReason(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'lost_reason_id')->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function disqualifyReason(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'disqualify_reason_id')->withTrashed();
    }

    /** @return HasMany<FollowUp, $this> */
    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    /** @return HasOne<FollowUp, $this> */
    public function nextFollowUp(): HasOne
    {
        return $this->hasOne(FollowUp::class)->where('status', FollowUpStatus::Open);
    }

    /** @return HasOne<Booking, $this> */
    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class);
    }

    /** @return BelongsTo<ChannelPartner, $this> */
    public function channelPartner(): BelongsTo
    {
        return $this->belongsTo(ChannelPartner::class)->withTrashed();
    }

    /** @return BelongsTo<Campaign, $this> */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class)->withTrashed();
    }

    /** @return HasMany<PartnerClaim, $this> */
    public function partnerClaims(): HasMany
    {
        return $this->hasMany(PartnerClaim::class);
    }

    /** @return HasOne<PartnerClaim, $this> */
    public function pendingClaim(): HasOne
    {
        return $this->hasOne(PartnerClaim::class)->where('status', ClaimStatus::Pending);
    }

    /** @return HasMany<SiteVisit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(SiteVisit::class);
    }

    /** @return HasOne<SiteVisit, $this> */
    public function nextVisit(): HasOne
    {
        return $this->hasOne(SiteVisit::class)->where('status', VisitStatus::Scheduled);
    }

    /** @return HasMany<Unit, $this> */
    public function blockedUnits(): HasMany
    {
        return $this->hasMany(Unit::class, 'blocked_for_lead_id')->where('status', UnitStatus::Blocked);
    }

    /** @return HasMany<CustomFieldValue, $this> */
    public function customFieldValues(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** @return HasMany<LeadStatusChange, $this> */
    public function statusHistory(): HasMany
    {
        return $this->hasMany(LeadStatusChange::class);
    }

    /** @return HasMany<LeadAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(LeadAssignment::class);
    }

    /** @return Attribute<string, never> */
    protected function code(): Attribute
    {
        return Attribute::get(fn (): string => self::codeFor($this->id));
    }

    public static function codeFor(int $id): string
    {
        return sprintf('L-%04d', $id);
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /** A broker brought this lead, but nobody has said which one. A refused or waiting claim does name them. */
    public function missingBroker(): bool
    {
        return $this->isOpen() && $this->channel_partner_id === null && $this->source->system_key === LeadSource::CHANNEL_PARTNER && $this->partnerClaims->isEmpty();
    }

    /**
     * What still has to be asked. Leads typed in always have these; ones that arrive by themselves may not.
     *
     * @return list<string>
     */
    public function missingDetails(): array
    {
        return $this->isOpen() ? array_keys(array_filter([
            'broker' => $this->missingBroker(),
            'project' => $this->project_unknown && $this->project_id === null,
            'budget' => ! $this->requirement?->budget_min && ! $this->requirement?->budget_max,
        ])) : [];
    }

    public function projectName(): string
    {
        return $this->project->name ?? 'Any project';
    }

    /** "RNR 2" for the second missed call in a row; otherwise the status as named in Lists. */
    public function callStatusLabel(): ?string
    {
        return $this->callStatus ? $this->callStatus->label.($this->callStatus->system_key === 'call_status.rnr' ? " {$this->missed_calls}" : '') : null;
    }

    public function closeReason(): ?string
    {
        return $this->lostReason->label ?? $this->disqualifyReason->label ?? null;
    }

    public function isStale(int $days): bool
    {
        return $this->isOpen()
            && $this->last_activity_at?->lt(now()->subDays($days))
            && ! ($this->callStatus?->system_key === 'call_status.future_prospect' && $this->nextFollowUp?->due_at->isFuture());
    }

    /**
     * The leads this person works or manages: own, their team's, and for managers those without an owner.
     *
     * @param  Builder<Lead>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->can(PermissionName::ManageUsers->value)) {
            return;
        }

        $query->where(function (Builder $query) use ($viewer) {
            $query->whereIn('leads.owner_id', User::withTrashed()->visibleTo($viewer)->select('id'));

            if ($viewer->can(PermissionName::ViewTeam->value)) {
                $query->orWhereNull('leads.owner_id');
            }
        });
    }

    /** @param  Builder<Lead>  $query */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('leads.closed_at');
    }

    /** @param  Builder<Lead>  $query */
    #[Scope]
    protected function withMeaning(Builder $query, SystemStage ...$meanings): void
    {
        $query->whereIn('leads.stage_id', MasterDataOption::withTrashed()->whereIn('system_meaning', $meanings)->select('id'));
    }

    /**
     * No activity for the set number of days. Future prospects wait for their revisit date.
     *
     * @param  Builder<Lead>  $query
     */
    #[Scope]
    protected function stale(Builder $query, int $days): void
    {
        $query->whereNull('leads.closed_at')->where('leads.last_activity_at', '<', now()->subDays($days))
            ->whereNot(fn (Builder $query) => $query
                ->whereHas('callStatus', fn (Builder $query) => $query->where('system_key', 'call_status.future_prospect'))
                ->whereHas('nextFollowUp', fn (Builder $query) => $query->where('due_at', '>', now())));
    }

    /**
     * New leads nobody has called or messaged within the first-response time.
     *
     * @param  Builder<Lead>  $query
     */
    #[Scope]
    protected function notContactedInTime(Builder $query): void
    {
        $query->whereNull('leads.closed_at')->whereNull('leads.first_contacted_at')->where('leads.first_response_due_at', '<=', now());
    }
}
