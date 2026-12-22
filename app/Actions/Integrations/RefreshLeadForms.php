<?php

namespace App\Actions\Integrations;

use App\Integrations\Clients\GraphApi;
use App\Models\Integration;
use App\Models\LeadForm;
use Illuminate\Support\Facades\DB;

/** Copies the page's lead forms and their questions from Meta. What an admin chose for a form stays. */
class RefreshLeadForms
{
    public function __construct(private readonly GraphApi $graph) {}

    public function handle(Integration $integration): int
    {
        $forms = (array) ($this->graph->get($integration, $integration->setting('page_id').'/leadgen_forms', ['fields' => 'id,name,status,questions', 'limit' => 200])['data'] ?? []);

        DB::transaction(function () use ($integration, $forms) {
            foreach ($forms as $form) {
                $record = LeadForm::withTrashed()->firstOrNew(['integration_id' => $integration->id, 'external_id' => (string) $form['id']]);

                // An archived form gets no new leads, but a late one must still come in, so it stays switched on.
                $record->fill([
                    'name' => mb_substr((string) ($form['name'] ?? $form['id']), 0, 150),
                    'questions' => array_values(array_map(fn (array $question) => ['key' => (string) $question['key'], 'label' => (string) ($question['label'] ?? $question['key'])], (array) ($form['questions'] ?? []))),
                ])->save();
            }
        });

        return count($forms);
    }
}
