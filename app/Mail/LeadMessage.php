<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** A message an executive wrote to a customer. Replies go straight to the executive. */
class LeadMessage extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $subjectLine, public string $body, public User $sender) {}

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: [new Address($this->sender->email, $this->sender->name)], subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.lead-message');
    }
}
