<?php

namespace App\Rules;

use App\Enums\SystemStage;
use App\Models\Lead;
use Illuminate\Validation\Rule;

final class CloseLeadRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(SystemStage $outcome, Lead $lead): array
    {
        $group = $outcome === SystemStage::Lost ? 'lost_reason' : 'disqualify_reason';

        return $outcome === SystemStage::Won ? [
            'booked_project_id' => [$lead->project_id ? 'nullable' : 'required', 'integer', Rule::exists('projects', 'id')->whereNull('deleted_at')],
            'unit_label' => ['required', 'string', 'max:50'],
            'agreement_value' => ['required', new BudgetAmount],
            'booking_amount' => ['required', new BudgetAmount(1_000)],
            'booked_on' => ['required', 'date', 'before_or_equal:today'],
            'close_others' => ['boolean'],
        ] : [
            'reason_id' => ['required', 'integer', MasterDataOptionRules::choice($group)->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'booked_project_id.*' => 'Choose the project that was booked',
            'unit_label.*' => 'Enter the unit, such as B504',
            'agreement_value.required' => 'Enter the agreement value',
            'booking_amount.required' => 'Enter the booking amount received',
            'booked_on.*' => 'Enter the booking date, today or earlier',
            'reason_id.*' => 'Choose a reason',
            'note.max' => 'Shorten the note to 2,000 characters',
        ];
    }
}
