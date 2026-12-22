<?php

namespace App\Jobs;

use App\Actions\WhatsApp\SendVisitWhatsApp;
use App\Integrations\Exceptions\MetaError;
use App\Models\SiteVisit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendVisitReminderOnWhatsApp implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public readonly SiteVisit $visit) {}

    public function handle(SendVisitWhatsApp $send): void
    {
        try {
            $send->handle($this->visit);
        } catch (MetaError $exception) {
            $exception->isTemporary ? throw $exception : $this->fail($exception);
        }
    }
}
