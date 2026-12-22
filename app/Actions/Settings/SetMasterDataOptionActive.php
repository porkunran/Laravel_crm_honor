<?php

namespace App\Actions\Settings;

use App\Models\MasterDataOption;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetMasterDataOptionActive
{
    public function handle(MasterDataOption $option, bool $active): void
    {
        if (! $active && $option->isLocked()) {
            throw ValidationException::withMessages(['option' => "{$option->label} is needed by the CRM. You can rename it, but not switch it off."]);
        }

        DB::transaction(fn () => $option->update(['is_active' => $active]));
    }
}
