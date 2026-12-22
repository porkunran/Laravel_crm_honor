<?php

namespace App\Actions\Access;

use App\Domain\Support\PhoneNumber;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateUser
{
    public function __construct(private readonly SendUserInvite $sendInvite, private readonly SetDocumentAccess $setDocumentAccess) {}

    /** @param  array{name: string, email: string, phone?: string|null, whatsapp_phone?: string|null, role: string, team_id?: int|null, takes_new_leads?: bool, booking_documents?: bool}  $data */
    public function handle(array $data, ?User $actor = null): User
    {
        $user = DB::transaction(function () use ($data, $actor) {
            $user = User::create([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'phone' => PhoneNumber::toE164($data['phone'] ?? null),
                'whatsapp_phone' => PhoneNumber::toE164($data['whatsapp_phone'] ?? null),
                'team_id' => $data['team_id'] ?? null,
                'takes_new_leads' => $data['takes_new_leads'] ?? true,
                'password' => Str::random(40), // unusable until they set their own from the invite
            ]);

            $user->assignRole(RoleName::from($data['role'])->value);

            if ($actor && ($data['booking_documents'] ?? false)) {
                $this->setDocumentAccess->handle($user, true, $actor);
            }

            return $user;
        });

        $this->sendInvite->handle($user);

        return $user;
    }
}
