<?php

namespace App\Actions\Imports;

use App\Actions\Inventory\RemoveUnit;
use App\Actions\Inventory\RemoveUnitConfiguration;
use App\Domain\Support\MasterData;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\Unit;
use App\Models\UnitConfiguration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Takes back what an import created, within 24 hours. Anything somebody has worked on since stays, and is listed. */
class UndoImport
{
    public function __construct(private readonly RemoveUnit $removeUnit, private readonly RemoveUnitConfiguration $removeType, private readonly MasterData $masterData) {}

    /** @return array{undone: int, kept: int} */
    public function handle(Import $import, User $actor): array
    {
        return DB::transaction(function () use ($import, $actor) {
            $import = Import::query()->lockForUpdate()->findOrFail($import->id);

            if (! $import->canStillBeUndone()) {
                throw ValidationException::withMessages(['import' => 'An import can only be undone within 24 hours after it finishes']);
            }

            $undone = $kept = 0;

            // Last first: units before their types, types before their projects.
            foreach ($import->rows()->where('created_record', true)->where('status', ImportRowStatus::Imported)->orderByDesc('id')->get() as $row) {
                $reason = match ($row->sheet) {
                    'leads' => $this->lead($row),
                    'units' => $this->unit($row),
                    'types' => $this->type($row),
                    default => $this->project($row),
                };

                $row->update($reason === null ? ['status' => ImportRowStatus::Undone, 'result' => 'Removed'] : ['status' => ImportRowStatus::Kept, 'result' => $reason]);
                $reason === null ? $undone++ : $kept++;
            }

            $import->update(['status' => ImportStatus::Undone, 'undone_at' => now(), 'undone_by' => $actor->id]);
            activity('imports')->performedOn($import)->causedBy($actor)->event('undone')->withProperties(['attributes' => ['file' => $import->original_name, 'removed' => $undone, 'kept' => $kept]])->log('Import undone');

            return ['undone' => $undone, 'kept' => $kept];
        });
    }

    /** @return string|null why it stays, or null when it is gone */
    private function lead(ImportRow $row): ?string
    {
        $customer = Customer::query()->lockForUpdate()->find($row->customer_id);
        $lead = Lead::query()->lockForUpdate()->find($row->record_id);

        if (! $lead || ! $customer) {
            return 'Already removed';
        }

        // A missed first call is written by the CRM itself; everything else means a person or another enquiry.
        $touched = Activity::query()->where('customer_id', $customer->id)->where('id', '>', $row->last_activity_id ?? 0)
            ->where(fn ($query) => $query->whereNotNull('user_id')->orWhere('type', '!=', 'follow_up'))
            // Other rows of the same file are taken back as well.
            ->whereNotIn('lead_id', ImportRow::query()->where('import_id', $row->import_id)->where('status', ImportRowStatus::Undone)->whereNotNull('record_id')->select('record_id'))
            ->exists();

        // A lead of the old CRM may have come in closed.
        if ($touched || (! $lead->isOpen() && ! $lead->is_history)) {
            return "Kept: {$lead->code} has been worked on";
        }

        // The import itself wrote down that they opted out.
        if ($lead->is_history && $customer->do_not_contact_at && $lead->lost_reason_id === $this->masterData->option('lost_reason.opted_out')->id && $customer->do_not_contact_at->equalTo($lead->closed_at)) {
            $customer->consents()->where('withdrawn_at', $customer->do_not_contact_at)->update(['withdrawn_at' => null]);
            $customer->update(['do_not_contact_at' => null]);
        }

        $lead->followUps()->get()->each->delete();
        ProjectMatch::query()->where('requirement_id', $lead->requirement_id)->delete();
        $lead->requirement?->delete();
        $lead->delete();

        if ($row->created_customer && $customer->leads()->doesntExist()) {
            $customer->delete();
        }

        return null;
    }

    private function unit(ImportRow $row): ?string
    {
        $unit = Unit::query()->with('project')->find($row->record_id);

        return $unit ? $this->unlessUsed(fn () => $this->removeUnit->handle($unit)) : 'Already removed';
    }

    private function type(ImportRow $row): ?string
    {
        $type = UnitConfiguration::query()->with(['project', 'propertyType'])->find($row->record_id);

        return $type ? $this->unlessUsed(fn () => $this->removeType->handle($type)) : 'Already removed';
    }

    private function project(ImportRow $row): ?string
    {
        $project = Project::query()->lockForUpdate()->find($row->record_id);

        if (! $project) {
            return 'Already removed';
        }

        if ($project->leads()->exists() || $project->units()->exists() || $project->configurations()->exists() || $project->media()->exists()) {
            return "Kept: {$project->name} is in use";
        }

        $project->delete();

        return null;
    }

    /** @param  callable(): void  $remove */
    private function unlessUsed(callable $remove): ?string
    {
        try {
            $remove();

            return null;
        } catch (ValidationException $exception) {
            return "Kept: {$exception->getMessage()}";
        }
    }
}
