<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenRouteService
{
    private string $apiKey;
    private bool   $mockMode;

    public function __construct()
    {
        $this->apiKey   = config('services.openroute.key', '');
        $this->mockMode = config('tms.mock_distance', true) || empty($this->apiKey);
    }

    /**
     * Geocode a free-text address.
     * Returns ['lat', 'lng', 'formatted_address', 'valid'] or null on failure.
     */
    public function validateAddress(string $address): ?array
    {
        if ($this->mockMode) {
            return $this->mockGeocode($address);
        }

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'Authorization' => $this->apiKey,
                ])
                ->get('https://api.openrouteservice.org/geocode/search', [
                    'text'             => $address,
                    'size'             => 1,
                    'boundary.country' => 'GB',
                ]);

            if (!$response->successful()) {
                Log::warning('[TMS] OpenRoute geocode failed', [
                    'address' => $address,
                    'status'  => $response->status(),
                    'body'    => $response->body()
                ]);
                return null;
            }

            $data = $response->json();
            $features = $data['features'] ?? [];

            if (empty($features)) {
                Log::warning('[TMS] OpenRoute geocode returned no features', ['address' => $address]);
                return null;
            }

            $firstFeature = $features[0];
            $coordinates  = $firstFeature['geometry']['coordinates'] ?? null; // [lng, lat]
            $label        = $firstFeature['properties']['label'] ?? $address;

            if (!$coordinates || count($coordinates) < 2) {
                return null;
            }

            return [
                'lat'               => (float) $coordinates[1],
                'lng'               => (float) $coordinates[0],
                'formatted_address' => $label,
                'valid'             => true,
            ];

        } catch (\Throwable $e) {
            Log::error('[TMS] OpenRoute geocode exception', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Get driving distance in KILOMETRES between two addresses.
     * Geocodes the text addresses first, then queries the ORS Directions API.
     *
     * @return float|null Distance in km, or null on failure
     */
    public function getDistanceKm(string $origin, string $destination): ?float
    {
        if ($this->mockMode) {
            return (float) config('tms.mock_distance_km', 8.0);
        }

        // OpenRouteDirections requires coordinates, so geocode origin & destination first
        $originGeo = $this->validateAddress($origin);
        $destGeo   = $this->validateAddress($destination);

        if (!$originGeo || !$destGeo) {
            Log::warning('[TMS] OpenRoute distance calculation failed during geocoding step', [
                'origin' => $origin,
                'destination' => $destination
            ]);
            return null;
        }

        try {
            $response = Http::timeout(8)
                ->withHeaders([
                    'Authorization' => $this->apiKey,
                    'Content-Type'  => 'application/json',
                ])
                ->post('https://api.openrouteservice.org/v2/directions/driving-car/json', [
                    'coordinates' => [
                        [$originGeo['lng'], $originGeo['lat']],
                        [$destGeo['lng'], $destGeo['lat']]
                    ]
                ]);

            if (!$response->successful()) {
                Log::warning('[TMS] OpenRoute directions failed', [
                    'status' => $response->status(),
                    'body'   => $response->body()
                ]);
                return null;
            }

            $data = $response->json();
            $route = $data['routes'][0] ?? null;

            if (!$route || !isset($route['summary']['distance'])) {
                Log::warning('[TMS] OpenRoute directions returned no route summary', ['data' => $data]);
                return null;
            }

            // distance returned in meters, convert to km
            $meters = (float) $route['summary']['distance'];
            return round($meters / 1000, 3);

        } catch (\Throwable $e) {
            Log::error('[TMS] OpenRoute directions exception', ['error' => $e->getMessage()]);
            return null;
        }
    }

    /**
     * Find nurses near a pickup location.
     */
    public function geocodePickupForNurseSearch(string $address): ?array
    {
        return $this->validateAddress($address);
    }

    /**
     * Autocomplete suggestions for address inputs.
     * Returns an array of ['label' => '...', 'lat' => ..., 'lng' => ...]
     */
    public function autocomplete(string $text): array
    {
        if ($this->mockMode) {
            return $this->mockAutocomplete($text);
        }

        try {
            $response = Http::timeout(5)
                ->withHeaders([
                    'Authorization' => $this->apiKey,
                ])
                ->get('https://api.openrouteservice.org/geocode/autocomplete', [
                    'text'             => $text,
                    'boundary.country' => 'GB',
                    'size'             => 5,
                ]);

            if (!$response->successful()) {
                Log::warning('[TMS] OpenRoute autocomplete failed', [
                    'text'   => $text,
                    'status' => $response->status(),
                ]);
                return [];
            }

            $data = $response->json();
            $features = $data['features'] ?? [];

            $suggestions = [];
            foreach ($features as $feat) {
                $coords = $feat['geometry']['coordinates'] ?? null;
                $label = $feat['properties']['label'] ?? null;

                if ($coords && count($coords) >= 2 && $label) {
                    $suggestions[] = [
                        'label' => $label,
                        'lat'   => (float) $coords[1],
                        'lng'   => (float) $coords[0],
                    ];
                }
            }

            return $suggestions;

        } catch (\Throwable $e) {
            Log::error('[TMS] OpenRoute autocomplete exception', ['error' => $e->getMessage()]);
            return [];
        }
    }

    private function mockAutocomplete(string $text): array
    {
        return [
            [
                'label' => $text . ' Station, London, UK',
                'lat'   => 51.5074,
                'lng'   => -0.1278,
            ],
            [
                'label' => $text . ' Road, London, UK',
                'lat'   => 51.5174,
                'lng'   => -0.1378,
            ],
        ];
    }

    // -----------------------------------------------------------------------
    // Mock helpers — used when no API key is configured
    // -----------------------------------------------------------------------

    private function mockGeocode(string $address): array
    {
        $hash = abs(crc32($address));
        return [
            'lat'               => 51.5074 + (($hash % 1000) / 10000),
            'lng'               => -0.1278 + (($hash % 1000) / 10000),
            'formatted_address' => $address . ' (mock)',
            'valid'             => true,
            'mock'              => true,
        ];
    }
}
