<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdateSettings;
use App\Domain\Support\Settings;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Settings')]
class General extends Component
{
    use WithFormFeedback;

    /** @var array<string, mixed> keyed by setting key with "." written as "_" */
    public array $values = [];

    public function mount(Settings $settings): void
    {
        $this->authorize('viewAny', Setting::class);

        foreach ($settings->all() as $key => $value) {
            $this->values[$this->field($key)] = $value;
        }
    }

    public function updated(string $property): void
    {
        if (array_key_exists($property, $this->settingRules())) {
            $this->validateOnly($property, $this->settingRules(), $this->messages(), attributes: $this->labels());
        }
    }

    public function save(UpdateSettings $action): void
    {
        $this->authorize('create', Setting::class);

        $this->submit(function () use ($action) {
            $data = $this->validate($this->settingRules(), $this->messages(), attributes: $this->labels());
            $values = [];

            foreach (array_keys(Settings::definitions()) as $key) {
                $values[$key] = $data['values'][$this->field($key)];
            }

            /** @var User $actor */
            $actor = Auth::user();
            $action->handle($values, $actor);
        });

        $this->notify('Settings saved');
    }

    public function render(): View
    {
        return view('livewire.settings.general', ['definitions' => Settings::definitions(), 'labels' => $this->labels()]);
    }

    private function field(string $key): string
    {
        return str_replace('.', '_', $key);
    }

    /** @return array<string, list<mixed>> */
    private function settingRules(): array
    {
        return collect(Settings::definitions())->mapWithKeys(fn (array $definition, string $key) => ["values.{$this->field($key)}" => $definition['rules']])->all();
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return collect(Settings::definitions())->filter(fn (array $definition) => isset($definition['message']))
            ->mapWithKeys(fn (array $definition, string $key) => ["values.{$this->field($key)}.*" => $definition['message']])->all();
    }

    /** @return array<string, string> */
    private function labels(): array
    {
        return collect(Settings::definitions())->mapWithKeys(fn (array $definition, string $key) => ["values.{$this->field($key)}" => $definition['label']])->all();
    }
}
