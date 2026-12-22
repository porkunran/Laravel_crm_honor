<?php

namespace App\Actions\Access;

use App\Enums\PermissionName;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Puts someone in the CRM team, or takes them out: every booking and its KYC files. */
class SetDocumentAccess
{
    public function handle(User $user, bool $allowed, User $actor): void
    {
        $permission = PermissionName::ManageBookingDocuments->value;

        if ($user->hasDirectPermission($permission) === $allowed) {
            return;
        }

        DB::transaction(function () use ($user, $allowed, $actor, $permission) {
            $allowed ? $user->givePermissionTo($permission) : $user->revokePermissionTo($permission);

            activity('users')->performedOn($user)->causedBy($actor)->event('document_access_changed')
                ->withProperties(['old' => ['booking_documents' => ! $allowed], 'attributes' => ['booking_documents' => $allowed]])->log('Changed access to booking documents');
        });
    }
}
