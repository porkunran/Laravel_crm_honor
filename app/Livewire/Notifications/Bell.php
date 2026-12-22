<?php

namespace App\Livewire\Notifications;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/** The unread count in the top bar, refreshed every 30 seconds. A new alert also shows as a snackbar. */
#[On('notifications-read')]
class Bell extends Component
{
    public int $unread = 0;

    public function mount(): void
    {
        $this->unread = $this->user()->unreadNotifications()->count();
    }

    public function refresh(): void
    {
        $now = $this->user()->unreadNotifications()->count();

        if ($now > $this->unread && $latest = $this->user()->unreadNotifications()->first()) {
            $this->dispatch('snackbar', message: (string) $latest->data['title'], type: 'success');
        }

        $this->unread = $now;
    }

    public function render(): View
    {
        $this->unread = $this->user()->unreadNotifications()->count();

        return view('livewire.notifications.bell');
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
