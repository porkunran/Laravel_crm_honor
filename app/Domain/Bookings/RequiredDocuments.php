<?php

namespace App\Domain\Bookings;

use App\Domain\Support\MasterData;
use App\Enums\LoanStatus;
use App\Models\Booking;
use App\Models\MasterDataOption;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** The papers a booking must have by now. The agreement and the loan letter count once they exist. */
final class RequiredDocuments
{
    private const ALWAYS = ['document_type.pan', 'document_type.aadhaar', 'document_type.booking_form'];

    /** @var Collection<int, MasterDataOption>|null asked for once, also for a whole list of bookings */
    private ?Collection $types = null;

    public function __construct(private readonly MasterData $masterData) {}

    /** @return Collection<int, MasterDataOption> needs the documents and loan relations */
    public function missing(Booking $booking): Collection
    {
        if (! $booking->isActive()) {
            return new Collection;
        }

        $needed = [...self::ALWAYS, ...($booking->agreement_on ? ['document_type.agreement'] : []), ...($this->sanctioned($booking) ? ['document_type.loan_sanction'] : [])];

        return $this->types()->filter(fn (MasterDataOption $type) => in_array($type->system_key, $needed, true) && ! $booking->documents->contains('type_id', $type->id))->values();
    }

    /**
     * The same rule for a list of bookings.
     *
     * @param  Builder<Booking>  $query
     */
    public function whereMissing(Builder $query): void
    {
        $types = $this->types()->pluck('id', 'system_key');
        $lacks = fn (Builder $query, string $key) => $query->whereDoesntHave('documents', fn (Builder $documents) => $documents->where('type_id', $types[$key]));

        $query->active()->where(function (Builder $query) use ($types, $lacks) {
            $query->whereRaw('1 = 0');

            foreach (array_intersect(self::ALWAYS, $types->keys()->all()) as $key) {
                $query->orWhere(fn (Builder $query) => $lacks($query, $key));
            }

            if ($types->has('document_type.agreement')) {
                $query->orWhere(fn (Builder $query) => $lacks($query->whereNotNull('agreement_on'), 'document_type.agreement'));
            }

            if ($types->has('document_type.loan_sanction')) {
                $query->orWhere(fn (Builder $query) => $lacks($query->whereHas('loan', fn (Builder $loan) => $loan->whereIn('status', [LoanStatus::Sanctioned, LoanStatus::Disbursed])), 'document_type.loan_sanction'));
            }
        });
    }

    private function sanctioned(Booking $booking): bool
    {
        return in_array($booking->loan?->status, [LoanStatus::Sanctioned, LoanStatus::Disbursed], true);
    }

    /** @return Collection<int, MasterDataOption> */
    private function types(): Collection
    {
        return $this->types ??= $this->masterData->choices('document_type')->toBase();
    }
}
