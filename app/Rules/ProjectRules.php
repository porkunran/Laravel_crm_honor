<?php

namespace App\Rules;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Illuminate\Validation\Rule;

final class ProjectRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?Project $project = null): array
    {
        $statuses = array_keys(ProjectStatus::choices());

        return [
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('projects', 'name')->ignore($project)],
            'locality_id' => ['required', 'integer', Rule::exists('localities', 'id')->whereNull('deleted_at')],
            'status' => ['required', Rule::in($project ? [...$statuses, $project->status->value] : $statuses)],
            'team_ids' => ['array'],
            'team_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'name.unique' => 'A project with this name already exists',
            'name.*' => 'Enter a project name of 2 to 100 characters',
            'locality_id.*' => 'Choose the location from the list',
            'status.*' => 'Choose a status',
            'team_ids.*' => 'Choose people from the list',
        ];
    }
}
