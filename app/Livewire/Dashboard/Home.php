<?php

namespace App\Livewire\Dashboard;

use App\Enums\EventStatus;
use App\Enums\FollowUpStatus;
use App\Enums\IntegrationKind;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Listeners\RecordAuthentication;
use App\Livewire\Concerns\WithReportFilters;
use App\Models\ChannelPartner;
use App\Models\FollowUp;
use App\Models\Import;
use App\Models\InboundEvent;
use App\Models\Integration;
use App\Models\Team;
use App\Models\User;
use App\Queries\BookingListQuery;
use App\Queries\FollowUpAgenda;
use App\Queries\GrowthReport;
use App\Queries\KpiCards;
use App\Queries\LeadListQuery;
use App\Queries\MatchInbox;
use App\Queries\PartnerPage;
use App\Queries\VisitListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Home')]
#[On('lead-updated')]
class Home extends Component
{
    use WithReportFilters;

    /** Alerts that arrived while the person was signed out; shown once after they sign in. */
    #[Locked]
    public int $waiting = 0;

    public function mount(): void
    {
        $this->waiting = (int) session()->pull(RecordAuthentication::ALERTS_WAITING, 0);
    }

    public function render(LeadListQuery $leads, FollowUpAgenda $agenda, VisitListQuery $visits, BookingListQuery $bookings, PartnerPage $partners, MatchInbox $matches, KpiCards $cards, GrowthReport $growth): View
    {
        /** @var User $user */
        $user = Auth::user();

        $counts = $leads->counts($user);
        $overdue = $agenda->overdue($user);
        $today = $agenda->due($user, CarbonImmutable::today(), CarbonImmutable::today()->endOfDay());
        $matching = $matches->counts($user);

        $isManager = $user->can(PermissionName::ViewTeam->value);
        $period = $this->chosenPeriod();
        $before = $this->comparedPeriod($period);
        $scope = $this->reportScope($user);

        return view('livewire.dashboard.home', [
            'user' => $user,
            'attention' => array_filter([
                ['New leads not contacted in time', $counts['late'], route('leads.index', ['show' => 'late']), 'danger'],
                ['Overdue follow-ups', $counts['overdue'], route('follow-ups'), 'warning'],
                ['New project matches', $matching['new'], route('matches'), 'brand'],
                ['No reply to project details', $matching['check'], route('matches', ['show' => 'check']), 'warning'],
                ['Visits waiting for feedback', $visits->needingFeedback($user)->count(), route('visits'), 'warning'],
                ['Bookings with overdue payments', $bookings->get($user, 'overdue')->count(), route('bookings.index', ['show' => 'overdue']), 'danger'],
                ['Broker claims to decide', $user->can('viewAny', ChannelPartner::class) ? $partners->claims($user)->count() : 0, route('partners'), 'warning'],
                ['Leads with no owner', $isManager ? $counts['unassigned'] : 0, route('leads.index', ['show' => 'unassigned']), 'warning'],
                ['Enquiries to review', $user->can('viewAny', InboundEvent::class) ? InboundEvent::query()->where('status', EventStatus::Review)->count() : 0, route('settings.integrations').'#review', 'warning'],
                ['Integrations with a problem', $user->can('viewAny', Integration::class) ? Integration::query()->where('is_enabled', true)->whereNotNull('last_error')->count() : 0, route('settings.integrations'), 'danger'],
                ['Stale leads', $counts['stale'], route('leads.index', ['show' => 'stale']), 'neutral'],
            ], fn (array $row) => $row[1] > 0),
            'isManager' => $isManager,
            'shown' => $period,
            'before' => $before,
            'scope' => $scope,
            'options' => $this->reportOptions($user),
            'cards' => $cards->get($scope, $period, $before, inTime: ! $isManager),
            'funnel' => $growth->funnel($scope, $period),
            'sources' => $growth->split('source_id', $scope, $period),
            'days' => $growth->days($scope, $period, byWeek: $period->days() > 45),
            'people' => $isManager ? $growth->split('user_id', $scope, $period) : [],
            'overdueBy' => $isManager ? FollowUp::query()->visibleTo($user)->where('status', FollowUpStatus::Open)->where('due_at', '<', now())->toBase()->selectRaw('ifnull(assigned_to, 0) as person, count(*) as total')->groupBy('person')->pluck('total', 'person')->all() : [],
            'urgent' => $isManager ? $leads->get($user, 'late')->limit(5)->get() : null,
            'health' => $user->can('viewAny', Integration::class) ? $this->health() : null,
            'openLeads' => $counts['all'],
            'todayTotal' => $overdue->count() + $today->count(),
            'followUps' => $overdue->concat($today)->take(6),
            'steps' => $user->can(PermissionName::ManageUsers->value) ? $this->setupSteps() : [],
        ]);
    }

    /** @return list<array{title: string, text: string, done: bool, route: string}> empty once everything is done */
    private function setupSteps(): array
    {
        $steps = [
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

        return in_array(false, array_column($steps, 'done'), true) ? $steps : [];
    }

    /** @return array{integrations: Collection<int, Integration>, import: Import|null, report: object{kind: string, sent_at: string, recipients: int}|null, backup: CarbonImmutable|null} */
    private function health(): array
    {
        /** @var object{kind: string, sent_at: string, recipients: int}|null $report */
        $report = DB::table('report_runs')->latest('sent_at')->first();

        return ['integrations' => new Collection(array_map(Integration::of(...), IntegrationKind::cases())), 'import' => Import::query()->whereNotNull('finished_at')->latest('finished_at')->first(), 'report' => $report, 'backup' => $this->lastBackup()];
    }

    /** When scripts/backup.sh last finished; it writes the time down itself. */
    private function lastBackup(): ?CarbonImmutable
    {
        $file = storage_path('framework/last-backup');
        $time = is_file($file) ? (int) file_get_contents($file) : 0;

        return $time > 0 ? CarbonImmutable::createFromTimestamp($time, config('app.timezone')) : null;
    }
}
