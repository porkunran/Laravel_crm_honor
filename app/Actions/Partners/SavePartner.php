<?php

namespace App\Actions\Partners;

use App\Domain\Support\PhoneNumber;
use App\Models\ChannelPartner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Adds a broker to the register, or changes their details. */
class SavePartner
{
    /** @param  array{name: string, firm?: string|null, mobile: string, email?: string|null, rera_number?: string|null, is_active?: bool}  $data */
    public function handle(?ChannelPartner $partner, array $data): ChannelPartner
    {
        $phone = PhoneNumber::toE164($data['mobile']) ?? throw ValidationException::withMessages(['mobile' => 'Enter a 10-digit mobile number']);

        return DB::transaction(function () use ($partner, $data, $phone) {
            $partner ??= new ChannelPartner;
            $partner->fill([
                'name' => trim($data['name']), 'firm' => trim((string) ($data['firm'] ?? '')) ?: null, 'phone' => $phone,
                'email' => Str::lower((string) ($data['email'] ?? '')) ?: null, 'rera_number' => trim((string) ($data['rera_number'] ?? '')) ?: null, 'is_active' => $data['is_active'] ?? true,
            ])->save();

            return $partner;
        });
    }
}
