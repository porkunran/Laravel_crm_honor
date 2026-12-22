<?php

namespace Database\Seeders;

use App\Enums\LocalityType;
use App\Models\Locality;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class LocalitySeeder extends Seeder
{
    use AddsMissingRows;

    /** Corridor → locality → other spellings seen in enquiries. */
    private const CHENNAI = [
        'OMR' => [
            'Perungudi' => [], 'Kandhanchavadi' => ['Kandanchavadi'], 'Thoraipakkam' => ['Thuraipakkam', 'Oggiyam Thoraipakkam'],
            'Karapakkam' => [], 'Sholinganallur' => ['Solinganallur', 'Shozhinganallur'], 'Semmancheri' => ['Semmenchery'],
            'Navalur' => ['Navallur'], 'Siruseri' => [], 'Padur' => [], 'Kelambakkam' => ['Kelambakam'],
            'Thaiyur' => ['Thaiyur OMR'], 'Thiruporur' => ['Tiruporur'],
        ],
        'ECR' => [
            'Thiruvanmiyur' => ['Tiruvanmiyur'], 'Kottivakkam' => [], 'Palavakkam' => [], 'Neelankarai' => ['Neelangarai'],
            'Injambakkam' => [], 'Akkarai' => [], 'Uthandi' => [], 'Kovalam' => ['Covelong'],
        ],
        'Medavakkam–Velachery' => [
            'Velachery' => ['Velacheri'], 'Pallikaranai' => ['Pallikarnai'], 'Medavakkam' => ['Medavakam'], 'Perumbakkam' => [],
            'Kovilambakkam' => [], 'Madipakkam' => [], 'Keelkattalai' => ['Kilkattalai'], 'Sithalapakkam' => [], 'Vengaivasal' => [],
        ],
        'GST Road' => [
            'St Thomas Mount' => [], 'Pallavaram' => [], 'Chromepet' => ['Chrompet'], 'Tambaram' => [], 'Selaiyur' => [],
            'Perungalathur' => [], 'Vandalur' => [], 'Urapakkam' => [], 'Guduvanchery' => ['Guduvancheri'],
            'Maraimalai Nagar' => ['Maraimalainagar'], 'Singaperumal Koil' => ['Singaperumalkoil'], 'Chengalpattu' => ['Chengalpet'],
        ],
        'Porur–Poonamallee' => [
            'Porur' => [], 'Valasaravakkam' => ['Valasarawakkam'], 'Ramapuram' => [], 'Manapakkam' => [], 'Mugalivakkam' => [],
            'Iyyappanthangal' => ['Ayyappanthangal'], 'Kattupakkam' => [], 'Kundrathur' => [], 'Mangadu' => [],
            'Poonamallee' => ['Poonamalle'], 'Thirumazhisai' => [],
        ],
        'West Chennai' => [
            'Anna Nagar' => ['Annanagar'], 'Mogappair' => ['Mugappair', 'Mogappiar'], 'Ambattur' => [], 'Avadi' => [],
            'Koyambedu' => [], 'Virugambakkam' => [], 'Vanagaram' => [], 'Maduravoyal' => [], 'Thirumullaivoyal' => [],
        ],
        'Central Chennai' => [
            'T Nagar' => ['T. Nagar', 'Thyagaraya Nagar'], 'Nungambakkam' => [], 'Kodambakkam' => [], 'Vadapalani' => [],
            'Ashok Nagar' => [], 'KK Nagar' => ['K.K. Nagar'], 'Saidapet' => [], 'Guindy' => [], 'Adyar' => [],
            'Besant Nagar' => [], 'Mylapore' => [], 'Alwarpet' => [], 'Egmore' => [], 'Kilpauk' => [],
        ],
        'North Chennai' => [
            'Perambur' => [], 'Kolathur' => [], 'Madhavaram' => [], 'Tondiarpet' => [], 'Manali' => [], 'Red Hills' => ['Redhills'],
            'Puzhal' => [], 'Retteri' => [],
        ],
    ];

    public function run(): void
    {
        foreach (self::CHENNAI as $corridorName => $localities) {
            $key = Str::slug($corridorName);
            $corridor = $this->addMissing(Locality::withTrashed(), $key, ['parent_id' => null, 'name' => $corridorName], ['type' => LocalityType::Corridor]);

            foreach ($localities as $name => $aliases) {
                $this->addMissing(Locality::withTrashed(), "{$key}.".Str::slug($name), ['parent_id' => $corridor->id, 'name' => $name], ['type' => LocalityType::Locality, 'aliases' => $aliases]);
            }
        }
    }
}
