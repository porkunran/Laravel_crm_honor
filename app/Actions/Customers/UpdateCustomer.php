<?php

namespace App\Actions\Customers;

use App\Actions\Activities\LogActivity;
use App\Domain\Support\PhoneNumber;
use App\Enums\ActivityType;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UpdateCustomer
{
    public function __construct(private readonly LogActivity $log) {}

    /** @param  array{name: string, mobile: string, email?: string|null}  $data */
    public function handle(Customer $customer, array $data, User $actor): Customer
    {
        return DB::transaction(function () use ($customer, $data, $actor) {
            $before = [$customer->name, PhoneNumber::display($customer->primary_phone), $customer->email ?? 'no email'];
            $customer->update(['name' => trim($data['name']), 'primary_phone' => PhoneNumber::toE164($data['mobile']), 'email' => Str::lower($data['email'] ?? '') ?: null]);

            if ($customer->wasChanged()) {
                $this->log->handle($customer, ActivityType::Details, 'Contact details changed', $actor, 'Before: '.implode(' · ', $before));
            }

            return $customer;
        });
    }
}
