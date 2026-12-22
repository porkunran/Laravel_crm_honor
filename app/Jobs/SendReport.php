<?php

namespace App\Jobs;

use App\Domain\Reports\ReportScope;
use App\Enums\ReportKind;
use App\Mail\ReportMail;
use App\Models\User;
use App\Queries\EmailReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** One report email to one person, so that one bad address holds up nobody else. */
class SendReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 120;

    /** @param  string|null  $email  someone without a sign-in, who gets the whole company's numbers */
    public function __construct(public readonly ReportKind $kind, public readonly string $day, public readonly ?User $user, public readonly ?string $email = null)
    {
        $this->afterCommit();
    }

    public function handle(EmailReport $report): void
    {
        // Someone may have been switched off since.
        if ($this->user && ! $this->user->is_active) {
            return;
        }

        $address = $this->user->email ?? $this->email;

        if ($address === null) {
            return;
        }

        $day = CarbonImmutable::parse($this->day);
        $data = $this->kind === ReportKind::Daily && $this->user
            ? $report->daily($this->user, $day)
            : $report->summary($this->kind, $this->user ? ReportScope::for($this->user) : ReportScope::company(), $day);

        Mail::to($address)->send(new ReportMail($this->kind, $data + ['name' => $this->user?->name]));
    }
}
