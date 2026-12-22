<?php

namespace App\Livewire\Integrations;

use App\Enums\IntegrationKind;
use App\Integrations\Clients\Turnstile;
use App\Models\Integration;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/** The ready-made enquiry form: the line to paste into a website, for each page that needs its own. */
#[On('integrations-changed')]
class HostedForm extends Component
{
    public string $form = '';

    public string $project = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Integration::class);
    }

    public function render(Turnstile $turnstile): View
    {
        $projects = Project::query()->takingEnquiries()->orderBy('name')->pluck('name', 'name')->all();
        $chosen = array_filter(['form' => trim(mb_substr($this->form, 0, 100)), 'project' => array_key_exists($this->project, $projects) ? $this->project : '']);
        $attributes = implode('', array_map(fn (string $name, string $value) => ' data-'.$name.'="'.e($value).'"', array_keys($chosen), $chosen));
        $address = route('enquiry-form', $chosen);

        return view('livewire.integrations.hosted-form', [
            'projects' => $projects,
            'script' => '<script src="'.asset('enquiry-form.js').'"'.$attributes.' async></script>',
            'iframe' => '<iframe src="'.e($address).'" title="Enquiry form" style="width:100%;height:720px;border:0"></iframe>',
            'address' => $address,
            'hasTurnstile' => $turnstile->isOn(Integration::of(IntegrationKind::Website)),
        ]);
    }
}
