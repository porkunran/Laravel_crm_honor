<?php

namespace App\Mail;

use App\Domain\Support\DateText;
use App\Domain\Support\PhoneNumber;
use App\Domain\Support\Settings;
use App\Models\SiteVisit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the customer about their site visit: planned, moved, cancelled, or a reminder (tomorrow, today). */
class VisitMessage extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param  'planned'|'moved'|'cancelled'|'tomorrow'|'today'  $kind */
    public function __construct(public SiteVisit $visit, public string $kind) {}

    public function envelope(): Envelope
    {
        $assignee = $this->visit->assignee()->first();

        return new Envelope(
            replyTo: $assignee ? [new Address($assignee->email, $assignee->name)] : [],
            subject: match ($this->kind) {
                'planned' => 'Your site visit is booked',
                'moved' => 'Your site visit has a new time',
                'cancelled' => 'Your site visit is cancelled',
                default => 'Reminder: your site visit '.$this->kind,
            },
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.customer-message', with: ['body' => self::wording($this->visit, $this->kind)]);
    }

    /** The same words are used for the ready-made WhatsApp message. */
    public static function wording(SiteVisit $visit, string $kind): string
    {
        $visit->loadMissing(['customer', 'project.locality', 'assignee']);

        $when = $visit->scheduled_at->format('l, d/m/Y').' at '.DateText::time($visit->scheduled_at);
        $company = app(Settings::class)->string('company.name');
        $project = $visit->project ? "{$company}, {$visit->project->name}" : $company;
        $place = $visit->project ? implode(', ', array_filter([$visit->project->address, $visit->project->locality?->name])) : '';
        $contact = $visit->assignee ? $visit->assignee->name.($visit->assignee->phone ? ', '.PhoneNumber::display($visit->assignee->phone) : '') : null;

        return implode("\n", array_filter([
            "Hello {$visit->customer->name},",
            match ($kind) {
                'planned' => "Your visit to {$project} is booked for {$when}.",
                'moved' => "Your visit to {$project} is now on {$when}.",
                'cancelled' => "Your visit to {$project} on {$when} is cancelled. Reply to choose another day.",
                default => "A reminder of your visit to {$project} {$kind}: {$when}.",
            },
            $place !== '' && $kind !== 'cancelled' ? "Address: {$place}" : null,
            $visit->pickup->value === 'cab' && $kind !== 'cancelled' ? 'We will pick you up'.($visit->pickup_address ? " from {$visit->pickup_address}" : '').'.' : null,
            $contact ? "Your contact: {$contact}" : null,
        ]));
    }
}
