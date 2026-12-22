<?php

namespace App\Integrations\Mail;

use Carbon\CarbonImmutable;
use Webklex\PHPIMAP\Message;

/** An email reduced to what the parsers read. */
final readonly class IncomingMail
{
    public function __construct(public string $id, public string $from, public string $subject, public string $text, public string $html, public CarbonImmutable $sentAt) {}

    public static function fromMessage(Message $message): self
    {
        $from = mb_strtolower((string) ($message->getFrom()->first()->mail ?? ''));
        $subject = self::clean((string) $message->getSubject());
        $text = self::clean($message->getTextBody());
        $html = self::clean($message->getHTMLBody());
        $date = $message->getDate()->first();

        // A few senders leave out the message ID; the content identifies those.
        $id = trim((string) $message->getMessageId(), "<> \t\r\n") ?: 'sha256:'.hash('sha256', $from.$subject.$date.$text.$html);

        return new self(mb_substr($id, 0, 190), $from, $subject, $text, $html, $date ? CarbonImmutable::parse($date)->setTimezone(config('app.timezone')) : CarbonImmutable::now());
    }

    /** @return array{from: string, subject: string, text: string, html: string} */
    public function payload(): array
    {
        return ['from' => $this->from, 'subject' => $this->subject, 'text' => $this->text, 'html' => $this->html];
    }

    /** Bad bytes in an email must not stop it from being saved. */
    private static function clean(string $text): string
    {
        return mb_strcut(mb_scrub($text, 'UTF-8'), 0, 500_000);
    }
}
