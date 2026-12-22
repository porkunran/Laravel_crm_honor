<?php

namespace App\Enums;

enum FollowUpType: string
{
    case Call = 'call';
    case WhatsApp = 'whatsapp';
    case Email = 'email';
    case Visit = 'visit';
    case Meeting = 'meeting';
    case ManagerReview = 'manager_review';

    public function label(): string
    {
        return match ($this) {
            self::Call => 'Call',
            self::WhatsApp => 'WhatsApp',
            self::Email => 'Email',
            self::Visit => 'Visit',
            self::Meeting => 'Office meeting',
            self::ManagerReview => 'Manager review',
        };
    }

    public function defaultTitle(): string
    {
        return match ($this) {
            self::Call => 'Follow-up call',
            self::WhatsApp => 'Send a WhatsApp message',
            self::Email => 'Send an email',
            self::Visit => 'Site visit',
            self::Meeting => 'Office meeting',
            self::ManagerReview => 'Manager review',
        };
    }

    /**
     * What people can pick; a manager review is only created by the CRM.
     *
     * @return array<string, string>
     */
    public static function choices(): array
    {
        return collect(self::cases())->reject(fn (self $type) => $type === self::ManagerReview)
            ->mapWithKeys(fn (self $type) => [$type->value => $type->label()])->all();
    }

    /** The sheet that finishes a follow-up of this kind: a call is logged, a visit gets its feedback. */
    public function doneEvent(): string
    {
        return match ($this) {
            self::Call => 'open-log-call',
            self::Visit => 'open-visit',
            default => 'open-follow-up-done',
        };
    }
}
