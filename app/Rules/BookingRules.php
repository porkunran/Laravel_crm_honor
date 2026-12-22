<?php

namespace App\Rules;

use App\Enums\LoanStatus;
use App\Models\Booking;
use Illuminate\Validation\Rule;

/** What each step of a booking asks for. */
final class BookingRules
{
    /** @return array<string, list<mixed>> */
    public static function for(string $step, Booking $booking): array
    {
        $past = ['required', 'date_format:Y-m-d', 'before_or_equal:today'];
        $onOrAfterBooking = [...$past, 'after_or_equal:'.$booking->booked_on->toDateString()];

        return match ($step) {
            'payment' => ['amount' => ['required', new BudgetAmount(1)], 'paid_on' => $past, 'mode_id' => ['required', 'integer', MasterDataOptionRules::choice('payment_mode')], 'reference' => ['nullable', 'string', 'max:100']],
            'void', 'cancel' => ['reason' => ['required', 'string', 'max:500']] + ($step === 'cancel' ? ['refund_amount' => ['required', 'regex:/^(0|.*[1-9].*)$/'], 'refunded_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']] : []),
            'refund' => ['refunded_on' => $past],
            'plan' => ['milestones' => ['required', 'array', 'max:30'], 'milestones.*.id' => ['nullable', 'integer'], 'milestones.*.title' => ['required', 'string', 'max:100'], 'milestones.*.amount' => ['required', new BudgetAmount(1)], 'milestones.*.due_on' => ['nullable', 'date_format:Y-m-d']],
            'applicants' => ['applicants' => ['required', 'array', 'max:6'], 'applicants.*.id' => ['nullable', 'integer'], 'applicants.*.name' => ['required', 'string', 'min:2', 'max:100'], 'applicants.*.relation' => ['nullable', 'string', 'max:50'], 'applicants.*.phone' => ['nullable', 'string', new IndianMobile], 'applicants.*.email' => ['nullable', 'email:rfc,filter', 'max:255']],
            'loan' => ['bank' => ['required', 'string', 'max:100'], 'loan_amount' => ['required', new BudgetAmount(100_000)], 'loan_status' => ['required', Rule::enum(LoanStatus::class)], 'applied_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'sanctioned_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'disbursed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']],
            'document' => ['type_id' => ['required', 'integer', MasterDataOptionRules::choice('document_type')], 'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']],
            'agreement', 'handover' => ['on' => $onOrAfterBooking],
            'registration' => ['on' => $onOrAfterBooking, 'office' => ['required', 'string', 'max:100'], 'document_number' => ['required', 'string', 'max:50']],
            default => abort(404),
        };
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'amount.required' => 'Enter the amount received', 'paid_on.*' => 'Pick the date it was paid, today or earlier', 'mode_id.*' => 'Choose how it was paid', 'reference.*' => 'Shorten the reference to 100 characters',
            'reason.*' => 'Write why, in up to 500 characters', 'refund_amount.*' => 'Enter the refund, or 0 if nothing is paid back', 'refunded_on.*' => 'Pick the date it was paid back, today or earlier',
            'milestones.required' => 'Add at least one payment', 'milestones.*.title.*' => 'Name this payment', 'milestones.*.amount.required' => 'Enter the amount', 'milestones.*.due_on.*' => 'Pick a date',
            'applicants.required' => 'Add the main applicant', 'applicants.*.name.*' => 'Enter a name of 2 to 100 characters', 'applicants.*.relation.*' => 'Shorten this to 50 characters', 'applicants.*.email.*' => 'Enter an email like name@example.com',
            'bank.*' => 'Enter the bank', 'loan_amount.required' => 'Enter the loan amount', 'loan_status.*' => 'Choose where the loan stands', 'applied_on.*' => 'Pick a date, today or earlier', 'sanctioned_on.*' => 'Pick a date, today or earlier', 'disbursed_on.*' => 'Pick a date, today or earlier',
            'type_id.*' => 'Choose the kind of document', 'file.*' => 'Choose a PDF, JPG or PNG under 10 MB',
            'on.*' => 'Pick a date from the booking date to today', 'office.*' => 'Enter the sub-registrar office', 'document_number.*' => 'Enter the document number',
        ];
    }
}
