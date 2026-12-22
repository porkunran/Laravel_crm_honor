<?php

namespace App\Livewire\Leads;

use App\Actions\Leads\CreateLead;
use App\Domain\Leads\AssignmentResolver;
use App\Domain\Leads\NextStep;
use App\Domain\Support\Money;
use App\Domain\Support\PhoneNumber;
use App\Enums\FollowUpType;
use App\Livewire\Concerns\WithFormFeedback;
use App\Livewire\Concerns\WithLocalities;
use App\Livewire\Concerns\WithNextStep;
use App\Models\ChannelPartner;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\Project;
use App\Models\User;
use App\Rules\LeadRules;
use App\Rules\RequirementRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('New lead')]
class Create extends Component
{
    use WithFormFeedback, WithLocalities, WithNextStep;

    public const LABELS = [
        'mobile' => 'Mobile number', 'name' => 'Name', 'email' => 'Email', 'source_id' => 'Source', 'project_id' => 'Project', 'channel_partner_id' => 'Broker', 'bhk' => 'Bedrooms', 'budget_min' => 'Minimum budget', 'budget_max' => 'Maximum budget',
        'locality_ids' => 'Preferred locations', 'next_choice' => 'First follow-up', 'next_date' => 'Date', 'next_time' => 'Time', 'message' => 'Note',
    ];

    /** Opens the form for a known customer: /leads/new?customer=12 */
    #[Url(except: null)]
    public ?int $customer = null;

    public string $mobile = '';

    public string $name = '';

    public string $email = '';

    public string $source_id = '';

    public string $project_id = '';

    public ?int $channel_partner_id = null;

    public string $bhk = '';

    public string $budget_min = '';

    public string $budget_max = '';

    public string $message = '';

    public function mount(): void
    {
        $this->authorize('create', Lead::class);
        $this->next_choice = 'in_15';

        if ($customer = $this->customer ? Customer::find($this->customer) : null) {
            $this->authorize('view', $customer);
            $this->mobile = PhoneNumber::display($customer->primary_phone);
            $this->fillFrom($customer);
        }
    }

    public function updated(string $property): void
    {
        // The mobile is looked up while typing; it is only wrong once the person moves on or saves.
        if ($property === 'mobile') {
            if ($known = $this->known()) {
                $this->fillFrom($known);
                $this->resetValidation('mobile');
            }

            return;
        }

        if (array_key_exists($property, self::LABELS) && ! str_starts_with($property, 'next_')) {
            $this->validateOnly($property, LeadRules::rules($this->all()), LeadRules::messages());

            // Filling one budget box clears "enter a minimum or maximum" on the other.
            if ($property === 'budget_max' && $this->budget_min === '') {
                $this->resetValidation('budget_min');
            }
        }
    }

    public function save(CreateLead $action): void
    {
        $this->authorize('create', Lead::class);

        /** @var User $actor */
        $actor = Auth::user();

        $lead = $this->submit(function () use ($action, $actor) {
            $data = $this->validate(LeadRules::rules($this->all()) + $this->nextStepRules(), LeadRules::messages() + $this->nextStepMessages());
            $data['project_id'] = $data['project_id'] === LeadRules::ANY_PROJECT ? null : (int) $data['project_id'];
            $data['source_id'] = (int) $data['source_id'];
            $data['channel_partner_id'] = LeadRules::isBrokerSource($this->source_id) ? $data['channel_partner_id'] : null;

            return $action->handle(RequirementRules::values($data), new NextStep(FollowUpType::Call, $this->nextAt(), 'First call'), $actor);
        });

        $owner = $lead->owner()->first();
        $who = $owner?->is($actor) ? 'you' : ($owner->name ?? 'nobody yet');
        session()->flash('snackbar', $lead->wasRecentlyCreated ? "Lead saved and assigned to {$who}" : "Added to the open lead {$lead->code}, with {$who}");

        $actor->can('view', $lead) ? $this->redirectRoute('leads.show', $lead) : $this->redirectRoute('leads.index');
    }

    public function render(AssignmentResolver $resolver): View
    {
        $known = $this->known();
        $project = ctype_digit($this->project_id) ? Project::find((int) $this->project_id) : null;
        $amounts = array_filter([Money::parse($this->budget_min), Money::parse($this->budget_max)]);

        return view('livewire.leads.create', [
            'known' => $known,
            'canOpenKnown' => $known && Auth::user()?->can('view', $known),
            'openLead' => $known && $this->project_id !== '' ? $known->leads()->open()->where('project_id', $project?->id)->first() : null,
            'lastLead' => $known?->leads()->with(['stage', 'lostReason', 'disqualifyReason', 'project'])->latest('id')->first(),
            'assignment' => $resolver->resolve($known, $project),
            'budgetText' => $amounts ? 'Saved as '.implode(' – ', array_map(Money::full(...), $amounts)) : 'Fill one or both. "45" means 45 lakh; use Cr for crore.',
            'sources' => LeadSource::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all(),
            'projects' => [LeadRules::ANY_PROJECT => 'Any / not sure'] + Project::query()->takingEnquiries()->orderBy('name')->pluck('name', 'id')->all(),
            'brokers' => LeadRules::isBrokerSource($this->source_id) ? ChannelPartner::choices() : null,
            'localityNames' => $this->localityNames(),
            'nextOptions' => $this->nextOptions(['in_15', 'today_6pm', 'pick']),
        ]);
    }

    private function known(): ?Customer
    {
        $phone = PhoneNumber::toE164($this->mobile);

        return $phone ? Customer::query()->with('owner')->where('primary_phone', $phone)->first() : null;
    }

    private function fillFrom(Customer $customer): void
    {
        // A colleague's customer is shown by name and owner only.
        $this->name = $this->name ?: $customer->name;

        if (Auth::user()?->can('view', $customer)) {
            $this->email = $this->email ?: (string) $customer->email;
        }
    }
}
