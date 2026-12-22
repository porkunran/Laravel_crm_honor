<?php

namespace App\Livewire\Notifications;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Every alert, kept here until it is read. People only ever see their own. */
#[Title('Notifications')]
class Index extends Component
{
    use WithPagination;

    public const FILTERS = ['unread' => 'Unread', 'all' => 'All', 'leads' => 'Leads', 'follow_ups' => 'Follow-ups', 'visits' => 'Visits', 'bookings' => 'Bookings', 'matches' => 'Matches'];

    #[Url(except: 'unread')]
    public string $filter = 'unread';

    public function choose(string $filter): void
    {
        $this->filter = array_key_exists($filter, self::FILTERS) ? $filter : 'unread';
        $this->resetPage();
    }

    public function open(string $id): void
    {
        $notification = $this->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $this->redirect((string) $notification->data['url']);
    }

    public function markAllRead(): void
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);
        $this->dispatch('notifications-read');
        $this->dispatch('snackbar', message: 'All alerts marked as read', type: 'success');
    }

    public function render(): View
    {
        $notifications = $this->user()->notifications()
            ->when($this->filter === 'unread', fn ($query) => $query->whereNull('read_at'))
            ->when(in_array($this->filter, ['leads', 'follow_ups', 'visits', 'bookings', 'matches'], true), fn ($query) => $query->where('data->category', $this->filter))
            ->paginate(25);

        return view('livewire.notifications.index', ['notifications' => $notifications, 'unread' => $this->user()->unreadNotifications()->count()]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
