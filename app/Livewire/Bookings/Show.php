<?php

namespace App\Livewire\Bookings;

use App\Actions\Bookings\RemoveBookingDocument;
use App\Domain\Bookings\BookingLedger;
use App\Domain\Bookings\RequiredDocuments;
use App\Domain\Support\MasterData;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Booking;
use App\Models\PartnerCommission;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** One booking from the booking amount to handover: money, papers and dates. */
#[On('booking-updated')]
class Show extends Component
{
    use WithActor, WithFormFeedback;

    #[Locked]
    public int $bookingId;

    public function mount(Booking $booking): void
    {
        $this->authorize('view', $booking);
        $this->bookingId = $booking->id;
    }

    public function removeDocument(int $id, RemoveBookingDocument $action): void
    {
        $document = Booking::findOrFail($this->bookingId)->documents()->with(['type', 'booking'])->findOrFail($id);
        $this->authorize('delete', $document);

        $this->attempt(fn () => $action->handle($document, $this->actor()), 'Document removed');
    }

    public function render(RequiredDocuments $required, MasterData $masterData): View
    {
        $booking = Booking::with(['customer', 'project', 'unit.configuration.propertyType', 'lead.owner', 'lead.stage', 'applicants', 'milestones', 'payments' => fn ($query) => $query->with(['mode', 'recorder']), 'loan', 'documents' => fn ($query) => $query->with(['type', 'uploader']), 'commission.partner'])->findOrFail($this->bookingId);
        $this->authorize('view', $booking);

        $viewer = $this->actor();
        $active = $booking->isActive();

        return view('livewire.bookings.show', [
            'booking' => $booking,
            'ledger' => BookingLedger::for($booking),
            'missing' => $required->missing($booking),
            'documentTypes' => $masterData->labels('document_type'),
            'mayEdit' => $active && $viewer->can('update', $booking),
            'mayCancel' => $viewer->can('cancel', $booking),
            'mayOpenDocuments' => $viewer->can('manageDocuments', $booking),
            'maySeeCommission' => $booking->commission && $viewer->can('viewAny', PartnerCommission::class),
        ])->title("{$booking->code} · {$booking->customer->name}");
    }
}
