<?php

namespace App\Rules;

use App\Enums\BadgeColour;
use App\Enums\SystemStage;
use App\Models\MasterDataGroup;
use App\Models\MasterDataOption;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class MasterDataOptionRules
{
    /** @return array<string, list<mixed>> */
    public static function rules(MasterDataGroup $group, ?MasterDataOption $option = null): array
    {
        $needsMeaning = $group->key === 'stage' && ! $option?->isLocked();

        return [
            'label' => ['required', 'string', 'max:100', Rule::unique('master_data_options', 'label')->where('group_id', $group->id)->ignore($option)],
            'colour' => ['nullable', Rule::enum(BadgeColour::class)],
            'system_meaning' => [$needsMeaning ? 'required' : 'nullable', Rule::enum(SystemStage::class)],
        ];
    }

    /** The value must be an option of this list. */
    public static function choice(string $group): Exists
    {
        return Rule::exists('master_data_options', 'id')->where(fn ($query) => $query
            ->whereIn('group_id', MasterDataGroup::query()->where('key', $group)->select('id')));
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'label.unique' => 'This list already has an option with that name',
            'label.*' => 'Enter a name of up to 100 characters',
            'colour.*' => 'Choose a colour from the list',
            'system_meaning.*' => 'Choose what this stage means to the CRM',
        ];
    }
}
