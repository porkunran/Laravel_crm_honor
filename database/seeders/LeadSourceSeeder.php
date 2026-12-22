<?php

namespace Database\Seeders;

use App\Models\LeadSource;
use Illuminate\Database\Seeder;

class LeadSourceSeeder extends Seeder
{
    use AddsMissingRows;

    private const SOURCES = [
        'website' => 'Website', 'walk_in' => 'Walk-in', 'phone_call' => 'Phone call', 'channel_partner' => 'Channel partner', 'referral' => 'Referral',
        '99acres' => '99acres', 'magicbricks' => 'Magicbricks', 'housing' => 'Housing.com', 'facebook_ad' => 'Facebook ad', 'instagram_ad' => 'Instagram ad',
        'whatsapp' => 'WhatsApp', 'excel_import' => 'Excel import',
    ];

    public function run(): void
    {
        foreach (array_keys(self::SOURCES) as $index => $key) {
            $this->addMissing(LeadSource::withTrashed(), (string) $key, ['name' => self::SOURCES[$key]], ['sort_order' => $index + 1]);
        }
    }
}
