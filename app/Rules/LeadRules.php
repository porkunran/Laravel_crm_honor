<?php

namespace App\Rules;

use App\Enums\ProjectStatus;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** The Add lead form: name, mobile, source, project, a budget and the first follow-up are needed. */
final class LeadRules
{
    /** "Any / not sure" is a real answer, so it differs from leaving the project blank. */
    public const ANY_PROJECT = 'any';

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, list<mixed>>
     */
    public static function rules(array $data): array
    {
        $requirement = RequirementRules::rules($data);

        return CustomerRules::rules() + [
            'source_id' => ['required', 'integer', Rule::exists('lead_sources', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'project_id' => ['required', function (string $attribute, mixed $value, Closure $fail) {
                if ($value !== self::ANY_PROJECT && ! self::projectIsOpen()->where('id', $value)->exists()) {
                    $fail('Choose a project, or "Any / not sure"');
                }
            }],
            'message' => ['nullable', 'string', 'max:2000'],
        ] + array_intersect_key($requirement, array_flip(['bhk', 'budget_min', 'budget_max', 'locality_ids', 'locality_ids.*']));
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return CustomerRules::messages() + RequirementRules::messages() + [
            'source_id.*' => 'Choose where this lead came from',
            'project_id.required' => 'Choose a project, or "Any / not sure"',
            'message.max' => 'Shorten the note to 2,000 characters',
        ];
    }

    private static function projectIsOpen(): Builder
    {
        return DB::table('projects')->whereNull('deleted_at')
            ->whereIn('status', collect(ProjectStatus::cases())->filter->takesEnquiries()->pluck('value'));
    }
}
