<?php

namespace App\Domain\Imports;

use App\Domain\Intake\Lookups;
use App\Domain\Intake\NameMatcher;
use App\Domain\Support\MasterData;
use App\Enums\SystemStage;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What the names of the old CRM are here: its statuses, lost reasons, people, sources and projects. A name we also use
 * needs no choice, except a status, which is always confirmed by a person.
 */
final class OldNames
{
    /** The columns with names, as they are shown. */
    public const LISTS = ['status' => 'Statuses', 'lost_reason' => 'Lost reasons', 'owner' => 'People', 'source' => 'Sources', 'project' => 'Projects'];

    /** Chosen for a person or project we don't have. */
    public const NONE = 0;

    private readonly Lookups $lookups;

    /** @var array<string, Collection<int, MasterDataOption>> */
    private array $masterChoices = [];

    /** @var Collection<int, User>|null */
    private ?Collection $people = null;

    /** @param  array<string, array<int|string, mixed>>  $chosen  by list, then by the key of the old name */
    public function __construct(private readonly User $importer, private readonly MasterData $masterData, private readonly array $chosen = [])
    {
        $this->lookups = new Lookups;
    }

    /** @return array<int, string> what an old name can become */
    public function options(string $list): array
    {
        return match ($list) {
            'owner' => $this->people()->map(fn (User $user) => $user->name.($this->sharesName($user) ? " ({$user->email})" : '').($user->is_active ? '' : ' (left)'))->all() + [self::NONE => 'No owner'],
            'source' => $this->lookups->sources(),
            'project' => $this->lookups->projects()->map(fn (Project $project) => $project->name)->sort()->all() + [self::NONE => 'No project'],
            default => $this->master($list)->map(fn (MasterDataOption $option) => $option->label)->all(),
        };
    }

    /** The one entry here with exactly this name. */
    public function known(string $list, string $name): ?int
    {
        if ($list === 'project') {
            return $this->lookups->project($name)?->id;
        }

        if ($list === 'owner') {
            $found = $this->people()->filter(fn (User $user) => $user->email === Str::lower($name) || NameMatcher::key($user->name) === NameMatcher::key($name));

            return $found->count() === 1 ? $found->first()?->id : null;
        }

        return Lookups::find($name, $this->options($list));
    }

    /** @return int|null null when nobody has said yet what it is */
    public function id(string $list, string $name): ?int
    {
        $chosen = $this->chosen[$list][NameMatcher::key($name)] ?? null;

        return is_numeric($chosen) && array_key_exists((int) $chosen, $this->options($list)) ? (int) $chosen : $this->known($list, $name);
    }

    /** @return array{stage: MasterDataOption, call_status: MasterDataOption|null, reason: MasterDataOption|null}|null */
    public function status(string $name): ?array
    {
        $chosen = $this->chosen['status'][NameMatcher::key($name)] ?? null;
        $stage = is_array($chosen) ? $this->master('stage')->get((int) ($chosen['stage'] ?? 0)) : null;
        $reasons = match ($stage?->system_meaning) {
            SystemStage::Lost => 'lost_reason',
            SystemStage::Disqualified => 'disqualify_reason',
            default => null,
        };
        $reason = $reasons ? $this->master($reasons)->get((int) ($chosen['reason'] ?? 0)) : null;

        return $stage === null || ($reasons && $reason === null) ? null
            : ['stage' => $stage, 'call_status' => $stage->system_meaning?->isOpen() ? $this->master('call_status')->get((int) ($chosen['call_status'] ?? 0)) : null, 'reason' => $reason];
    }

    public function user(int $id): ?User
    {
        return $this->people()->get($id);
    }

    /**
     * The names in the file somebody has to decide about, with how many rows use each, and what we think they are.
     *
     * @param  array<int, list<string>>  $rows
     * @param  array<string, int|null>  $columns
     * @return array<string, list<array{name: string, rows: int, choice: array<string, int|string>}>>
     */
    public function toDecide(array $rows, array $columns): array
    {
        $found = [];

        foreach (array_keys(self::LISTS) as $list) {
            $column = $columns[$list] ?? null;
            $names = [];

            foreach ($column === null ? [] : $rows as $cells) {
                $name = $cells[$column] ?? '';
                $key = NameMatcher::key($name);
                $names[$key] = ['name' => $names[$key]['name'] ?? $name, 'rows' => ($names[$key]['rows'] ?? 0) + 1];
            }

            // Without a status or source a lead can't be placed; the other columns may be empty.
            $names = array_filter($names, fn (array $entry, int|string $key) => ($key !== '' || in_array($list, ['status', 'source'], true)) && ($list === 'status' || $this->known($list, $entry['name']) === null), ARRAY_FILTER_USE_BOTH);
            uasort($names, fn (array $a, array $b) => $b['rows'] <=> $a['rows']);
            $found[$list] = array_values(array_map(fn (array $entry) => $entry + ['choice' => $list === 'status' ? $this->statusChoice($entry['name']) : ['to' => $this->id($list, $entry['name']) ?? '']], $names));
        }

        return array_filter($found);
    }

    /** @return array{stage: int|string, call_status: int|string, reason: int|string} */
    private function statusChoice(string $name): array
    {
        if ($saved = $this->status($name)) {
            return ['stage' => $saved['stage']->id, 'call_status' => $saved['call_status']->id ?? '', 'reason' => $saved['reason']->id ?? ''];
        }

        $guess = OldStatusGuess::for($name);
        $id = fn (?string $key) => $key ? $this->masterData->option($key)->id : '';
        $same = Lookups::find($name, $this->options('stage'));

        return ['stage' => $same ?? $id($guess['stage'] ?? null), 'call_status' => $same ? '' : $id($guess['call_status'] ?? null), 'reason' => $same ? '' : $id($guess['reason'] ?? null)];
    }

    /** @return Collection<int, MasterDataOption> */
    private function master(string $group): Collection
    {
        return $this->masterChoices[$group] ??= $this->masterData->choices($group)->keyBy('id');
    }

    /** @return Collection<int, User> also those who left: their old leads stay theirs */
    private function people(): Collection
    {
        return $this->people ??= User::query()->visibleTo($this->importer)->orderByDesc('is_active')->orderBy('name')->get()->keyBy('id');
    }

    private function sharesName(User $user): bool
    {
        return $this->people()->contains(fn (User $other) => $other->isNot($user) && NameMatcher::key($other->name) === NameMatcher::key($user->name));
    }
}
