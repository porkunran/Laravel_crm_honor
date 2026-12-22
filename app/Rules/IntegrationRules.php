<?php

namespace App\Rules;

use App\Enums\IntegrationKind;
use App\Integrations\Adapters\PortalEmail;
use App\Models\Integration;
use Illuminate\Validation\Rule;

/** What each connection needs. */
final class IntegrationRules
{
    /** Secrets the CRM makes up itself, for the admin to copy to the other side. */
    public const GENERATED = ['website' => 'secret', 'meta' => 'verify_token', 'whatsapp' => 'verify_token'];

    /** @return array<string, array{label: string, hint: string, secret: bool, optional?: bool, needed_with?: string, rules: list<mixed>, options?: array<string, string>, default?: string}> */
    public static function fields(IntegrationKind $kind): array
    {
        $id = ['string', 'regex:/^\d{5,30}$/'];
        $secret = ['string', 'max:1000'];
        $meta = [
            'app_secret' => ['label' => 'App secret', 'hint' => 'Meta app › App settings › Basic', 'secret' => true, 'rules' => $secret],
        ];

        return match ($kind) {
            IntegrationKind::Website => [
                'turnstile_site_key' => ['label' => 'Turnstile site key', 'hint' => 'Free spam check from Cloudflare for the ready-made form. Empty this to switch it off', 'secret' => false, 'optional' => true, 'rules' => ['string', 'max:100', 'regex:/^[\w.-]+$/']],
                'turnstile_secret_key' => ['label' => 'Turnstile secret key', 'hint' => 'Next to the site key in Cloudflare', 'secret' => true, 'optional' => true, 'needed_with' => 'turnstile_site_key', 'rules' => $secret],
            ],
            IntegrationKind::PortalEmail => [
                'host' => ['label' => 'Mail server', 'hint' => 'For example mail.yourdomain.com', 'secret' => false, 'rules' => ['string', 'max:150', 'regex:/^[A-Za-z0-9.-]+$/']],
                'port' => ['label' => 'Port', 'hint' => '993 for SSL', 'secret' => false, 'rules' => ['integer', 'between:1,65535'], 'default' => '993'],
                'encryption' => ['label' => 'Security', 'hint' => '', 'secret' => false, 'rules' => [Rule::in(['ssl', 'starttls'])], 'options' => ['ssl' => 'SSL', 'starttls' => 'STARTTLS'], 'default' => 'ssl'],
                'username' => ['label' => 'Email address', 'hint' => 'A mailbox used only for leads: every unread email in it is opened', 'secret' => false, 'rules' => ['string', 'max:150']],
                'password' => ['label' => 'Password', 'hint' => '', 'secret' => true, 'rules' => $secret],
                'folder' => ['label' => 'Folder', 'hint' => '', 'secret' => false, 'rules' => ['string', 'max:100'], 'default' => 'INBOX'],
            ],
            IntegrationKind::Meta => [
                'page_id' => ['label' => 'Facebook page ID', 'hint' => 'Page › About › Page transparency', 'secret' => false, 'rules' => $id],
                'access_token' => ['label' => 'Page access token', 'hint' => 'A long-lived token with leads_retrieval, pages_manage_metadata and pages_manage_ads', 'secret' => true, 'rules' => $secret],
            ] + $meta,
            IntegrationKind::WhatsApp => [
                'phone_number_id' => ['label' => 'Phone number ID', 'hint' => 'Meta app › WhatsApp › API setup. Not the phone number itself', 'secret' => false, 'rules' => $id],
                'business_account_id' => ['label' => 'WhatsApp Business account ID', 'hint' => 'On the same page', 'secret' => false, 'rules' => $id],
                'access_token' => ['label' => 'Access token', 'hint' => 'A permanent system user token with whatsapp_business_messaging and whatsapp_business_management', 'secret' => true, 'rules' => $secret],
            ] + $meta,
        };
    }

    /**
     * Everything is needed to switch a connection on. A stored secret need not be typed again.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(Integration $integration, bool $enabled): array
    {
        return collect(self::fields($integration->kind))->mapWithKeys(fn (array $field, string $name) => [
            "values.{$name}" => [match (true) {
                ! $enabled || ($field['secret'] && $integration->credential($name) !== '') => 'nullable',
                isset($field['needed_with']) => "required_with:values.{$field['needed_with']}",
                default => ($field['optional'] ?? false) ? 'nullable' : 'required',
            }, ...$field['rules']],
        ])->all();
    }

    /** @return array<string, string> */
    public static function messages(IntegrationKind $kind): array
    {
        return collect(self::fields($kind))->flatMap(fn (array $field, string $name) => ["values.{$name}.required" => "Enter the {$field['label']}", "values.{$name}.required_with" => "Enter the {$field['label']}", "values.{$name}.*" => "Check the {$field['label']}"])->all();
    }

    /** @return array<string, list<mixed>> */
    public static function sender(): array
    {
        return ['pattern' => ['required', 'string', 'max:150', 'regex:/^[^@\s]+@[^@\s]+\.[^@\s*]+$/'], 'portal' => ['required', Rule::in(array_keys(PortalEmail::PARSERS))]];
    }

    /** @return array<string, string> */
    public static function senderMessages(): array
    {
        return ['pattern.*' => 'Enter an address like alerts@portal.com, or *@portal.com for all of them', 'portal.*' => 'Choose the portal'];
    }
}
