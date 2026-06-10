<?php

namespace Tests\Unit;

use App\Services\OpenRouteService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OpenRouteServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Clear mock mode config overrides by default
        Config::set('tms.mock_distance', false);
        Config::set('services.openroute.key', 'test-api-key');
    }

    public function test_mock_mode_returns_deterministic_mock_geocode(): void
    {
        Config::set('tms.mock_distance', true);
        $service = new OpenRouteService();

        $result = $service->validateAddress('Baker Street, London');

        $this->assertNotNull($result);
        $this->assertTrue($result['valid']);
        $this->assertTrue($result['mock']);
        $this->assertArrayHasKey('lat', $result);
        $this->assertArrayHasKey('lng', $result);
        $this->assertStringContainsString('mock', $result['formatted_address']);
    }

    public function test_mock_mode_returns_configured_mock_distance(): void
    {
        Config::set('tms.mock_distance', true);
        Config::set('tms.mock_distance_km', 12.5);
        $service = new OpenRouteService();

        $distance = $service->getDistanceKm('Address A', 'Address B');

        $this->assertEquals(12.5, $distance);
    }

    public function test_real_mode_geocodes_correctly_using_http_mock(): void
    {
        Http::fake([
            'https://api.openrouteservice.org/geocode/search*' => Http::response([
                'features' => [
                    [
                        'geometry' => [
                            'coordinates' => [-0.1585, 51.5237] // [lng, lat]
                        ],
                        'properties' => [
                            'label' => 'Baker Street, London, UK'
                        ]
                    ]
                ]
            ], 200)
        ]);

        $service = new OpenRouteService();
        $result = $service->validateAddress('Baker Street, London');

        $this->assertNotNull($result);
        $this->assertEquals(51.5237, $result['lat']);
        $this->assertEquals(-0.1585, $result['lng']);
        $this->assertEquals('Baker Street, London, UK', $result['formatted_address']);
        $this->assertTrue($result['valid']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'https://api.openrouteservice.org/geocode/search')
                && $request['text'] === 'Baker Street, London'
                && $request['size'] == 1
                && $request['boundary.country'] === 'GB'
                && $request->hasHeader('Authorization', 'test-api-key');
        });
    }

    public function test_real_mode_geocoding_handles_empty_features(): void
    {
        Http::fake([
            'https://api.openrouteservice.org/geocode/search*' => Http::response([
                'features' => []
            ], 200)
        ]);

        $service = new OpenRouteService();
        $result = $service->validateAddress('Unknown Address');

        $this->assertNull($result);
    }

    public function test_real_mode_geocoding_handles_http_errors(): void
    {
        Http::fake([
            'https://api.openrouteservice.org/geocode/search*' => Http::response('Server Error', 500)
        ]);

        $service = new OpenRouteService();
        $result = $service->validateAddress('Baker Street, London');

        $this->assertNull($result);
    }

    public function test_real_mode_distance_geocodes_and_routes_correctly(): void
    {
        Http::fake([
            'https://api.openrouteservice.org/geocode/search*' => function ($request) {
                $text = $request['text'] ?? '';
                if (str_contains($text, 'Address A')) {
                    return Http::response([
                        'features' => [
                            [
                                'geometry' => ['coordinates' => [-0.1585, 51.5237]],
                                'properties' => ['label' => 'Address A, London, UK']
                            ]
                        ]
                    ], 200);
                }
                return Http::response([
                    'features' => [
                        [
                            'geometry' => ['coordinates' => [-0.1343, 51.5298]],
                            'properties' => ['label' => 'Address B, London, UK']
                        ]
                    ]
                ], 200);
            },
            'https://api.openrouteservice.org/v2/directions/driving-car/json' => Http::response([
                'routes' => [
                    [
                        'summary' => [
                            'distance' => 3450.0 // 3.45 km
                        ]
                    ]
                ]
            ], 200)
        ]);

        $service = new OpenRouteService();
        $distance = $service->getDistanceKm('Address A', 'Address B');

        $this->assertEquals(3.45, $distance);

        Http::assertSent(function ($request) {
            if ($request->method() === 'POST' && str_contains($request->url(), '/v2/directions/driving-car/json')) {
                $coords = $request['coordinates'];
                return $coords[0] === [-0.1585, 51.5237]
                    && $coords[1] === [-0.1343, 51.5298]
                    && $request->hasHeader('Authorization', 'test-api-key');
            }
            return true;
        });
    }

    public function test_real_mode_distance_handles_failed_route(): void
    {
        Http::fake([
            'https://api.openrouteservice.org/geocode/search*' => function ($request) {
                $text = $request['text'] ?? '';
                if (str_contains($text, 'Address A')) {
                    return Http::response([
                        'features' => [
                            [
                                'geometry' => ['coordinates' => [-0.1585, 51.5237]],
                                'properties' => ['label' => 'Address A, London, UK']
                            ]
                        ]
                    ], 200);
                }
                return Http::response([
                    'features' => [
                        [
                            'geometry' => ['coordinates' => [-0.1343, 51.5298]],
                            'properties' => ['label' => 'Address B, London, UK']
                        ]
                    ]
                ], 200);
            },
            'https://api.openrouteservice.org/v2/directions/driving-car/json' => Http::response([
                'error' => 'Could not find path'
            ], 404)
        ]);

        $service = new OpenRouteService();
        $distance = $service->getDistanceKm('Address A', 'Address B');

        $this->assertNull($distance);
    }

    public function test_real_mode_autocomplete(): void
    {
        Http::fake([
            'https://api.openrouteservice.org/geocode/autocomplete*' => Http::response([
                'features' => [
                    [
                        'geometry' => [
                            'coordinates' => [-0.1585, 51.5237]
                        ],
                        'properties' => [
                            'label' => 'Baker Street, London, UK'
                        ]
                    ]
                ]
            ], 200)
        ]);

        $service = new OpenRouteService();
        $results = $service->autocomplete('Baker');

        $this->assertCount(1, $results);
        $this->assertEquals('Baker Street, London, UK', $results[0]['label']);
        $this->assertEquals(51.5237, $results[0]['lat']);
        $this->assertEquals(-0.1585, $results[0]['lng']);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'https://api.openrouteservice.org/geocode/autocomplete')
                && $request['text'] === 'Baker'
                && $request['boundary.country'] === 'GB'
                && $request['size'] == 5
                && $request->hasHeader('Authorization', 'test-api-key');
        });
    }
}
