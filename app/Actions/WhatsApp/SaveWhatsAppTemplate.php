<?php

namespace App\Actions\WhatsApp;

use App\Enums\TemplatePurpose;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Illuminate\Support\Facades\DB;

/** What a template is used for and what fills its blanks. The text itself is changed in Meta. */
class SaveWhatsAppTemplate
{
    /** @param  list<string>  $variables */
    public function handle(WhatsAppTemplate $template, ?TemplatePurpose $purpose, array $variables, User $actor): void
    {
        DB::transaction(function () use ($template, $purpose, $variables, $actor) {
            // Reminders and alerts each use one template; customers can be offered several.
            if ($purpose && $purpose !== TemplatePurpose::Outreach) {
                WhatsAppTemplate::query()->where('purpose', $purpose)->whereKeyNot($template->id)->update(['purpose' => null]);
            }

            $template->update(['purpose' => $purpose, 'variables' => $purpose ? $variables : null]);
            activity('integrations')->performedOn($template)->causedBy($actor)->event('updated')->withProperties(['attributes' => ['used for' => $purpose?->label() ?? 'Nothing']])->log("WhatsApp template changed: {$template->name}");
        });
    }
}
