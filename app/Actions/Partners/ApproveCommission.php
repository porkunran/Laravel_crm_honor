<?php

namespace App\Actions\Partners;

use App\Enums\CommissionStatus;
use App\Models\PartnerCommission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** An admin agrees the amount, which they may correct. */
class ApproveCommission
{
    public function handle(PartnerCommission $commission, int $amount, User $actor): PartnerCommission
    {
        if ($amount < 1) {
            throw ValidationException::withMessages(['amount' => 'Enter the commission amount']);
        }

        return DB::transaction(function () use ($commission, $amount, $actor) {
            $commission = PartnerCommission::query()->lockForUpdate()->findOrFail($commission->id);

            if ($commission->status !== CommissionStatus::Pending) {
                throw ValidationException::withMessages(['amount' => "This commission is already {$commission->status->value}. Refresh the page."]);
            }

            $commission->update(['amount' => $amount, 'status' => CommissionStatus::Approved, 'approved_by' => $actor->id, 'approved_at' => now()]);

            return $commission;
        });
    }
}
