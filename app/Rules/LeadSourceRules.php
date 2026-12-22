<?php

namespace App\Rules;

use App\Models\LeadSource;
use Illuminate\Validation\Rule;

final class LeadSourceRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(?LeadSource $source = null): array
    {
        return ['name' => ['required', 'string', 'max:100', Rule::unique('lead_sources', 'name')->ignore($source)]];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['name.unique' => 'There is already a source with that name', 'name.*' => 'Enter a name of up to 100 characters'];
    }
}
