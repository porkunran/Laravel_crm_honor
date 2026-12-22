<?php

namespace App\Jobs;

use App\Actions\Matches\DeliverMatchMessage;
use App\Actions\Matches\UpdateMatch;
use App\Enums\AlertKind;
use App\Integrations\Exceptions\MetaError;
use App\Models\ProjectMatch;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Sends one message about a matching project. If it cannot be sent, the match waits again and the sender is told. */
class SendMatchMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param  'whatsapp'|'email'  $channel */
    public function __construct(public readonly ProjectMatch $match, public readonly string $channel, public readonly User $sender)
    {
        $this->afterCommit();
    }

    public function handle(DeliverMatchMessage $deliver): void
    {
        try {
            $deliver->handle($this->match, $this->channel, $this->sender);
        } catch (MetaError $exception) {
            $exception->isTemporary ? throw $exception : $this->fail($exception);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(UpdateMatch::class)->notSent($this->match);

        $why = $exception instanceof MetaError ? $exception->getMessage() : 'The message could not be sent';
        $this->sender->notify(new LeadAlert(AlertKind::MessageFailed, "Not sent to {$this->match->customer->name}", "{$this->match->project->name}: {$why}. Call them instead.", route('matches', ['project' => $this->match->project_id], absolute: false)));
    }
}
