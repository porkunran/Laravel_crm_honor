<?php

namespace App\Models;

use App\Enums\PermissionName;
use App\Enums\PickupKind;
use App\Enums\VisitStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One planned or past visit. While it is ahead, the lead's next action (follow_up_id) stands for it.
 *
 * @property int $id
 * @property int $lead_id
 * @property int $customer_id
 * @property int|null $project_id
 * @property int|null $follow_up_id
 * @property int|null $assigned_to
 * @property CarbonImmutable $scheduled_at
 * @property VisitStatus $status
 * @property int $visitors
 * @property PickupKind $pickup
 * @property string|null $pickup_address
 * @property string|null $note
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $checked_in_at
 * @property string|null $check_in_latitude
 * @property string|null $check_in_longitude
 * @property CarbonImmutable|null $closed_at
 * @property string|null $close_note
 * @property CarbonImmutable|null $day_reminder_at
 * @property CarbonImmutable|null $hours_reminder_at
 * @property CarbonImmutable $created_at
 * @property-read Lead $lead
 * @property-read Customer $customer
 * @property-read Project|null $project
 * @property-read FollowUp|null $followUp
 * @property-read User|null $assignee
 * @property-read VisitFeedback|null $feedback
 */
#[Fillable(['lead_id', 'customer_id', 'project_id', 'follow_up_id', 'assigned_to', 'created_by', 'scheduled_at', 'status', 'visitors', 'pickup', 'pickup_address', 'note', 'confirmed_at', 'checked_in_at', 'check_in_latitude', 'check_in_longitude', 'closed_at', 'close_note', 'day_reminder_at', 'hours_reminder_at'])]
class SiteVisit extends Model
{
    use SoftDeletes;

    protected $attributes = ['status' => 'scheduled', 'visitors' => 1, 'pickup' => 'own'];

    protected function casts(): array
    {
        return [
            'status' => VisitStatus::class,
            'pickup' => PickupKind::class,
            'scheduled_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'checked_in_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'day_reminder_at' => 'immutable_datetime',
            'hours_reminder_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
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

    /** @return BelongsTo<FollowUp, $this> */
    public function followUp(): BelongsTo
    {
        return $this->belongsTo(FollowUp::class);
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    /** @return HasOne<VisitFeedback, $this> */
    public function feedback(): HasOne
    {
        return $this->hasOne(VisitFeedback::class);
    }

    public function projectName(): string
    {
        return $this->project->name ?? 'Project to be chosen';
    }

    public function isOpen(): bool
    {
        return $this->status === VisitStatus::Scheduled;
    }

    /** Planned, or moved to this time, less than this many hours before it starts. */
    public function updatedInside(int $hours): bool
    {
        return ($this->followUp()->value('created_at') ?? $this->created_at)->gt($this->scheduled_at->subHours($hours));
    }

    /** The time has passed and nobody has said what happened. */
    public function needsFeedback(): bool
    {
        return $this->isOpen() && $this->scheduled_at->isPast();
    }

    /** @param  Builder<SiteVisit>  $query */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        if ($viewer->can(PermissionName::ManageUsers->value)) {
            return;
        }

        $query->where(function (Builder $query) use ($viewer) {
            $query->whereIn('assigned_to', User::withTrashed()->visibleTo($viewer)->select('id'));

            if ($viewer->can(PermissionName::ViewTeam->value)) {
                $query->orWhereNull('assigned_to');
            }
        });
    }
}
