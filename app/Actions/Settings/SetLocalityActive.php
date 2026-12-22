<?php

namespace App\Actions\Settings;

use App\Models\Locality;
use Illuminate\Support\Facades\DB;

class SetLocalityActive
{
    public function handle(Locality $locality, bool $active): void
    {
        DB::transaction(fn () => $locality->update(['is_active' => $active]));
    }
}
