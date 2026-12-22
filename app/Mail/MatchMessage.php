<?php

namespace App\Mail;

use App\Actions\Projects\AddProjectMedia;
use App\Domain\Matching\Outreach;
use App\Enums\MediaKind;
use App\Models\ProjectMatch;
use App\Models\ProjectMedia;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/** Tells a customer about a project that fits, with the brochure when there is one. Replies go to the sender. */
class MatchMessage extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ProjectMatch $match, public User $sender) {}

    public function envelope(): Envelope
    {
        return new Envelope(replyTo: [new Address($this->sender->email, $this->sender->name)], subject: app(Outreach::class)->subject($this->match));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.customer-message', with: ['body' => app(Outreach::class)->message($this->match, $this->sender)]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $brochure = ProjectMedia::query()->where('project_id', $this->match->project_id)->where('kind', MediaKind::Brochure)->latest('id')->first();

        return $brochure && Storage::disk(AddProjectMedia::DISK)->exists($brochure->path)
            ? [Attachment::fromStorageDisk(AddProjectMedia::DISK, $brochure->path)->as($brochure->original_name)->withMime($brochure->mime)] : [];
    }
}
