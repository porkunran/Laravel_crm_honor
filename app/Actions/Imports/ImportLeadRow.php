<?php

namespace App\Actions\Imports;

use App\Actions\Customers\UpdateCustomer;
use App\Actions\Leads\CreateLead;
use App\Domain\Imports\LeadRows;
use App\Domain\Leads\NextStep;
use App\Domain\Support\WorkingHours;
use App\Enums\DuplicateChoice;
use App\Enums\FollowUpType;
use App\Enums\ImportRowStatus;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Turns one checked row into a lead, by the same Action as a typed one. The row is checked again, because the CRM may have changed since the preview. */
class ImportLeadRow
{
    private ?int $importId = null;

    private ?LeadRows $rows = null;

    public function __construct(private readonly CreateLead $createLead, private readonly UpdateCustomer $updateCustomer, private readonly WorkingHours $hours) {}

    public function handle(Import $import, int $rowId): void
    {
        if ($this->rows === null || $this->importId !== $import->id) {
            [$this->rows, $this->importId] = [new LeadRows($import->user, $this->hours), $import->id];
        }

        $rows = $this->rows;

        try {
            DB::transaction(function () use ($import, $rowId, $rows) {
                $row = ImportRow::query()->lockForUpdate()->findOrFail($rowId);

                if ($row->status === ImportRowStatus::Ready) {
                    $row->update($this->save($import, $row, $rows));
                }
            }, 3);
        } catch (ValidationException $exception) {
            ImportRow::query()->whereKey($rowId)->where('status', ImportRowStatus::Ready)->update(['status' => ImportRowStatus::Failed, 'result' => mb_substr($exception->getMessage(), 0, 300)]);
        }
    }

    /** @return array<string, mixed> */
    private function save(Import $import, ImportRow $row, LeadRows $rows): array
    {
        $check = $rows->check($row->data ?? []);

        if ($check->problems) {
            return ['status' => ImportRowStatus::Error, 'problems' => $check->problems];
        }

        $data = $check->values;
        $customer = Customer::query()->where('primary_phone', $check->matchKey)->first();

        if ($customer && $import->duplicates !== DuplicateChoice::Add) {
            return $import->duplicates === DuplicateChoice::Skip
                ? ['status' => ImportRowStatus::Skipped, 'result' => 'Already a customer', 'customer_id' => $customer->id]
                : $this->update($customer, $data, $import->user);
        }

        $followUp = $data['follow_up'] ? new NextStep(FollowUpType::Call, $rows->followUpTime($data['follow_up']), 'Follow-up call') : null;
        $owner = $data['owner_id'] ? User::find($data['owner_id']) : null;

        /** @var array{name: string, mobile: string, source_id: int} $data */
        $lead = $this->createLead->handle($data, $followUp, $import->user, $owner, inBulk: ! $import->starts_timer);

        // Old lists: the owner gets one alert for the whole file. An overdue email for each first call would bury it.
        if ($lead->wasRecentlyCreated && ! $followUp && ! $import->starts_timer) {
            $lead->nextFollowUp()->update(['overdue_alerted_at' => now()]);
        }

        return [
            'status' => ImportRowStatus::Imported, 'record_id' => $lead->id, 'created_record' => $lead->wasRecentlyCreated, 'customer_id' => $lead->customer_id, 'created_customer' => $customer === null,
            'result' => $lead->wasRecentlyCreated ? "New lead {$lead->code}" : "Added to open lead {$lead->code}",
            'last_activity_id' => Activity::query()->where('customer_id', $lead->customer_id)->max('id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function update(Customer $customer, array $data, User $importer): array
    {
        if ($importer->cannot('update', $customer)) {
            return ['status' => ImportRowStatus::Skipped, 'result' => 'This customer belongs to another team', 'customer_id' => $customer->id];
        }

        $this->updateCustomer->handle($customer, ['name' => $data['name'], 'mobile' => $customer->primary_phone, 'email' => $data['email'] ?: $customer->email], $importer);

        return ['status' => ImportRowStatus::Updated, 'result' => 'Name and email updated', 'customer_id' => $customer->id];
    }
}
