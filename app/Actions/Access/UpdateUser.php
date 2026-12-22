<?php

namespace App\Actions\Access;

use App\Domain\Support\PhoneNumber;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateUser
{
    public function __construct(private readonly SetDocumentAccess $setDocumentAccess) {}

    /** @param  array{name: string, email: string, phone?: string|null, whatsapp_phone?: string|null, role: string, team_id?: int|null, takes_new_leads?: bool, booking_documents?: bool}  $data */
    public function handle(User $user, array $data, User $actor): User
    {
        return DB::transaction(function () use ($user, $data, $actor) {
            $oldRole = $user->roleName();
            $newRole = RoleName::from($data['role']);

            if ($oldRole !== $newRole) {
                $this->guardRoleChange($user, $newRole, $actor);
            }

            $user->update([
                'name' => $data['name'],
                'email' => Str::lower($data['email']),
                'phone' => PhoneNumber::toE164($data['phone'] ?? null),
                'whatsapp_phone' => PhoneNumber::toE164($data['whatsapp_phone'] ?? null),
                'team_id' => $data['team_id'] ?? null,
                'takes_new_leads' => $data['takes_new_leads'] ?? false,
            ]);

            if ($oldRole !== $newRole) {
                $user->syncRoles([$newRole->value]);

                activity('users')->performedOn($user)->causedBy($actor)->event('role_changed')
                    ->withProperties(['old' => ['role' => $oldRole?->label()], 'attributes' => ['role' => $newRole->label()]])
                    ->log('Changed role');
            }

            if (array_key_exists('booking_documents', $data)) {
                $this->setDocumentAccess->handle($user, $data['booking_documents'], $actor);
            }

            return $user;
        });
    }

    private function guardRoleChange(User $user, RoleName $newRole, User $actor): void
    {
        if ($user->is($actor)) {
            throw ValidationException::withMessages(['role' => 'You can\'t change your own role. Ask another admin.']);
        }

        if ($newRole === RoleName::Executive && $team = $user->managedTeams()->first()) {
            throw ValidationException::withMessages(['role' => "Choose a new manager for {$team->name} first"]);
        }
    }
}
