<?php

namespace App\Livewire\Settings;

use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Audit log')]
class AuditLog extends Component
{
    use WithPagination;

    public const AREAS = ['auth' => 'Sign-in', 'users' => 'People', 'teams' => 'Teams', 'master_data' => 'Lists', 'localities' => 'Locations', 'settings' => 'Settings', 'leads' => 'Leads', 'customers' => 'Customers', 'projects' => 'Projects', 'units' => 'Units', 'visits' => 'Site visits', 'bookings' => 'Bookings', 'partners' => 'Brokers', 'imports' => 'Imports', 'integrations' => 'Integrations'];

    /** Column names as people know them; anything else is shown as a plain word. */
    public const FIELDS = ['phone' => 'Mobile', 'whatsapp_phone' => 'WhatsApp', 'is_active' => 'Active', 'takes_new_leads' => 'Gets new leads', 'label' => 'Name', 'system_meaning' => 'Meaning', 'aliases' => 'Other spellings', 'manager.name' => 'Manager', 'team.name' => 'Team', 'corridor.name' => 'Corridor', 'primary_phone' => 'Mobile', 'do_not_contact_at' => 'Do not contact since', 'locality.name' => 'Location', 'unit_label' => 'Unit', 'carpet_sqft' => 'Carpet area', 'saleable_sqft' => 'Saleable area', 'possession_on' => 'Possession', 'rera_number' => 'RERA number', 'commission_type' => 'Commission type', 'commission_value' => 'Commission', 'rate_per_saleable_sqft' => 'Rate per sq ft', 'agreement_on' => 'Agreement signed', 'registered_on' => 'Registered on', 'handed_over_on' => 'Handed over on', 'cancelled_at' => 'Cancelled', 'refund_amount' => 'Refund', 'refunded_on' => 'Refund paid on', 'paid_on' => 'Paid on', 'payment_reference' => 'Payment reference', 'booking_documents' => 'Opens booking documents'];

    #[Url(except: '')]
    public string $area = '';

    #[Url(except: '')]
    public string $person = '';

    #[Url(except: '')]
    public ?string $from = '';

    #[Url(except: '')]
    public ?string $to = '';

    public function mount(): void
    {
        $this->authorize('viewAny', AuditEntry::class);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $this->authorize('viewAny', AuditEntry::class);

        return view('livewire.settings.audit-log', [
            'entries' => AuditEntry::query()
                ->with(['causer' => fn ($query) => $query->withTrashed(), 'subject'])
                ->when(array_key_exists($this->area, self::AREAS), fn (Builder $query) => $query->where('log_name', $this->area))
                ->when($this->person !== '', fn (Builder $query) => $query->where('causer_type', User::class)->where('causer_id', (int) $this->person))
                ->when($this->date($this->from), fn (Builder $query, Carbon $date) => $query->where('created_at', '>=', $date))
                ->when($this->date($this->to), fn (Builder $query, Carbon $date) => $query->where('created_at', '<', $date->addDay()))
                ->orderByDesc('id')
                ->paginate(25),
            'people' => User::withTrashed()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }

    private function date(?string $value): ?Carbon
    {
        return Carbon::canBeCreatedFromFormat((string) $value, 'Y-m-d') ? Carbon::createFromFormat('!Y-m-d', (string) $value) : null;
    }
}
