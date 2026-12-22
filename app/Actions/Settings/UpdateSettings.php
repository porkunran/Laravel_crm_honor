<?php

namespace App\Actions\Settings;

use App\Domain\Support\Settings;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateSettings
{
    public function __construct(private readonly Settings $settings) {}

    /** @param  array<string, mixed>  $values  keyed by setting key */
    public function handle(array $values, User $actor): void
    {
        $current = $this->settings->all();
        $definitions = Settings::definitions();
        $old = $new = [];

        foreach (array_intersect_key($values, $definitions) as $key => $value) {
            $value = $definitions[$key]['type'] === 'integer' ? (int) $value : trim((string) $value);

            if ($value !== $current[$key]) {
                $old[$definitions[$key]['label']] = $current[$key];
                $new[$definitions[$key]['label']] = $value;
                $changes[$key] = $value;
            }
        }

        if (empty($changes)) {
            return;
        }

        DB::transaction(function () use ($changes, $old, $new, $actor) {
            foreach ($changes as $key => $value) {
                Setting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $actor->id]);
            }

            activity('settings')->causedBy($actor)->event('updated')
                ->withProperties(['old' => $old, 'attributes' => $new])->log('Changed settings');
        });

        $this->settings->forget();
    }
}
