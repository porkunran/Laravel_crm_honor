<?php

namespace App\Rules;

use App\Enums\CommissionType;
use App\Enums\ProjectStatus;
use App\Models\Project;
use Illuminate\Validation\Rule;

final class ProjectRules
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, list<mixed>>
     */
    public static function rules(?Project $project = null, array $data = []): array
    {
        $statuses = array_keys(ProjectStatus::choices());

        return [
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('projects', 'name')->ignore($project)],
            'locality_id' => ['required', 'integer', Rule::exists('localities', 'id')->whereNull('deleted_at')],
            'status' => ['required', Rule::in($project ? [...$statuses, $project->status->value] : $statuses)],
            'address' => ['nullable', 'string', 'max:255'],
            'possession_on' => ['nullable', 'date_format:Y-m-d'],
            'rera_number' => ['nullable', 'string', 'max:50'],
            'commission_type' => ['nullable', Rule::enum(CommissionType::class)],
            'commission_value' => self::commission($data['commission_type'] ?? null),
            'team_ids' => ['array'],
            'team_ids.*' => ['integer', Rule::exists('users', 'id')->where('is_active', true)->whereNull('deleted_at')],
        ];
    }

    /**
     * A percentage up to 10, or a fixed amount in rupees.
     *
     * @return list<mixed>
     */
    public static function commission(?string $type): array
    {
        return match ($type) {
            'percent' => ['required', 'numeric', 'between:0.1,10', 'decimal:0,2'],
            'fixed' => ['required', new BudgetAmount(1_000, 5_000_000)],
            default => ['nullable'],
        };
    }

    /**
     * What the project's payment plan template needs, for each stage.
     *
     * @return array<string, list<mixed>>
     */
    public static function plan(): array
    {
        return [
            'plan' => ['required', 'array', 'max:30'],
            'plan.*.title' => ['required', 'string', 'max:100'],
            'plan.*.percent' => ['required', 'numeric', 'between:0.01,100', 'decimal:0,2'],
            'plan.*.days' => ['nullable', 'integer', 'between:0,3650'],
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
            'address.*' => 'Shorten the address to 255 characters',
            'possession_on.*' => 'Pick a date',
            'rera_number.*' => 'Shorten the RERA number to 50 characters',
            'commission_type.*' => 'Choose how brokers are paid',
            'commission_value.required' => 'Enter the commission',
            'commission_value.numeric' => 'Enter a percentage from 0.1 to 10',
            'commission_value.between' => 'Enter a percentage from 0.1 to 10',
            'commission_value.decimal' => 'Enter a percentage from 0.1 to 10',
            'plan.*.title.*' => 'Name this stage',
            'plan.*.percent.*' => 'Enter a percentage up to 100',
            'plan.*.days.*' => 'Enter days from booking, or leave it empty',
        ];
    }
}
