<?php

namespace Database\Seeders;

use App\Models\TmsConfig;
use Illuminate\Database\Seeder;

class TmsConfigSeeder extends Seeder
{
    public function run(): void
    {
        $configs = [
            [
                'key'         => 'mileage_rate_per_km',
                'value'       => '0.28',
                'description' => 'Rate per km in GBP (e.g. 0.28 = 28p/km). HMRC advisory: 45p/mile ÷ 1.609',
            ],
            [
                'key'         => 'sms_webhook_url',
                'value'       => '',
                'description' => 'Mighty Text SMS gateway webhook POST URL',
            ],
            [
                'key'         => 'default_addon_fee',
                'value'       => '0.00',
                'description' => 'Default add-on fee in GBP (e.g. parking, airport surcharge)',
            ],
            [
                'key'         => 'waiting_block_minutes',
                'value'       => '15',
                'description' => 'Minutes per chargeable waiting block',
            ],
            [
                'key'         => 'waiting_charge_per_block',
                'value'       => '2.50',
                'description' => 'GBP charge per waiting block: FLOOR(min/block) × this value',
            ],
            [
                'key'         => 'nurse_search_radius_km',
                'value'       => '10',
                'description' => 'Default radius in km for nearby nurse discovery',
            ],
        ];

        foreach ($configs as $cfg) {
            TmsConfig::updateOrCreate(['key' => $cfg['key']], $cfg);
        }
    }
}
