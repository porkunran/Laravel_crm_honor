<?php

namespace App\Actions\CustomFields;

use App\Models\CustomFieldDefinition;
use Illuminate\Support\Facades\DB;

/** A hidden field leaves the forms and filters. Its answers are kept and come back with it. */
class SetCustomFieldActive
{
    public function handle(CustomFieldDefinition $definition, bool $active): void
    {
        DB::transaction(fn () => $definition->update(['is_active' => $active]));
    }
}
