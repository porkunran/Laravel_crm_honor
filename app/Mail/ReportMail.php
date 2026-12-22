<?php

namespace App\Mail;

use App\Domain\Reports\Period;
use App\Enums\ReportKind;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The daily, weekly or monthly report. Made inside a queued job, so it is sent straight away. */
class ReportMail extends Mailable
{
    /** @param  array<string, mixed>  $data  from EmailReport */
    public function __construct(public readonly ReportKind $kind, public readonly array $data) {}

    public function envelope(): Envelope
    {
        /** @var Period $period */
        $period = $this->data['period'];

        return new Envelope(subject: $this->kind === ReportKind::Daily
            ? "Your day: {$this->data['todayTotal']} follow-ups, {$this->data['overdueTotal']} overdue, {$this->data['visitsTotal']} visits"
            : "{$this->kind->label()}: {$period->label()}");
    }

    public function content(): Content
    {
        return new Content(view: $this->kind === ReportKind::Daily ? 'mail.report-daily' : 'mail.report-summary', with: $this->data + ['kind' => $this->kind, 'link' => $this->kind->url($this->data['period'])]);
    }
}
