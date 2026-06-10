<?php

return [

    /*
    |--------------------------------------------------------------------------
    | TMS Global Configuration
    |--------------------------------------------------------------------------
    */

    // Mileage rate per kilometre (£/km)
    // UK HMRC advisory rate for cars ≈ 28p/km (45p/mile ÷ 1.609)
    'mileage_rate_per_km' => env('TMS_MILEAGE_RATE_PER_KM', 0.28),

    'waiting' => [
        'block_minutes'    => 15,     // minutes per chargeable block
        'charge_per_block' => 2.50,   // £ per block → FLOOR(min/15) × 2.50
    ],

    'sms' => [
        'enabled'     => env('TMS_SMS_ENABLED', false),
        'webhook_url' => env('TMS_SMS_WEBHOOK_URL', ''),
        // 'stub' = log-only (default) | 'twilio' = Twilio REST API
        'provider'    => env('SMS_PROVIDER', 'stub'),
    ],

    // Distance mock (used when no Google Maps API key is set)
    'mock_distance'    => env('TMS_MOCK_DISTANCE', true),
    'mock_distance_km' => 8.0,

    // Nurse nearby search radius (km) — used by TmsNurse::scopeNearby()
    'nurse_search_radius_km' => env('TMS_NURSE_RADIUS_KM', 10),

    // Dynamic hospital locality clustering distance threshold (km)
    'hospital_cluster_threshold_km' => env('TMS_HOSPITAL_CLUSTER_THRESHOLD_KM', 5.0),

    'trip_id_prefix' => 'NSG_TRIP',
    'trip_id_pad'    => 4,

    'audit' => [
        'enabled' => true,
    ],

    // Fare calculation fix toggle flag
    'fare_fix_v1' => env('TMS_FARE_FIX_V1', true),

    // Cost threshold GBP (Cap for nurse passenger share, excess paid by org wallet)
    'cost_threshold_gbp' => env('TMS_COST_THRESHOLD_GBP', 150.0),

];
