<?php

namespace App\Notifications;

use App\Domain\Support\Settings;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UserInvited extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /** @return list<string> */
    public function via(User $user): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        $company = app(Settings::class)->string('company.name');

        return (new MailMessage)
            ->subject("Your {$company} CRM account")
            ->greeting("Hello {$user->name},")
            ->line("You have been added to the {$company} CRM. Choose a password to start.")
            ->action('Choose a password', route('password.reset', ['token' => $this->token, 'email' => $user->email]))
            ->line('This link works for '.config('auth.passwords.users.expire').' minutes. After that, use "Forgot password" on the sign-in page to get a new one.');
    }
}
