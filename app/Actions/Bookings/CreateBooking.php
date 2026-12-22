<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Actions\Customers\FulfilRequirement;
use App\Actions\Partners\CreateCommission;
use App\Domain\Bookings\PaymentPlan;
use App\Domain\Inventory\UnitTransition;
use App\Domain\Support\DateText;
use App\Domain\Support\Money;
use App\Enums\ActivityType;
use App\Enums\UnitStatus;
use App\Models\Booking;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes the booking of a lead that is being won: takes the unit, copies the payment plan, records the
 * booking amount and creates the broker's commission. Use CloseLead, which also moves the lead to Won.
 */
class CreateBooking
{
    public function __construct(private readonly CreateCommission $createCommission, private readonly FulfilRequirement $fulfil, private readonly LogActivity $log) {}

    /** @param  array{unit_id?: int|null, unit_label?: string|null, agreement_value?: int, booking_amount?: int, booked_on?: mixed, co_applicant?: string|null, payment_mode_id?: int|null, payment_reference?: string|null}  $data */
    public function handle(Lead $lead, array $data, User $actor): Booking
    {
        return DB::transaction(function () use ($lead, $data, $actor) {
            $project = Project::query()->findOrFail($lead->project_id);
            $value = $data['agreement_value'] ?? 0;
            $paid = $data['booking_amount'] ?? 0;

            if ($paid > $value) {
                throw ValidationException::withMessages(['booking_amount' => 'The booking amount can\'t be more than the agreement value']);
            }

            $unit = $this->takeUnit($lead, $project, $data['unit_id'] ?? null);

            try {
                $booking = Booking::create([
                    'lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'project_id' => $project->id, 'unit_id' => $unit?->id, 'booked_by' => $lead->owner_id ?? $actor->id,
                    'unit_label' => $unit->number ?? trim((string) ($data['unit_label'] ?? '')), 'agreement_value' => $value, 'booking_amount' => $paid, 'booked_on' => $data['booked_on'] ?? today(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['unit_id' => "Unit {$unit?->number} has just been booked. Choose another unit."]);
            }

            $customer = $lead->customer;
            $booking->applicants()->create(['is_primary' => true, 'name' => $customer->name, 'phone' => $customer->primary_phone, 'email' => $customer->email]);

            if ($name = trim((string) ($data['co_applicant'] ?? ''))) {
                $booking->applicants()->create(['name' => $name]);
            }

            foreach (PaymentPlan::build(PaymentPlan::templateFor($project), $value, $booking->booked_on) as $index => $line) {
                $booking->milestones()->create($line + ['sort_order' => $index + 1]);
            }

            if ($paid > 0) {
                $booking->payments()->create(['amount' => $paid, 'paid_on' => $booking->booked_on, 'mode_id' => $data['payment_mode_id'] ?? null, 'reference' => $data['payment_reference'] ?? null, 'recorded_by' => $actor->id]);
            }

            $this->createCommission->handle($booking);
            $this->fulfil->handle($booking);

            $this->log->handle($lead, ActivityType::Booking, "Booked: {$project->name}, {$booking->unit_label}", $actor,
                'Agreement value '.Money::full($value).' · booking amount '.Money::full($paid).' · '.$booking->booked_on->format('d/m/Y'));

            return $booking;
        });
    }

    /** Holds the unit's row until the booking is saved, so the second of two people is refused. */
    private function takeUnit(Lead $lead, Project $project, ?int $unitId): ?Unit
    {
        if ($unitId === null) {
            if ($project->units()->exists()) {
                throw ValidationException::withMessages(['unit_id' => 'Choose the unit that was booked']);
            }

            return null;
        }

        $unit = UnitTransition::lock($unitId);

        if ($unit->project_id !== $project->id) {
            throw ValidationException::withMessages(['unit_id' => "Unit {$unit->number} is not in {$project->name}"]);
        }

        if ($unit->status === UnitStatus::Blocked && $unit->blockedLead?->customer_id !== $lead->customer_id) {
            $until = $unit->blocked_until ? ' until '.DateText::moment($unit->blocked_until) : '';

            throw ValidationException::withMessages(['unit_id' => "Unit {$unit->number} is blocked for another customer by ".($unit->blocker->name ?? 'a colleague').$until.'. Choose another unit.']);
        }

        return UnitTransition::apply($unit, UnitStatus::Booked);
    }
}
