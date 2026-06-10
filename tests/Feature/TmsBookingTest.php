<?php

namespace Tests\Feature;

use App\Models\TmsBooking;
use App\Models\TmsCluster;
use App\Models\TmsDriver;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsTrip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TmsBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private TmsOrganisation $org;
    private TmsDriver $driver;
    private TmsCluster $cluster;
    private TmsNurse $nurse1;
    private TmsNurse $nurse2;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Create a demo organisation with percentage fuel adjustment
        $this->org = TmsOrganisation::create([
            'name'                     => 'NHS Trust London',
            'contact_email'            => 'nhs@london.org',
            'contact_phone'            => '+442079460001',
            'fuel_adjustment_type'     => 'percentage',
            'fuel_adjustment_value'    => 8.00, // 8% fuel surcharge
            'is_active'                => true,
        ]);

        // 2. Create a demo user belonging to NHS Trust org
        $this->user = User::create([
            'name'     => 'NHS Admin',
            'email'    => 'admin@nsg-tms.local',
            'password' => bcrypt('password'),
            'role'     => 'admin',
        ]);

        // 3. Create a driver with 4 seat car capacity
        $this->driver = TmsDriver::create([
            'user_id'        => $this->user->id,
            'org_id'         => $this->org->id,
            'full_name'      => 'Robert Driver',
            'phone'          => '+447700900077',
            'licence_number' => 'DRV-12345-L',
            'car_make'       => 'Toyota',
            'car_model'      => 'Prius',
            'car_reg'        => 'LD20 ABC',
            'car_capacity'   => 4,
            'is_active'      => true,
        ]);

        // 4. Create a cluster
        $this->cluster = TmsCluster::create([
            'name'       => 'Central London / Euston Pool',
            'route_zone' => 'Central',
            'is_active'  => true,
        ]);

        // 5. Create two nurses in the database
        $this->nurse1 = TmsNurse::create([
            'org_id'       => $this->org->id,
            'cluster_id'   => $this->cluster->id,
            'full_name'    => 'Sarah Connor',
            'phone'        => '+447700900100',
            'employee_id'  => 'NHS-N001',
            'home_address' => 'Baker St, London NW1 6XE',
            'home_lat'     => 51.5237,
            'home_lng'     => -0.1585,
            'is_active'    => true,
        ]);

        $this->nurse2 = TmsNurse::create([
            'org_id'       => $this->org->id,
            'cluster_id'   => $this->cluster->id,
            'full_name'    => 'John Doe',
            'phone'        => '+447700900200',
            'employee_id'  => 'NHS-N002',
            'home_address' => 'Marylebone Rd, London NW1 5LT',
            'home_lat'     => 51.5225,
            'home_lng'     => -0.1601,
            'is_active'    => true,
        ]);
    }

    public function test_login_page_renders(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertSee('NursesGroup | Login');
    }

    public function test_booking_wizard_requires_auth(): void
    {
        $response = $this->get('/tms/book');
        $response->assertRedirect('/login');
    }

    public function test_booking_wizard_renders_for_logged_in_user(): void
    {
        $response = $this->actingAs($this->user)->get('/tms/book');
        $response->assertStatus(200);
        $response->assertSee('Book Nurse Trip');
    }

    public function test_validate_address_endpoint(): void
    {
        // Mock Google Maps Geocoding API if key exists, otherwise it will mock fallback
        $response = $this->actingAs($this->user)
            ->postJson(route('tms.validate-address'), [
                'pickup_address'  => 'Baker Street Station, London',
                'dropoff_address' => 'Royal Free Hospital, London',
            ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'pickup' => ['lat', 'lng', 'formatted_address'],
            'dropoff' => ['lat', 'lng', 'formatted_address'],
            'distance_km',
        ]);
    }

    public function test_address_autocomplete_endpoint(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson(route('tms.address-autocomplete', ['text' => 'Baker']));

        $response->assertStatus(200);
        $response->assertJsonStructure([
            '*' => ['label', 'lat', 'lng']
        ]);
    }

    public function test_nearby_nurses_endpoint(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson(route('tms.nearby-nurses'), [
                'pickup_lat' => 51.5230,
                'pickup_lng' => -0.1590,
                'org_id'     => $this->org->id,
                'cluster_id' => $this->cluster->id,
                'radius_km'  => 5,
            ]);

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'nurses');
        $response->assertJsonFragment(['full_name' => 'Sarah Connor']);
        $response->assertJsonFragment(['full_name' => 'John Doe']);
    }

    public function test_fare_estimate_endpoint(): void
    {
        $hospital = \App\Models\TmsHospital::create([
            'name'      => 'St Mary\'s Hospital',
            'address'   => 'Praed St, London W2 1NY',
            'lat'       => 51.5172,
            'lng'       => -0.1738,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('tms.fare-estimate'), [
                'pickup_address'  => 'Baker St, London NW1 6XE',
                'pickup_lat'      => 51.5237,
                'pickup_lng'      => -0.1585,
                'hospital_id'     => $hospital->id,
                'driver_id'       => $this->driver->id,
                'org_id'          => $this->org->id,
                'addons'          => 1.50,
                'nurses'          => [
                    ['id' => $this->nurse1->id, 'direction' => 'inbound'],
                    ['id' => $this->nurse2->id, 'direction' => 'inbound'],
                ],
            ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'scenarios',
            'driver_capacity',
            'vehicle_label',
        ]);

        // Scenarios must go from 1 to driver car capacity (4)
        $response->assertJsonCount(4, 'scenarios');

        // Verify the per-nurse shares are at least 7.00
        $this->assertGreaterThanOrEqual(7.00, $response->json('scenarios.1.total_fare'));
        $this->assertGreaterThanOrEqual(7.00, $response->json('scenarios.1.per_nurse'));
        if (config('tms.fare_fix_v1')) {
            $this->assertEquals(3.50, $response->json('scenarios.2.per_nurse'));
        } else {
            $this->assertEquals(7.00, $response->json('scenarios.2.per_nurse'));
        }
    }

    public function test_confirm_booking_creates_trip_and_bookings_and_allocates_fare(): void
    {
        $hospital = \App\Models\TmsHospital::create([
            'name'      => 'Royal Free Hospital',
            'address'   => 'Pond St, London NW3 2QG',
            'lat'       => 51.5540,
            'lng'       => -0.1652,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('tms.confirm'), [
                'direction'          => 'inbound',
                'pickup_address'     => 'Euston Road, London',
                'pickup_lat'         => 51.5298,
                'pickup_lng'         => -0.1343,
                'dropoff_address'    => 'Royal Free Hospital, London',
                'dropoff_lat'        => 51.5540,
                'dropoff_lng'        => -0.1652,
                'driver_distance_km' => 8.5,
                'waiting_minutes'    => 15, // 1 block = £2.50
                'addons'             => 0.00,
                'scheduled_at'       => now()->addHours(2)->format('Y-m-d H:i:s'),
                'cluster_id'         => $this->cluster->id,
                'hospital_id'        => $hospital->id,
                'driver_id'          => $this->driver->id,
                'org_id'             => $this->org->id,
                'nurse_ids'          => [$this->nurse1->id, $this->nurse2->id], // 2 nurses selected
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);
        $response->assertJsonPath('nurse_count', 2);

        // Verify Trip was created
        $trip = TmsTrip::first();
        $this->assertNotNull($trip);
        $this->assertEquals('inbound', $trip->direction);
        $this->assertEquals(3.69, $trip->driver_distance_km);

        // Verify Bookings were created
        $this->assertEquals(2, TmsBooking::count());
        $bookings = TmsBooking::all();
        foreach ($bookings as $b) {
            $this->assertEquals('confirmed', $b->status);
            $this->assertEquals($trip->id, $b->trip_id);
            $this->assertContains($b->nurse_id, [$this->nurse1->id, $this->nurse2->id]);
        }
    }

    public function test_auto_cluster_endpoint_groups_by_proximity_and_capacity(): void
    {
        // Set up driver coordinates to Euston (51.5281, -0.1336)
        $this->driver->update([
            'base_address' => 'Euston Station, London NW1 2HS',
            'base_lat' => 51.5281,
            'base_lng' => -0.1336,
            'car_capacity' => 1, // Only 1 nurse per cluster to test chunking
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('tms.auto-cluster'), [
                'driver_id' => $this->driver->id,
                'org_id'    => $this->org->id,
                'radius_km' => 50,
            ]);

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'clusters' => [
                '*' => [
                    'id',
                    'name',
                    'nurses' => [
                        '*' => [
                            'id',
                            'full_name',
                            'employee_id',
                            'phone',
                            'home_address',
                            'home_lat',
                            'home_lng',
                            'cluster',
                            'distance_km',
                        ]
                    ]
                ]
            ],
            'driver_capacity',
            'driver_base',
        ]);

        // Since driver capacity is 1 and we have 2 nurses:
        // We expect 2 separate clusters (Cluster A and Cluster B)
        $response->assertJsonCount(2, 'clusters');
        
        // Nurse 1 (Sarah Connor) is NW1 6XE (51.5237, -0.1585) - distance from Euston is ~1.8km
        // Nurse 2 (John Doe) is NW1 5LT (51.5225, -0.1601) - distance from Euston is ~1.9km
        // So Sarah Connor is closer and must be in the first cluster (Group 1)
        $response->assertJsonPath('clusters.0.nurses.0.full_name', 'Sarah Connor');
        $response->assertJsonPath('clusters.1.nurses.0.full_name', 'John Doe');
    }

    public function test_booking_cancellation_recalculates_splits_and_logs_audit(): void
    {
        // 1. Setup a trip with 2 nurses and fare allocation
        $trip = TmsTrip::create([
            'trip_id'              => 'NSG_TRIP0001',
            'cluster_id'           => $this->cluster->id,
            'driver_id'            => $this->driver->id,
            'org_id'               => $this->org->id,
            'scheduled_at'         => now()->addHours(2),
            'direction'            => 'inbound',
            'pickup_zone_address'  => 'Euston Road, London',
            'pickup_zone_lat'      => 51.5298,
            'pickup_zone_lng'      => -0.1343,
            'dropoff_zone_address' => 'Royal Free Hospital, London',
            'dropoff_zone_lat'     => 51.5540,
            'dropoff_zone_lng'     => -0.1652,
            'driver_distance_km'   => 10.0,
        ]);

        // total fare = 10km * 0.28/km = £2.80 + 8% fuel adjustment (£0.22) = £3.02
        // per nurse for 2 nurses = £1.51 each
        $b1 = TmsBooking::create([
            'booking_ref'     => 'BK-T1',
            'trip_id'         => $trip->id,
            'org_id'          => $this->org->id,
            'nurse_id'        => $this->nurse1->id,
            'pickup_address'  => $this->nurse1->home_address,
            'dropoff_address' => 'Royal Free Hospital, London',
            'distance_km'     => 10.0,
            'fare_share'      => 1.51,
            'status'          => 'confirmed',
        ]);

        $b2 = TmsBooking::create([
            'booking_ref'     => 'BK-T2',
            'trip_id'         => $trip->id,
            'org_id'          => $this->org->id,
            'nurse_id'        => $this->nurse2->id,
            'pickup_address'  => $this->nurse2->home_address,
            'dropoff_address' => 'Royal Free Hospital, London',
            'distance_km'     => 10.0,
            'fare_share'      => 1.51,
            'status'          => 'confirmed',
        ]);

        \App\Models\TmsFareAllocation::create([
            'trip_id'               => $trip->id,
            'driver_distance_km'    => 10.0,
            'mileage_rate_per_km'   => 0.28,
            'base_fare'             => 2.80,
            'waiting_minutes'       => 0,
            'waiting_charge'        => 0.0,
            'addons'                => 0.0,
            'fuel_adjustment_type'  => 'percentage',
            'fuel_adjustment_value' => 8.0,
            'fuel_adjustment_amt'   => 0.22,
            'total_fare'            => 3.02,
            'nurse_count'           => 2,
            'per_nurse'             => 1.51,
            'calculated_at'         => now(),
        ]);

        // 2. Perform cancellation
        $response = $this->actingAs($this->user)
            ->post(route('tms.bookings.cancel', $b1->id));

        $response->assertRedirect();

        // 3. Verify status changes
        $b1->refresh();
        $b2->refresh();
        $this->assertEquals('cancelled', $b1->status);
        $this->assertEquals('confirmed', $b2->status);

        // 4. Verify fare shares are updated
        if (config('tms.fare_fix_v1')) {
            $this->assertEquals(7.00, $b2->fare_share);
            $allocation = \App\Models\TmsFareAllocation::where('trip_id', $trip->id)->first();
            $this->assertEquals(1, $allocation->nurse_count);
            $this->assertEquals(7.00, $allocation->per_nurse);
        } else {
            $this->assertEquals(7.56, $b2->fare_share);
            $allocation = \App\Models\TmsFareAllocation::where('trip_id', $trip->id)->first();
            $this->assertEquals(1, $allocation->nurse_count);
            $this->assertEquals(7.56, $allocation->per_nurse);
        }

        // 5. Verify audit logs
        $this->assertDatabaseHas('tms_audit_logs', [
            'entity_type' => 'booking',
            'entity_id'   => $b1->id,
            'action'      => 'booking_cancelled',
        ]);

        $this->assertDatabaseHas('tms_audit_logs', [
            'entity_type' => 'fare',
            'action'      => 'fare_recalc',
        ]);
    }

    public function test_reassigning_booking_recalculates_fares_on_both_trips(): void
    {
        // 1. Create a target cluster and driver
        $targetCluster = TmsCluster::create([
            'name'       => 'West London / Paddington Pool',
            'route_zone' => 'West',
            'is_active'  => true,
        ]);

        $targetDriver = TmsDriver::create([
            'user_id'        => $this->user->id,
            'org_id'         => $this->org->id,
            'full_name'      => 'Alice Driver',
            'phone'          => '+447700900088',
            'licence_number' => 'DRV-12345-M',
            'car_make'       => 'Nissan',
            'car_model'      => 'Leaf',
            'car_reg'        => 'LD20 XYZ',
            'car_capacity'   => 4,
            'is_active'      => true,
        ]);

        // 2. Source trip with 2 bookings (total fare = 3.02, share = 1.51 each)
        $sourceTrip = TmsTrip::create([
            'trip_id'              => 'NSG_TRIP0001',
            'cluster_id'           => $this->cluster->id,
            'driver_id'            => $this->driver->id,
            'org_id'               => $this->org->id,
            'scheduled_at'         => now()->addHours(2),
            'direction'            => 'inbound',
            'pickup_zone_address'  => 'Euston Road, London',
            'driver_distance_km'   => 10.0,
            'dropoff_zone_address' => 'Royal Free Hospital, London',
        ]);

        $b1 = TmsBooking::create([
            'booking_ref'     => 'BK-S1',
            'trip_id'         => $sourceTrip->id,
            'org_id'          => $this->org->id,
            'nurse_id'        => $this->nurse1->id,
            'pickup_address'  => $this->nurse1->home_address,
            'dropoff_address' => 'Royal Free Hospital, London',
            'distance_km'     => 10.0,
            'fare_share'      => 1.51,
            'status'          => 'confirmed',
        ]);

        $b2 = TmsBooking::create([
            'booking_ref'     => 'BK-S2',
            'trip_id'         => $sourceTrip->id,
            'org_id'          => $this->org->id,
            'nurse_id'        => $this->nurse2->id,
            'pickup_address'  => $this->nurse2->home_address,
            'dropoff_address' => 'Royal Free Hospital, London',
            'distance_km'     => 10.0,
            'fare_share'      => 1.51,
            'status'          => 'confirmed',
        ]);

        \App\Models\TmsFareAllocation::create([
            'trip_id'               => $sourceTrip->id,
            'driver_distance_km'    => 10.0,
            'mileage_rate_per_km'   => 0.28,
            'base_fare'             => 2.80,
            'waiting_minutes'       => 0,
            'waiting_charge'        => 0.0,
            'addons'                => 0.0,
            'fuel_adjustment_type'  => 'percentage',
            'fuel_adjustment_value' => 8.0,
            'fuel_adjustment_amt'   => 0.22,
            'total_fare'            => 3.02,
            'nurse_count'           => 2,
            'per_nurse'             => 1.51,
            'calculated_at'         => now(),
        ]);

        // 3. Target trip with 1 booking (total fare = 1.51, share = 1.51)
        $targetTrip = TmsTrip::create([
            'trip_id'              => 'NSG_TRIP0002',
            'cluster_id'           => $targetCluster->id,
            'driver_id'            => $targetDriver->id,
            'org_id'               => $this->org->id,
            'scheduled_at'         => now()->addHours(2),
            'direction'            => 'inbound',
            'pickup_zone_address'  => 'Paddington, London',
            'driver_distance_km'   => 5.0,
            'dropoff_zone_address' => 'Royal Free Hospital, London',
        ]);

        $nurse3 = TmsNurse::create([
            'org_id'       => $this->org->id,
            'cluster_id'   => $targetCluster->id,
            'full_name'    => 'Bruce Wayne',
            'phone'        => '+447700900300',
            'employee_id'  => 'NHS-N003',
            'home_address' => 'Paddington, London',
            'home_lat'     => 51.5175,
            'home_lng'     => -0.1750,
            'is_active'    => true,
        ]);

        $b3 = TmsBooking::create([
            'booking_ref'     => 'BK-T3',
            'trip_id'         => $targetTrip->id,
            'org_id'          => $this->org->id,
            'nurse_id'        => $nurse3->id,
            'pickup_address'  => $nurse3->home_address,
            'dropoff_address' => 'Royal Free Hospital, London',
            'distance_km'     => 5.0,
            'fare_share'      => 1.51,
            'status'          => 'confirmed',
        ]);

        \App\Models\TmsFareAllocation::create([
            'trip_id'               => $targetTrip->id,
            'driver_distance_km'    => 5.0,
            'mileage_rate_per_km'   => 0.28,
            'base_fare'             => 1.40,
            'waiting_minutes'       => 0,
            'waiting_charge'        => 0.0,
            'addons'                => 0.0,
            'fuel_adjustment_type'  => 'percentage',
            'fuel_adjustment_value' => 8.0,
            'fuel_adjustment_amt'   => 0.11,
            'total_fare'            => 1.51,
            'nurse_count'           => 1,
            'per_nurse'             => 1.51,
            'calculated_at'         => now(),
        ]);

        // 4. Perform drag-and-drop reassignment of b1 to target cluster
        $response = $this->actingAs($this->user)
            ->patchJson(route('tms.clusters.assign'), [
                'booking_id' => $b1->id,
                'cluster_id' => $targetCluster->id,
            ]);

        $response->assertStatus(200);

        // 5. Verify reassignment
        $b1->refresh();
        $b2->refresh();
        $b3->refresh();

        $this->assertEquals($targetTrip->id, $b1->trip_id);

        // Source trip and target trip verification based on fare calculation version
        if (config('tms.fare_fix_v1')) {
            $this->assertEquals(7.00, $b2->fare_share);
            $this->assertEquals(3.50, $b1->fare_share);
            $this->assertEquals(3.50, $b3->fare_share);
        } else {
            $this->assertEquals(7.56, $b2->fare_share);
            $this->assertEquals(7.00, $b1->fare_share);
            $this->assertEquals(7.00, $b3->fare_share);
        }

        // Verify Audit Logs
        $this->assertDatabaseHas('tms_audit_logs', [
            'entity_type' => 'booking',
            'entity_id'   => $b1->id,
            'action'      => 'cluster_reassign',
        ]);

        $this->assertDatabaseHas('tms_audit_logs', [
            'entity_type' => 'fare',
            'entity_id'   => $sourceTrip->id,
            'action'      => 'fare_recalc',
        ]);
    }

    public function test_confirm_booking_saves_booking_agent_id(): void
    {
        $hospital = \App\Models\TmsHospital::create([
            'name'      => 'Royal Free Hospital',
            'address'   => 'Pond St, London NW3 2QG',
            'lat'       => 51.5540,
            'lng'       => -0.1652,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('tms.confirm'), [
                'direction'          => 'inbound',
                'pickup_address'     => 'Euston Road, London',
                'pickup_lat'         => 51.5298,
                'pickup_lng'         => -0.1343,
                'dropoff_address'    => 'Royal Free Hospital, London',
                'dropoff_lat'        => 51.5540,
                'dropoff_lng'        => -0.1652,
                'driver_distance_km' => 8.5,
                'waiting_minutes'    => 0,
                'addons'             => 0.00,
                'scheduled_at'       => now()->addHours(2)->format('Y-m-d H:i:s'),
                'cluster_id'         => $this->cluster->id,
                'hospital_id'        => $hospital->id,
                'driver_id'          => $this->driver->id,
                'booking_agent_id'   => $this->user->id,
                'nurse_ids'          => [$this->nurse1->id],
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        // Verify that the booking and trip record both save the booking_agent_id
        $booking = TmsBooking::where('booking_agent_id', $this->user->id)->first();
        $this->assertNotNull($booking);
        $this->assertEquals($this->user->id, $booking->booking_agent_id);

        $trip = TmsTrip::where('booking_agent_id', $this->user->id)->first();
        $this->assertNotNull($trip);
        $this->assertEquals($this->user->id, $trip->booking_agent_id);
    }

    public function test_confirm_booking_calculates_with_150_threshold_and_orders_waypoints(): void
    {
        $hospital = \App\Models\TmsHospital::create([
            'name'      => 'St Thomas\' Hospital',
            'address'   => 'Westminster Bridge Rd, London SE1 7EH',
            'lat'       => 51.5009,
            'lng'       => -0.1189,
            'is_active' => true,
        ]);

        // Base coordinates: Driver is in Salisbury (51.0688, -1.7945)
        $this->driver->update([
            'base_address' => 'Salisbury',
            'base_lat'     => 51.0688,
            'base_lng'     => -1.7945,
        ]);

        // Let's create two nurses:
        // Nurse 1: In Yeovil (50.9413, -2.6325) - ~60km from Salisbury
        $this->nurse1->update([
            'home_address' => 'Yeovil',
            'home_lat'     => 50.9413,
            'home_lng'     => -2.6325,
        ]);

        // Nurse 2: In Poole (50.7150, -1.9870) - ~40km from Salisbury
        $this->nurse2->update([
            'home_address' => 'Poole',
            'home_lat'     => 50.7150,
            'home_lng'     => -1.9870,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('tms.confirm'), [
                'direction'          => 'inbound',
                'pickup_address'     => 'Salisbury',
                'pickup_lat'         => 51.0688,
                'pickup_lng'         => -1.7945,
                'dropoff_address'    => 'St Thomas\' Hospital',
                'dropoff_lat'        => 51.5009,
                'dropoff_lng'        => -0.1189,
                'driver_distance_km' => 20.0, // base pay will be max(7, miles * rate)
                'waiting_minutes'    => 0,
                'addons'             => 10.00,
                'scheduled_at'       => now()->addHours(2)->format('Y-m-d H:i:s'),
                'cluster_id'         => $this->cluster->id,
                'hospital_id'        => $hospital->id,
                'driver_id'          => $this->driver->id,
                'org_id'             => $this->org->id,
                'nurse_ids'          => [$this->nurse1->id, $this->nurse2->id],
            ]);

        $response->assertStatus(200);

        $trip = TmsTrip::orderBy('id', 'desc')->first();
        $this->assertNotNull($trip);

        // Verify waypoints order:
        // Driver Base (Salisbury) -> Pickups: Poole is closer to Salisbury than Yeovil, so Poole must be visited first!
        // Salisbury to Poole is ~41.6km. Salisbury to Yeovil is ~60.3km.
        // So Poole must be Pickup 1, Yeovil must be Pickup 2.
        $wps = $trip->route_waypoints;

        $this->assertEquals('start', $wps[0]['type']); // Driver Base
        $this->assertEquals('pickup', $wps[1]['type']);
        $this->assertEquals('Poole', $wps[1]['address']); // Poole is picked up first!
        $this->assertEquals('pickup', $wps[2]['type']);
        $this->assertEquals('Yeovil', $wps[2]['address']); // Yeovil is picked up second!
        $this->assertEquals('hospital', $wps[3]['type']); // Hospital stop
        $this->assertEquals('end', $wps[4]['type']); // Driver Base

        // Let's also assert the fare allocation details under £150 threshold
        $allocation = $trip->fareAllocation;
        $this->assertNotNull($allocation);
        $this->assertLessThanOrEqual(150.00, $allocation->total_fare);
        $this->assertEquals(0.00, $allocation->org_wallet_contribution); // Paid entirely by nurses split equally
        $this->assertEquals(round($allocation->total_fare / 2, 2), $allocation->per_nurse);
    }

    public function test_confirm_booking_supports_multiple_hospitals_per_nurse(): void
    {
        $hosp1 = \App\Models\TmsHospital::create([
            'name'      => 'St Mary\'s Hospital',
            'address'   => 'Praed St, London W2 1NY',
            'lat'       => 51.5172,
            'lng'       => -0.1738,
            'is_active' => true,
        ]);

        $hosp2 = \App\Models\TmsHospital::create([
            'name'      => 'Royal Free Hospital',
            'address'   => 'Pond St, London NW3 2QG',
            'lat'       => 51.5540,
            'lng'       => -0.1652,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson(route('tms.confirm'), [
                'direction'          => 'inbound',
                'pickup_address'     => 'Euston Road, London',
                'pickup_lat'         => 51.5298,
                'pickup_lng'         => -0.1343,
                'dropoff_address'    => 'Default Hospital, London',
                'dropoff_lat'        => 51.5540,
                'dropoff_lng'        => -0.1652,
                'driver_distance_km' => 15.0,
                'waiting_minutes'    => 0,
                'addons'             => 0.00,
                'scheduled_at'       => now()->addHours(2)->format('Y-m-d H:i:s'),
                'cluster_id'         => $this->cluster->id,
                'hospital_id'        => $hosp1->id,
                'hospital_ids'       => [
                    $this->nurse1->id => $hosp1->id,
                    $this->nurse2->id => $hosp2->id,
                ],
                'driver_id'          => $this->driver->id,
                'org_id'             => $this->org->id,
                'nurse_ids'          => [$this->nurse1->id, $this->nurse2->id],
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        // Verify bookings have unique hospital_ids and dropoff addresses
        $b1 = TmsBooking::where('nurse_id', $this->nurse1->id)->orderBy('id', 'desc')->first();
        $b2 = TmsBooking::where('nurse_id', $this->nurse2->id)->orderBy('id', 'desc')->first();

        $this->assertEquals($hosp1->id, $b1->hospital_id);
        $this->assertEquals($hosp1->address, $b1->dropoff_address);

        $this->assertEquals($hosp2->id, $b2->hospital_id);
        $this->assertEquals($hosp2->address, $b2->dropoff_address);

        // Verify trip has waypoints for both hospitals
        $trip = $b1->trip;
        $this->assertNotNull($trip);
        $wps = $trip->route_waypoints;

        $hospitalAddresses = collect($wps)->filter(fn($wp) => $wp['type'] === 'hospital')->pluck('address');
        $this->assertContains($hosp1->address, $hospitalAddresses);
        $this->assertContains($hosp2->address, $hospitalAddresses);
    }

    public function test_crm_sync_nurse_endpoint(): void
    {
        $response = $this->postJson('/api/crm/sync-nurse', [
            'employee_id'  => 'NHS-N999',
            'full_name'    => 'Grace Hopper',
            'phone'        => '+447700900999',
            'home_address' => '1 Main St, Cambridge',
            'home_lat'     => 52.2053,
            'home_lng'     => 0.1218,
            'role'         => 'RGN',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        $this->assertDatabaseHas('tms_nurses', [
            'employee_id' => 'NHS-N999',
            'full_name'   => 'Grace Hopper',
            'home_lat'    => 52.2053,
        ]);
    }

    public function test_crm_sync_driver_endpoint(): void
    {
        $response = $this->postJson('/api/crm/sync-driver', [
            'licence_number' => 'LIC-999-D',
            'full_name'      => 'Alan Turing',
            'phone'          => '+447700900998',
            'car_make'       => 'Tesla',
            'car_model'      => 'Model 3',
            'car_reg'        => 'TS24 XYZ',
            'car_capacity'   => 5,
            'base_address'   => 'Bletchley Park',
            'base_lat'       => 51.9977,
            'base_lng'       => -0.7407,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        $this->assertDatabaseHas('tms_drivers', [
            'licence_number' => 'LIC-999-D',
            'full_name'      => 'Alan Turing',
            'car_reg'        => 'TS24 XYZ',
        ]);
    }

    public function test_crm_sync_hospital_endpoint(): void
    {
        $response = $this->postJson('/api/crm/sync-hospital', [
            'id'        => 9999,
            'name'      => 'General Hospital',
            'address'   => 'Medical Way, London',
            'lat'       => 51.5074,
            'lng'       => -0.1278,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        $this->assertDatabaseHas('tms_hospitals', [
            'id'   => 9999,
            'name' => 'General Hospital',
            'lat'  => 51.5074,
        ]);
    }
}


