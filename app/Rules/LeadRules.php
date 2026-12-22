<?php

namespace App\Rules;

use App\Enums\ProjectStatus;
use App\Models\LeadSource;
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
            'channel_partner_id' => [Rule::requiredIf(self::isBrokerSource($data['source_id'] ?? null)), ...self::broker()],
            'message' => ['nullable', 'string', 'max:2000'],
        ] + array_intersect_key($requirement, array_flip(['bhk', 'budget_min', 'budget_max', 'locality_ids', 'locality_ids.*']));
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return CustomerRules::messages() + RequirementRules::messages() + [
            'source_id.*' => 'Choose where this lead came from',
            'project_id.required' => 'Choose a project, or "Any / not sure"',
            'channel_partner_id.required' => 'Choose the broker who brought this customer',
            'channel_partner_id.*' => 'Choose an active broker from the list',
            'message.max' => 'Shorten the note to 2,000 characters',
        ];
    }

    /** @return list<mixed> */
    public static function broker(): array
    {
        return ['nullable', 'integer', Rule::exists('channel_partners', 'id')->where('is_active', true)->whereNull('deleted_at')];
    }

    public static function isBrokerSource(mixed $sourceId): bool
    {
        return is_numeric($sourceId) && DB::table('lead_sources')->where('id', (int) $sourceId)->where('system_key', LeadSource::CHANNEL_PARTNER)->exists();
    }

    private static function projectIsOpen(): Builder
    {
        return DB::table('projects')->whereNull('deleted_at')->where('is_draft', false)
            ->whereIn('status', collect(ProjectStatus::cases())->filter->takesEnquiries()->pluck('value'));
    }
}
