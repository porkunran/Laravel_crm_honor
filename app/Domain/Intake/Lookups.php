<?php

namespace App\Domain\Intake;

use App\Models\LeadSource;
use App\Models\Locality;
use App\Models\Project;
use App\Models\ProjectAlias;
use App\Models\User;
use Illuminate\Support\Collection;

/** Finds projects, locations, sources and people by the names used in files, forms and emails. Loaded once per instance. */
final class Lookups
{
    /** @var Collection<int, Project>|null */
    private ?Collection $projects = null;

    /** @var array<string, int>|null */
    private ?array $projectKeys = null;

    /** @var array<int, string>|null */
    private ?array $localities = null;

    /** @var array<string, int>|null */
    private ?array $localityKeys = null;

    /** @var array<int, string>|null */
    private ?array $sources = null;

    /** @return Collection<int, Project> by id; drafts are not offered */
    public function projects(): Collection
    {
        return $this->projects ??= Project::query()->where('is_draft', false)->get()->keyBy('id');
    }

    public function project(?string $name): ?Project
    {
        $id = $this->projectKeys()[NameMatcher::key($name)] ?? null;

        return $id ? $this->projects()->get($id) : null;
    }

    /** The project mentioned anywhere in a listing title or message; the longest name wins ("Skyline OMR Phase 2"). */
    public function projectIn(?string $text): ?Project
    {
        $text = NameMatcher::key($text);
        $keys = array_filter(array_keys($this->projectKeys()), fn (int|string $key) => mb_strlen((string) $key) >= 4 && str_contains($text, (string) $key));
        usort($keys, fn (int|string $a, int|string $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));

        return $keys ? $this->projects()->get($this->projectKeys()[$keys[0]]) : null;
    }

    public function locality(?string $name): ?int
    {
        $this->localities();

        return $this->localityKeys[NameMatcher::key($name)] ?? null;
    }

    /** @return array<int, string> */
    public function localities(): array
    {
        if ($this->localities === null) {
            $this->localities = [];
            $this->localityKeys = [];

            // Localities after corridors, so a name both use means the smaller area.
            foreach (Locality::query()->where('is_active', true)->orderByRaw('parent_id is not null')->get() as $locality) {
                $this->localities[$locality->id] = $locality->name;

                foreach ([...($locality->aliases ?? []), $locality->name] as $name) {
                    $this->localityKeys[NameMatcher::key($name)] = $locality->id;
                }
            }
        }

        return $this->localities;
    }

    /** @return array<int, string> */
    public function sources(): array
    {
        return $this->sources ??= LeadSource::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all();
    }

    public function source(?string $name): ?int
    {
        return self::find($name, $this->sources());
    }

    /** @param  array<int, string>  $names */
    public static function find(?string $name, array $names): ?int
    {
        $key = NameMatcher::key($name);

        foreach ($names as $id => $candidate) {
            if ($key !== '' && NameMatcher::key($candidate) === $key) {
                return $id;
            }
        }

        return null;
    }

    /** @return Collection<int, User> the active people this person can give leads to */
    public static function people(User $viewer): Collection
    {
        return User::query()->visibleTo($viewer)->where('is_active', true)->orderBy('name')->get();
    }

    /** @return array<string, int> */
    private function projectKeys(): array
    {
        if ($this->projectKeys === null) {
            $aliases = ProjectAlias::query()->whereIn('project_id', $this->projects()->keys())->pluck('project_id', 'alias_key')->all();
            $this->projectKeys = $this->projects()->mapWithKeys(fn (Project $project) => [NameMatcher::key($project->name) => $project->id])->all() + $aliases;
        }

        return $this->projectKeys;
    }
}
