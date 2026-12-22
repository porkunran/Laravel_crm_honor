<?php

namespace App\Livewire\Partners;

use App\Actions\Partners\ApproveCommission;
use App\Actions\Partners\PayCommission;
use App\Actions\Partners\SavePartner;
use App\Actions\Partners\SavePartnerRate;
use App\Domain\Support\Money;
use App\Domain\Support\PhoneNumber;
use App\Enums\CommissionType;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\ChannelPartner;
use App\Models\PartnerCommission;
use App\Models\Project;
use App\Rules\BudgetAmount;
use App\Rules\PartnerRules;
use App\Rules\ProjectRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The forms on the Brokers page: details, own rates, approving and paying a commission. */
class PartnerSheet extends Component
{
    use WithActor, WithFormFeedback;

    public const STEPS = ['broker' => 'Broker saved', 'rates' => 'Rate saved', 'approve' => 'Commission approved', 'pay' => 'Payment recorded'];

    public const LABELS = ['name' => 'Name', 'firm' => 'Firm', 'mobile' => 'Mobile', 'email' => 'Email', 'rera_number' => 'RERA number', 'project_id' => 'Project', 'rate_type' => 'Commission', 'rate_value' => 'Rate', 'amount' => 'Amount', 'paid_on' => 'Paid on', 'reference' => 'Reference'];

    public bool $open = false;

    #[Locked]
    public string $step = 'broker';

    #[Locked]
    public ?int $recordId = null;

    public string $name = '';

    public string $firm = '';

    public string $mobile = '';

    public string $email = '';

    public string $rera_number = '';

    public bool $is_active = true;

    public string $project_id = '';

    public string $rate_type = '';

    public string $rate_value = '';

    public string $amount = '';

    public ?string $paid_on = null;

    public string $reference = '';

    #[On('open-partner')]
    public function show(string $step, ?int $id = null): void
    {
        abort_unless(array_key_exists($step, self::STEPS), 404);
        $this->step = $step;
        $this->recordId = $id;
        $this->reset('name', 'firm', 'mobile', 'email', 'rera_number', 'is_active', 'project_id', 'rate_type', 'rate_value', 'amount', 'reference');
        $this->paid_on = today()->toDateString();
        $this->clearFormFeedback();

        if ($step === 'broker' || $step === 'rates') {
            $partner = $this->partner();
            abort_if($step === 'rates' && ! $partner, 404);

            if ($partner) {
                $this->name = $partner->name;
                $this->firm = (string) $partner->firm;
                $this->mobile = PhoneNumber::display($partner->phone);
                $this->email = (string) $partner->email;
                $this->rera_number = (string) $partner->rera_number;
                $this->is_active = $partner->is_active;
            }
        } else {
            $this->amount = (string) $this->commission()->amount;
        }

        $this->open = true;
    }

    public function updatedProjectId(): void
    {
        $rate = $this->partner()?->rates()->where('project_id', (int) $this->project_id)->first();
        $this->rate_type = $rate->commission_type->value ?? '';
        $this->rate_value = $rate ? (string) (float) $rate->commission_value : '';
        $this->resetValidation();
    }

    public function save(): void
    {
        match ($this->step) {
            'broker' => $this->saveBroker(),
            'rates' => $this->saveRate(),
            'approve' => $this->approve(),
            default => $this->pay(),
        };

        $this->notify(self::STEPS[$this->step]);
        $this->dispatch('partners-updated');

        // Several projects are often set one after the other.
        $this->step === 'rates' ? $this->reset('project_id', 'rate_type', 'rate_value') : $this->open = false;
    }

    public function render(): View
    {
        $forBroker = in_array($this->step, ['broker', 'rates'], true);
        $partner = $this->open && $forBroker ? $this->partner() : null;

        return view('livewire.partners.partner-sheet', [
            'partner' => $partner,
            'commission' => $this->open && ! $forBroker ? $this->commission() : null,
            'projects' => $partner && $this->step === 'rates' ? Project::query()->orderBy('name')->get() : collect(),
            'rates' => $partner && $this->step === 'rates' ? $partner->rates()->get()->keyBy('project_id') : collect(),
            'maySetRates' => $partner && $this->actor()->can('setRates', $partner),
        ]);
    }

    private function saveBroker(): void
    {
        $partner = $this->partner();
        $this->submit(fn () => app(SavePartner::class)->handle($partner, $this->validate(PartnerRules::rules($partner), PartnerRules::messages())));
    }

    private function saveRate(): void
    {
        $partner = $this->partner() ?? abort(404);
        $this->authorize('setRates', $partner);

        $this->submit(function () use ($partner) {
            $this->validate(['project_id' => ['required', 'integer', Rule::exists('projects', 'id')->whereNull('deleted_at')], 'rate_type' => ['nullable', Rule::enum(CommissionType::class)], 'rate_value' => ProjectRules::commission($this->rate_type)], [
                'project_id.*' => 'Choose a project', 'rate_type.*' => 'Choose how this broker is paid', 'rate_value.required' => 'Enter the commission', 'rate_value.numeric' => 'Enter a percentage from 0.1 to 10', 'rate_value.between' => 'Enter a percentage from 0.1 to 10', 'rate_value.decimal' => 'Enter a percentage from 0.1 to 10',
            ]);
            $type = CommissionType::tryFrom($this->rate_type);

            app(SavePartnerRate::class)->handle($partner, Project::findOrFail((int) $this->project_id), $type, $type === CommissionType::Fixed ? (float) Money::parse($this->rate_value) : (float) $this->rate_value, $this->actor());
        });
    }

    private function approve(): void
    {
        $commission = $this->commission();

        $this->submit(function () use ($commission) {
            $this->validate(['amount' => ['required', new BudgetAmount(1_000)]], ['amount.required' => 'Enter the commission amount']);
            app(ApproveCommission::class)->handle($commission, (int) Money::parse($this->amount), $this->actor());
        });
    }

    private function pay(): void
    {
        $commission = $this->commission();

        $this->submit(function () use ($commission) {
            $data = $this->validate(['paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'reference' => ['required', 'string', 'max:100']], ['paid_on.*' => 'Pick the date it was paid, today or earlier', 'reference.*' => 'Enter the payment reference']);
            app(PayCommission::class)->handle($commission, $data['paid_on'], $data['reference']);
        });
    }

    private function partner(): ?ChannelPartner
    {
        $partner = $this->recordId ? ChannelPartner::findOrFail($this->recordId) : null;
        $partner ? $this->authorize('update', $partner) : $this->authorize('create', ChannelPartner::class);

        return $partner;
    }

    private function commission(): PartnerCommission
    {
        $commission = PartnerCommission::with(['partner', 'booking.customer', 'project'])->findOrFail($this->recordId);
        $this->authorize('update', $commission);

        return $commission;
    }
}
