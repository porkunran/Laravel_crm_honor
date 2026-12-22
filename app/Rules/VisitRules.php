<?php

namespace App\Rules;

use App\Enums\PickupKind;
use App\Enums\VisitInterest;
use App\Enums\VisitNextStep;
use Illuminate\Validation\Rule;

/** Planning a site visit, and the feedback that finishes it. */
final class VisitRules
{
    /** @return array<string, list<mixed>> */
    public static function plan(?string $pickup): array
    {
        return [
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('is_draft', false)->whereNull('deleted_at')],
            'visitors' => ['required', 'integer', 'between:1,20'],
            'pickup' => ['required', Rule::enum(PickupKind::class)],
            'pickup_address' => $pickup === PickupKind::Cab->value ? ['required', 'string', 'max:255'] : ['nullable'],
            'note' => ['nullable', 'string', 'max:2000'],
            'also' => ['array'],
            'also.*' => ['integer'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function feedback(?string $nextStep, bool $needsLoan): array
    {
        return [
            'interest' => ['required', Rule::enum(VisitInterest::class)],
            'unit_ids' => ['array', 'max:30'],
            'unit_ids.*' => ['integer'],
            'objection_ids' => ['array'],
            'objection_ids.*' => ['integer', MasterDataOptionRules::choice('objection')],
            'liked' => ['nullable', 'string', 'max:1000'],
            'decision_maker_id' => ['nullable', 'integer', MasterDataOptionRules::choice('decision_maker')],
            'needs_loan' => ['nullable', Rule::in(['yes', 'no'])],
            'loan_amount' => $needsLoan ? ['nullable', new BudgetAmount(100_000)] : ['nullable'],
            'next_step' => ['required', Rule::enum(VisitNextStep::class)],
            'reason_id' => $nextStep === VisitNextStep::Lost->value ? ['required', 'integer', MasterDataOptionRules::choice('lost_reason')] : ['nullable'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'project_id.*' => 'Choose a project from the list',
            'visitors.*' => 'Enter how many people are coming, from 1 to 20',
            'pickup.*' => 'Choose how they will come',
            'pickup_address.*' => 'Enter where to pick them up',
            'note.max' => 'Shorten the note to 2,000 characters',
            'interest.*' => 'Choose how interested they are',
            'objection_ids.*' => 'Choose objections from the list',
            'liked.max' => 'Shorten this to 1,000 characters',
            'decision_maker_id.*' => 'Choose who decides',
            'needs_loan.*' => 'Choose yes or no',
            'next_step.*' => 'Choose the next step',
            'reason_id.*' => 'Choose a reason',
        ];
    }
}
