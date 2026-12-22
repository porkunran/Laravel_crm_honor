<?php

namespace App\Actions\WhatsApp;

use App\Integrations\Clients\WhatsAppApi;
use App\Models\Integration;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\DB;

/** Copies the message templates and their approval from Meta. What an admin chose for each stays. */
class SyncWhatsAppTemplates
{
    public function __construct(private readonly WhatsAppApi $whatsApp) {}

    public function handle(Integration $integration): int
    {
        $templates = $this->whatsApp->templates($integration);

        DB::transaction(function () use ($templates) {
            $seen = [];

            foreach ($templates as $template) {
                $body = collect((array) ($template['components'] ?? []))->firstWhere('type', 'BODY')['text'] ?? '';
                $record = WhatsAppTemplate::withTrashed()->updateOrCreate(['name' => $template['name'], 'language' => $template['language']], ['status' => $template['status'], 'body' => $body]);
                $record->trashed() && $record->restore();
                $seen[] = $record->id;
            }

            WhatsAppTemplate::query()->whereNotIn('id', $seen)->get()->each->delete();
        });

        return count($templates);
    }
}
