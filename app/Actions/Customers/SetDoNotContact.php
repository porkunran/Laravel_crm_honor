<?php

namespace App\Actions\Customers;

use App\Actions\Activities\LogActivity;
use App\Actions\Leads\CloseLead;
use App\Domain\Support\MasterData;
use App\Enums\ActivityType;
use App\Enums\SystemStage;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Turning this on closes the customer's open leads as Lost, "Opted out", because an open lead always needs a next action. */
class SetDoNotContact
{
    public function __construct(private readonly CloseLead $closeLead, private readonly LogActivity $log, private readonly MasterData $masterData) {}

    public function handle(Customer $customer, bool $on, User $actor): void
    {
        DB::transaction(function () use ($customer, $on, $actor) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($customer->id);

            if (($customer->do_not_contact_at !== null) === $on) {
                return;
            }

            if ($customer->erased_at) {
                throw ValidationException::withMessages(['customer' => 'This customer was erased. If they enquire again, they are added as a new customer.']);
            }

            $customer->update(['do_not_contact_at' => $on ? now() : null]);
            $this->log->handle($customer, ActivityType::Details, 'Do not contact: '.($on ? 'on' : 'off'), $actor);

            if ($on) {
                $customer->consents()->whereNull('withdrawn_at')->update(['withdrawn_at' => now()]);
            }

            // Closing the first one as opted out closes the rest.
            if ($on && $lead = $customer->leads()->open()->first()) {
                $this->closeLead->handle($lead, SystemStage::Lost, ['reason_id' => $this->masterData->option('lost_reason.opted_out')->id], $actor);
            }
        });
    }
}
