<?php

namespace Database\Seeders;

use App\Enums\BadgeColour;
use App\Enums\SystemStage;
use App\Models\MasterDataGroup;
use App\Models\MasterDataOption;
use Illuminate\Database\Seeder;

class MasterDataSeeder extends Seeder
{
    use AddsMissingRows;

    public function run(): void
    {
        $this->seedStages();

        // Lead sources are their own table: see LeadSourceSeeder.
        $this->seedGroup('call_status', 'Call status', [
            'callback' => ['Callback', 'info'],
            'rnr' => ['RNR', 'warning'],
            'not_responding' => ['Not responding', 'danger'],
            'future_prospect' => ['Future prospect', 'violet'],
        ], system: true);

        $this->seedGroup('call_outcome', 'Call outcomes', [
            'connected' => ['Connected', 'success'],
            'callback' => ['Callback', 'info'],
            'rnr' => ['RNR', 'warning'],
            'future_prospect' => ['Future prospect', 'violet'],
            'visit_fixed' => ['Visit fixed', 'success'],
            'not_interested' => ['Not interested', 'danger'],
            'wrong_number' => ['Wrong number', 'neutral'],
        ], system: true);

        $this->seedGroup('lost_reason', 'Lost reasons', [
            'no_matching_project' => ['No matching project'],
            'budget_mismatch' => ['Budget mismatch'],
            'location' => ['Location'],
            'possession_date' => ['Possession date'],
            'loan_rejected' => ['Loan not approved'],
            'not_interested' => ['Not interested'],
            'not_responding' => ['Not responding'],
            'bought_elsewhere' => ['Bought elsewhere'],
            'bought_other_project' => ['Bought in our other project'],
            'opted_out' => ['Opted out'],
            'booking_cancelled' => ['Booking cancelled'],
        ], locked: ['no_matching_project', 'bought_elsewhere', 'bought_other_project', 'opted_out', 'booking_cancelled', 'not_interested', 'not_responding']);

        $this->seedGroup('disqualify_reason', 'Disqualify reasons', [
            'spam' => ['Spam'], 'duplicate' => ['Duplicate'], 'invalid_contact' => ['Invalid contact'],
        ], locked: ['duplicate', 'invalid_contact']);

        $this->seedGroup('dismiss_reason', 'Match dismiss reasons', [
            'already_bought' => ['Already bought'], 'not_looking' => ['Not looking now'], 'poor_fit' => ['Not a good fit'], 'other' => ['Other'],
        ]);

        $this->seedGroup('objection', 'Visit objections', [
            'price' => ['Price'], 'location' => ['Location'], 'size' => ['Size'], 'possession_date' => ['Possession date'],
            'loan' => ['Loan'], 'vastu' => ['Vastu'], 'other' => ['Other'],
        ]);

        $this->seedGroup('decision_maker', 'Who decides', [
            'customer' => ['Customer'], 'husband' => ['Husband'], 'wife' => ['Wife'], 'parents' => ['Parents'], 'family' => ['Whole family'],
        ]);

        $this->seedGroup('purpose', 'Purpose', ['self_use' => ['Self-use'], 'investment' => ['Investment']]);

        $this->seedGroup('timeline', 'Purchase timeline', [
            'immediate' => ['Ready now', null, ['months' => 0]],
            'within_3_months' => ['Within 3 months', null, ['months' => 3]],
            '3_to_6_months' => ['3–6 months', null, ['months' => 6]],
            '6_to_12_months' => ['6–12 months', null, ['months' => 12]],
            'over_12_months' => ['More than a year', null, ['months' => 24]],
        ]);

        $this->seedGroup('facing', 'Facing', [
            'east' => ['East'], 'west' => ['West'], 'north' => ['North'], 'south' => ['South'],
            'north_east' => ['North-east'], 'north_west' => ['North-west'], 'south_east' => ['South-east'], 'south_west' => ['South-west'],
        ]);

        $this->seedGroup('property_type', 'Property types', [
            'apartment' => ['Apartment'], 'villa' => ['Villa'], 'row_house' => ['Row house'], 'plot' => ['Plot'],
        ]);

        $this->seedGroup('document_type', 'Document types', [
            'pan' => ['PAN'], 'aadhaar' => ['Aadhaar'], 'booking_form' => ['Booking form'],
            'agreement' => ['Agreement copy'], 'loan_sanction' => ['Loan sanction letter'], 'other' => ['Other'],
        ]);

        $this->seedGroup('payment_mode', 'Payment modes', [
            'upi' => ['UPI'], 'bank_transfer' => ['Bank transfer (NEFT/RTGS/IMPS)'], 'cheque' => ['Cheque'],
            'demand_draft' => ['Demand draft'], 'card' => ['Card'], 'cash' => ['Cash'],
        ]);
    }

    private function seedStages(): void
    {
        $colours = [
            SystemStage::New->value => BadgeColour::Info,
            SystemStage::Contacted->value => BadgeColour::Info,
            SystemStage::Qualified->value => BadgeColour::Brand,
            SystemStage::VisitScheduled->value => BadgeColour::Warning,
            SystemStage::VisitDone->value => BadgeColour::Success,
            SystemStage::Negotiation->value => BadgeColour::Violet,
            SystemStage::Won->value => BadgeColour::Success,
            SystemStage::Lost->value => BadgeColour::Danger,
            SystemStage::Disqualified->value => BadgeColour::Neutral,
        ];

        $group = MasterDataGroup::firstOrCreate(['key' => 'stage'], ['name' => 'Lead stages', 'is_system' => true]);

        foreach (SystemStage::cases() as $index => $stage) {
            $this->addMissing(MasterDataOption::withTrashed(), 'stage.'.substr(strrchr($stage->value, '.') ?: '', 1), ['group_id' => $group->id, 'label' => $stage->label()], [
                'system_meaning' => $stage,
                'phase' => $stage->phase(),
                'colour' => $colours[$stage->value],
                'sort_order' => $index + 1,
                'meta' => ['locked' => true],
            ]);
        }
    }

    /**
     * @param  array<string, array{0: string, 1?: string|null, 2?: array<string, mixed>}>  $options
     * @param  list<string>  $locked
     */
    private function seedGroup(string $key, string $name, array $options, bool $system = false, array $locked = []): void
    {
        $group = MasterDataGroup::firstOrCreate(['key' => $key], ['name' => $name, 'is_system' => $system]);
        $position = 0;

        foreach ($options as $optionKey => $option) {
            $isLocked = $system || in_array($optionKey, $locked, true);

            $this->addMissing(MasterDataOption::withTrashed(), "{$key}.{$optionKey}", ['group_id' => $group->id, 'label' => $option[0]], [
                'colour' => $option[1] ?? null,
                'sort_order' => ++$position,
                'meta' => array_filter(['locked' => $isLocked] + ($option[2] ?? []), fn (mixed $value) => $value !== false) ?: null,
            ]);
        }
    }
}
