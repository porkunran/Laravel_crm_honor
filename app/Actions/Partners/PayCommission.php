<?php

namespace App\Actions\Partners;

use App\Enums\CommissionStatus;
use App\Models\PartnerCommission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Records that an approved commission was paid, with its date and reference. */
class PayCommission
{
    public function handle(PartnerCommission $commission, string $paidOn, string $reference): PartnerCommission
    {
        return DB::transaction(function () use ($commission, $paidOn, $reference) {
            $commission = PartnerCommission::query()->lockForUpdate()->findOrFail($commission->id);

            if ($commission->status !== CommissionStatus::Approved) {
                throw ValidationException::withMessages(['reference' => $commission->status === CommissionStatus::Pending ? 'Approve this commission before paying it' : "This commission is already {$commission->status->value}. Refresh the page."]);
            }

            $commission->update(['status' => CommissionStatus::Paid, 'paid_on' => $paidOn, 'payment_reference' => trim($reference)]);

            return $commission;
        });
    }
}
