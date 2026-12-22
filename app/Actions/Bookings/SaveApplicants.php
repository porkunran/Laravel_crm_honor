<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Domain\Bookings\BookingLock;
use App\Domain\Support\PhoneNumber;
use App\Enums\ActivityType;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The people the unit is bought in the name of. The first is the main applicant and always stays. */
class SaveApplicants
{
    public function __construct(private readonly LogActivity $log) {}

    /** @param  list<array{id?: int|null, name: string, relation?: string|null, phone?: string|null, email?: string|null}>  $rows */
    public function handle(Booking $booking, array $rows, User $actor): void
    {
        DB::transaction(function () use ($booking, $rows, $actor) {
            $booking = BookingLock::active($booking);
            $kept = [];

            foreach ($rows as $index => $row) {
                $applicant = $booking->applicants()->findOrNew($row['id'] ?? null);
                $applicant->fill(['is_primary' => $index === 0, 'name' => trim($row['name']), 'relation' => ($row['relation'] ?? '') ?: null, 'phone' => PhoneNumber::toE164($row['phone'] ?? null), 'email' => ($row['email'] ?? '') ?: null]);
                $booking->applicants()->save($applicant);
                $kept[] = $applicant->id;
            }

            $booking->applicants()->whereKeyNot($kept)->get()->each->delete();
            $this->log->handle($booking->lead, ActivityType::Booking, 'Applicants updated', $actor, implode(', ', array_column($rows, 'name')));
        });
    }
}
