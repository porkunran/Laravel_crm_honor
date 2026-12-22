<?php

namespace App\Rules;

use App\Enums\SystemStage;
use App\Models\Lead;
use Illuminate\Validation\Rule;

final class CloseLeadRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(SystemStage $outcome, Lead $lead, bool $hasUnits = false): array
    {
        $group = $outcome === SystemStage::Lost ? 'lost_reason' : 'disqualify_reason';

        return $outcome === SystemStage::Won ? [
            'booked_project_id' => [$lead->project_id ? 'nullable' : 'required', 'integer', Rule::exists('projects', 'id')->whereNull('deleted_at')],
            'unit_id' => $hasUnits ? ['required', 'integer'] : ['nullable'],
            'unit_label' => $hasUnits ? ['nullable'] : ['required', 'string', 'max:50'],
            'co_applicant' => ['nullable', 'string', 'max:100'],
            'payment_mode_id' => ['nullable', 'integer', MasterDataOptionRules::choice('payment_mode')],
            'payment_reference' => ['nullable', 'string', 'max:100'],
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
            'unit_id.*' => 'Choose the unit that was booked',
            'co_applicant.*' => 'Shorten the name to 100 characters',
            'payment_mode_id.*' => 'Choose how it was paid',
            'payment_reference.*' => 'Shorten the reference to 100 characters',
            'unit_label.*' => 'Enter the unit, such as B504',
            'agreement_value.required' => 'Enter the agreement value',
            'booking_amount.required' => 'Enter the booking amount received',
            'booked_on.*' => 'Enter the booking date, today or earlier',
            'reason_id.*' => 'Choose a reason',
            'note.max' => 'Shorten the note to 2,000 characters',
        ];
    }
}
