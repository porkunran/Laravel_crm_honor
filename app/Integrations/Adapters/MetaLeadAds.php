<?php

namespace App\Integrations\Adapters;

use App\Domain\Intake\RequirementText;
use App\Integrations\Clients\GraphApi;
use App\Integrations\Contracts\InboundAdapter;
use App\Integrations\Exceptions\NotAnEnquiry;
use App\Integrations\Exceptions\TestEvent;
use App\Integrations\LeadData;
use App\Models\InboundEvent;
use App\Models\LeadForm;
use Illuminate\Support\Str;

/** Facebook and Instagram Lead Ads. The webhook only brings an ID; the answers are fetched with it. */
class MetaLeadAds implements InboundAdapter
{
    /** What an answer can fill. Anything else is kept in the enquiry's message. */
    public const FIELDS = ['name' => 'Name', 'mobile' => 'Mobile', 'email' => 'Email', 'bhk' => 'Bedrooms', 'budget' => 'Budget', 'location' => 'Location', 'project' => 'Project', 'message' => 'Message'];

    /** Meta's own question keys, and words in custom questions that give away what they ask. */
    private const GUESSES = [
        'name' => '/^(full_name|name)$/', 'mobile' => '/phone|mobile|whatsapp/', 'email' => '/email/', 'bhk' => '/bhk|bedroom|flat_size|flat size/',
        'budget' => '/budget|price/', 'location' => '/location|locality|area/', 'project' => '/project/',
    ];

    public function __construct(private readonly GraphApi $graph) {}

    public function parse(InboundEvent $event): LeadData
    {
        $payload = (array) $event->payload;

        if (! isset($payload['lead'])) {
            $payload['lead'] = $this->graph->get($event->integration, (string) $payload['leadgen_id'], ['fields' => 'id,created_time,form_id,field_data,platform,ad_name,campaign_name,is_organic']);
            $event->update(['payload' => $payload]);
        }

        $lead = $payload['lead'];
        $answers = [];

        foreach ((array) ($lead['field_data'] ?? []) as $field) {
            $answers[(string) $field['name']] = implode(', ', array_map(strval(...), (array) ($field['values'] ?? [])));
        }

        $form = $this->form($event, (string) ($lead['form_id'] ?? $payload['form_id'] ?? ''), array_keys($answers));
        $event->fill(['lead_form_id' => $form->id, 'form_name' => $form->name, 'source_key' => ($lead['platform'] ?? '') === 'ig' ? 'instagram_ad' : 'facebook_ad'])->save();

        if (Str::contains(implode(' ', $answers), '<test lead: dummy data', ignoreCase: true)) {
            throw new TestEvent('Test lead received. The connection works');
        }

        if (! $form->is_active) {
            throw new NotAnEnquiry('This form is switched off');
        }

        $map = $this->mapFor($form, array_keys($answers));
        $filled = [];
        $rest = [];

        foreach ($answers as $key => $answer) {
            $field = $map[$key] ?? 'message';

            if ($field === 'part_of_name') {
                continue;
            }

            if ($field === 'message' || isset($filled[$field])) {
                $rest[] = Str::headline($this->label($form, $key)).': '.str_replace('_', ' ', $answer);
            } else {
                $filled[$field] = $answer;
            }
        }

        // First and last name come as two answers when the form has no full name.
        $name = $filled['name'] ?? (trim(($answers['first_name'] ?? '').' '.($answers['last_name'] ?? '')) ?: null);
        $budget = RequirementText::budget($filled['budget'] ?? null);

        if (isset($filled['budget'])) {
            $rest[] = 'Budget: '.str_replace('_', ' ', $filled['budget']);
        }

        return new LeadData(
            sourceKey: (string) $event->source_key,
            name: $name,
            phone: $filled['mobile'] ?? null,
            email: $filled['email'] ?? null,
            projectId: $form->project_id,
            projectHint: isset($filled['project']) ? str_replace('_', ' ', $filled['project']) : null,
            formName: $form->name,
            message: implode("\n", [...$rest, ...(($campaign = $lead['campaign_name'] ?? null) ? ["Campaign: {$campaign}"] : [])]) ?: null,
            bhk: RequirementText::bhk($filled['bhk'] ?? null) ?? (preg_match('/^\s*([1-9])\s*\+?\s*$/', $filled['bhk'] ?? '', $rooms) === 1 ? min(4, (int) $rooms[1]) : null),
            budgetMin: $budget['min'],
            budgetMax: $budget['max'],
            locationHint: isset($filled['location']) ? str_replace('_', ' ', $filled['location']) : null,
        );
    }

    public static function guess(string $key, string $label = ''): string
    {
        foreach (self::GUESSES as $field => $pattern) {
            if (preg_match($pattern, mb_strtolower($key)) === 1 || ($label !== '' && preg_match($pattern, mb_strtolower($label)) === 1)) {
                return $field;
            }
        }

        return 'message';
    }

    /** @param  list<string>  $keys */
    private function form(InboundEvent $event, string $externalId, array $keys): LeadForm
    {
        $form = LeadForm::withTrashed()->where('integration_id', $event->integration_id)->where('external_id', $externalId)->first();

        if ($form) {
            return $form;
        }

        // A form made after the last refresh: leads must not wait for an admin.
        $details = $this->graph->get($event->integration, $externalId, ['fields' => 'id,name,questions']);
        $questions = array_values(array_map(fn (array $question) => ['key' => (string) $question['key'], 'label' => (string) ($question['label'] ?? $question['key'])], (array) ($details['questions'] ?? [])))
            ?: array_map(fn (string $key) => ['key' => $key, 'label' => $key], $keys);

        return LeadForm::query()->createOrFirst(['integration_id' => $event->integration_id, 'external_id' => $externalId], ['name' => Str::limit((string) ($details['name'] ?? "Form {$externalId}"), 145), 'questions' => $questions]);
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function mapFor(LeadForm $form, array $keys): array
    {
        $map = [];

        foreach ($keys as $key) {
            $map[$key] = $form->field_map[$key] ?? (in_array($key, ['first_name', 'last_name'], true) ? 'part_of_name' : self::guess($key, $this->label($form, $key)));
        }

        return $map;
    }

    private function label(LeadForm $form, string $key): string
    {
        return (string) (collect($form->questions)->firstWhere('key', $key)['label'] ?? $key);
    }
}
