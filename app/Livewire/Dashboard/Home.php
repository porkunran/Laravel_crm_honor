<?php

namespace App\Livewire\Dashboard;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Home')]
class Home extends Component
{
    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();

        return view('livewire.dashboard.home', [
            'user' => $user,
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
