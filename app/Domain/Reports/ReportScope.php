<?php

namespace App\Domain\Reports;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Whose numbers, narrowed by the filters. The same people a person's lists show: executives themselves, managers their team and what has no owner, admins everyone. */
final readonly class ReportScope
{
    /**
     * @param  list<int>|null  $userIds  null for the whole company
     * @param  int|null  $projectId  0 for records without one; the same for a person
     */
    private function __construct(public ?array $userIds, public bool $withUnassigned, public ?int $projectId, public ?int $sourceId, public ?int $personId) {}

    public static function for(User $viewer, ?int $projectId = null, ?int $sourceId = null, ?int $personId = null): self
    {
        if ($viewer->can(PermissionName::ManageUsers->value)) {
            return new self(null, true, $projectId, $sourceId, $personId);
        }

        /** @var list<int> $ids */
        $ids = User::withTrashed()->visibleTo($viewer)->pluck('id')->all();

        return new self($ids, $viewer->can(PermissionName::ViewTeam->value), $projectId, $sourceId, $personId);
    }

    public static function company(?int $projectId = null): self
    {
        return new self(null, true, $projectId, null, null);
    }

    /** @param  array{user_id: int|null, source_id: int|null, project_id: int|null}  $row */
    public function allows(array $row): bool
    {
        return ($this->userIds === null || ($row['user_id'] === null ? $this->withUnassigned : in_array($row['user_id'], $this->userIds, true)))
            && ($this->personId === null || ($row['user_id'] ?? 0) === $this->personId)
            && ($this->projectId === null || ($row['project_id'] ?? 0) === $this->projectId)
            && ($this->sourceId === null || $row['source_id'] === $this->sourceId);
    }

    /** @param  Builder<covariant \Illuminate\Database\Eloquent\Model>|\Illuminate\Database\Query\Builder  $query */
    public function apply(Builder|\Illuminate\Database\Query\Builder $query, string $user, string $source, string $project): void
    {
        if ($this->userIds !== null) {
            $query->where(fn ($query) => $query->whereIn($user, $this->userIds)->when($this->withUnassigned, fn ($query) => $query->orWhereNull($user)));
        }

        foreach ([[$user, $this->personId], [$project, $this->projectId], [$source, $this->sourceId]] as [$column, $id]) {
            $query->when($id !== null, fn ($query) => $id === 0 ? $query->whereNull($column) : $query->where($column, $id));
        }
    }
}
