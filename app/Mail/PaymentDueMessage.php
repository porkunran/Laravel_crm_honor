<?php

namespace App\Mail;

use App\Domain\Support\Money;
use App\Domain\Support\Settings;
use App\Models\PaymentMilestone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the customer about a payment that is due in the next days. */
class PaymentDueMessage extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public PaymentMilestone $milestone, public int $amount) {}

    public function envelope(): Envelope
    {
        $owner = $this->milestone->booking->lead->owner()->first();

        return new Envelope(replyTo: $owner ? [new Address($owner->email, $owner->name)] : [], subject: "Payment due on {$this->milestone->due_on?->format('d/m/Y')}");
    }

    public function content(): Content
    {
        $booking = $this->milestone->booking;

        return new Content(view: 'mail.customer-message', with: ['body' => implode("\n", [
            "Hello {$booking->customer->name},",
            'A payment of '.Money::full($this->amount)." for {$booking->project->name}, unit {$booking->unit_label} is due on {$this->milestone->due_on?->format('d/m/Y')} ({$this->milestone->title}).",
            'If you have already paid, please reply with the payment reference.',
            app(Settings::class)->string('company.name'),
        ])]);
    }
}
