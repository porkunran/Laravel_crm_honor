<?php

namespace App\Actions\Inventory;

use App\Domain\Inventory\ProjectLock;
use App\Events\UnitConfigurationChanged;
use App\Models\UnitConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Takes out a unit type that was added by mistake, while nothing uses it. */
class RemoveUnitConfiguration
{
    public function handle(UnitConfiguration $configuration): void
    {
        DB::transaction(function () use ($configuration) {
            ProjectLock::editable($configuration->project);

            if ($configuration->units()->exists()) {
                throw ValidationException::withMessages(['configuration' => "{$configuration->name()} has units, so it can't be removed. Remove its units first."]);
            }

            $configuration->delete();
            event(new UnitConfigurationChanged($configuration));
        });
    }
}
