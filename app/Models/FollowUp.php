<?php

namespace App\Models;

use App\Enums\FollowUpStatus;
use App\Enums\FollowUpType;
use App\Enums\PermissionName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A planned next step. Never edited once closed: moving it closes this row and opens the next.
 *
 * @property int $id
 * @property int $lead_id
 * @property int $customer_id
 * @property int|null $assigned_to
 * @property int|null $created_by
 * @property int|null $previous_id
 * @property FollowUpType $type
 * @property string $title
 * @property CarbonImmutable $due_at
 * @property FollowUpStatus $status
 * @property int $move_count
 * @property CarbonImmutable|null $closed_at
 * @property int|null $closed_by
 * @property string|null $outcome
 * @property-read Lead $lead
 * @property-read Customer $customer
 * @property-read User|null $assignee
 */
#[Fillable(['lead_id', 'customer_id', 'assigned_to', 'created_by', 'previous_id', 'type', 'title', 'due_at', 'status', 'move_count', 'closed_at', 'closed_by', 'outcome', 'reminded_at', 'overdue_alerted_at', 'overdue_escalated_at'])]
class FollowUp extends Model
{
    use SoftDeletes;

    protected $attributes = ['status' => 'open', 'move_count' => 0];

    protected function casts(): array
    {
        return [
            'type' => FollowUpType::class,
            'status' => FollowUpStatus::class,
            'due_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
            'overdue_alerted_at' => 'immutable_datetime',
            'overdue_escalated_at' => 'immutable_datetime',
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

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function isOverdue(): bool
    {
        return $this->status === FollowUpStatus::Open && $this->due_at->isPast();
    }

    /**
     * Follow-ups given to this person or their team, plus those on leads they work.
     *
     * @param  Builder<FollowUp>  $query
     */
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
