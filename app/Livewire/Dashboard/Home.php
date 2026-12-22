<?php

namespace App\Livewire\Dashboard;

use App\Enums\EventStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Listeners\RecordAuthentication;
use App\Models\ChannelPartner;
use App\Models\InboundEvent;
use App\Models\Integration;
use App\Models\Team;
use App\Models\User;
use App\Queries\BookingListQuery;
use App\Queries\FollowUpAgenda;
use App\Queries\LeadListQuery;
use App\Queries\PartnerPage;
use App\Queries\VisitListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Home')]
#[On('lead-updated')]
class Home extends Component
{
    /** Alerts that arrived while the person was signed out; shown once after they sign in. */
    #[Locked]
    public int $waiting = 0;

    public function mount(): void
    {
        $this->waiting = (int) session()->pull(RecordAuthentication::ALERTS_WAITING, 0);
    }

    public function render(LeadListQuery $leads, FollowUpAgenda $agenda, VisitListQuery $visits, BookingListQuery $bookings, PartnerPage $partners): View
    {
        /** @var User $user */
        $user = Auth::user();

        $counts = $leads->counts($user);
        $overdue = $agenda->overdue($user);
        $today = $agenda->due($user, CarbonImmutable::today(), CarbonImmutable::today()->endOfDay());

        return view('livewire.dashboard.home', [
            'user' => $user,
            'attention' => array_filter([
                ['New leads not contacted in time', $counts['late'], route('leads.index', ['show' => 'late']), 'danger'],
                ['Overdue follow-ups', $counts['overdue'], route('follow-ups'), 'warning'],
                ['Visits waiting for feedback', $visits->needingFeedback($user)->count(), route('visits'), 'warning'],
                ['Bookings with overdue payments', $bookings->get($user, 'overdue')->count(), route('bookings.index', ['show' => 'overdue']), 'danger'],
                ['Broker claims to decide', $user->can('viewAny', ChannelPartner::class) ? $partners->claims($user)->count() : 0, route('partners'), 'warning'],
                ['Leads with no owner', $user->can(PermissionName::ViewTeam->value) ? $counts['unassigned'] : 0, route('leads.index', ['show' => 'unassigned']), 'warning'],
                ['Enquiries to review', $user->can('viewAny', InboundEvent::class) ? InboundEvent::query()->where('status', EventStatus::Review)->count() : 0, route('settings.integrations').'#review', 'warning'],
                ['Integrations with a problem', $user->can('viewAny', Integration::class) ? Integration::query()->where('is_enabled', true)->whereNotNull('last_error')->count() : 0, route('settings.integrations'), 'danger'],
                ['Stale leads', $counts['stale'], route('leads.index', ['show' => 'stale']), 'neutral'],
            ], fn (array $row) => $row[1] > 0),
            'openLeads' => $counts['all'],
            'todayTotal' => $overdue->count() + $today->count(),
            'followUps' => $overdue->concat($today)->take(6),
            'steps' => $user->can(PermissionName::ManageUsers->value) ? $this->setupSteps() : [],
        ]);
    }

    /** @return list<array{title: string, text: string, done: bool, route: string}> */
    private function setupSteps(): array
    {
        return [
            [
                'title' => 'Add your sales managers',
                'text' => 'They get an email to choose a password and set up two-step sign-in.',
                'done' => User::query()->role(RoleName::Manager->value)->exists(),
                'route' => route('people'),
            ],
            [
                'title' => 'Create a team with a manager',
                'text' => 'A manager sees the records of everyone in their team.',
                'done' => Team::query()->whereNotNull('manager_id')->exists(),
                'route' => route('teams'),
            ],
            [
                'title' => 'Add your sales executives to a team',
                'text' => 'Executives see only their own customers and leads.',
                'done' => User::query()->role(RoleName::Executive->value)->whereNotNull('team_id')->exists(),
                'route' => route('people'),
            ],
        ];
    }
}
