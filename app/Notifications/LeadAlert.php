<?php

namespace App\Notifications;

use App\Domain\Support\WorkingHours;
use App\Enums\AlertKind;
use App\Models\User;
use App\Notifications\Channels\WhatsAppChannel;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** One alert: kept in the notification centre until read, and sent by email. */
class LeadAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly AlertKind $kind, public readonly string $title, public readonly string $body, public readonly string $url) {}

    /** @return list<string> */
    public function via(User $user): array
    {
        return array_values(array_filter(['database', $this->kind->sendsEmail() ? 'mail' : null, $this->kind->isUrgent() && WhatsAppChannel::reaches($user) ? WhatsAppChannel::class : null]));
    }

    /** Nobody's phone buzzes at night: WhatsApp waits until the working day starts. */
    public function withDelay(User $user, string $channel): ?CarbonImmutable
    {
        $now = CarbonImmutable::now();
        $opens = app(WorkingHours::class)->clamp($now);

        return $channel === WhatsAppChannel::class && $opens->gt($now) ? $opens : null;
    }

    /**
     * The bell updates at once; email waits for the queue.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return ['database' => 'sync'];
    }

    /** @return array<string, string> */
    public function toArray(User $user): array
    {
        return ['kind' => $this->kind->value, 'category' => $this->kind->category(), 'title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }

    public function toMail(User $user): MailMessage
    {
        return (new MailMessage)->subject($this->title)->greeting("Hello {$user->name},")->line($this->title)->line($this->body)->action('Open in CRM', url($this->url));
    }
}
