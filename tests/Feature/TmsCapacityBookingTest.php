<?php

namespace Tests\Feature;

use App\Models\TmsBooking;
use App\Models\TmsCluster;
use App\Models\TmsDriver;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsHospital;
use App\Models\TmsTrip;
use App\Models\TmsShiftConfiguration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TmsCapacityBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private TmsOrganisation $org;
    private TmsDriver $driver;
    private TmsCluster $cluster;
    private TmsNurse $nurse;
    private TmsHospital $hospital;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = TmsOrganisation::create([
            'name'                  => 'Test Trust',
            'contact_email'         => 'test@trust.org',
            'fuel_adjustment_type'  => 'percentage',
            'fuel_adjustment_value' => 5.0,
            'is_active'             => true,
        ]);

        $this->user = User::create([
            'name'     => 'Test Admin',
            'email'    => 'admin@nsg-tms.local',
            'password' => bcrypt('password'),
            'role'     => 'admin',
        ]);

        $this->driver = TmsDriver::create([
            'org_id'         => $this->org->id,
            'full_name'      => 'Robert Driver',
            'phone'          => '+447700900077',
            'licence_number' => 'DRV-12345-L',
            'car_capacity'   => 4,
            'is_active'      => true,
        ]);

        $this->cluster = TmsCluster::create([
            'name'       => 'Test Cluster',
            'route_zone' => 'Central',
            'is_active'  => true,
        ]);

        $this->hospital = TmsHospital::create([
            'name'      => 'Test Hospital',
            'address'   => '1 Hospital Rd, London',
            'lat'       => 51.5000,
            'lng'       => -0.1200,
            'is_active' => true,
        ]);

        $this->nurse = TmsNurse::create([
            'org_id'       => $this->org->id,
            'cluster_id'   => $this->cluster->id,
            'full_name'    => 'Sarah Connor',
            'role'         => 'Band 5 Nurse',
            'phone'        => '+447700900100',
            'employee_id'  => 'NHS-N001',
            'home_address' => 'Baker St, London NW1 6XE',
            'home_lat'     => 51.5237,
            'home_lng'     => -0.1585,
            'is_active'    => true,
        ]);

        // Seed shift configs
        TmsShiftConfiguration::create([
            'shift_name'   => 'Early',
            'start_time'   => '09:00',
            'end_time'     => '14:00',
            'unit_break'   => '00:00',
            'staff_break'  => '00:00',
            'units_hours'  => 5,
            'staffs_hours' => 5,
        ]);
        TmsShiftConfiguration::create([
            'shift_name'   => 'Night',
            'start_time'   => '20:00',
            'end_time'     => '08:00',
            'unit_break'   => '00:00',
            'staff_break'  => '00:00',
            'units_hours'  => 12,
            'staffs_hours' => 12,
        ]);
    }

    public function test_confirm_booking_populates_role_and_shift_details(): void
    {
        $scheduledAt = '2026-06-10 09:00:00'; // 09:00 is Early shift

        $response = $this->actingAs($this->user)
            ->postJson(route('tms.confirm'), [
                'direction'          => 'inbound',
                'pickup_address'     => 'Baker St, London NW1 6XE',
                'pickup_lat'         => 51.5237,
                'pickup_lng'         => -0.1585,
                'dropoff_address'    => '1 Hospital Rd, London',
                'dropoff_lat'        => 51.5000,
                'dropoff_lng'        => -0.1200,
                'driver_distance_km' => 10.0,
                'waiting_minutes'    => 0,
                'addons'             => 0.00,
                'scheduled_at'       => $scheduledAt,
                'cluster_id'         => $this->cluster->id,
                'hospital_id'        => $this->hospital->id,
                'driver_id'          => $this->driver->id,
                'org_id'             => $this->org->id,
                'nurse_ids'          => [$this->nurse->id],
            ]);

        $response->assertStatus(200);

        // Assert booking details
        $booking = TmsBooking::first();
        $this->assertNotNull($booking);
        $this->assertEquals('Band 5 Nurse', $booking->role);
        $this->assertEquals('2026-06-10', $booking->shift_date->toDateString());
        $this->assertEquals('2026-06-10 09:00:00', $booking->shift_start->format('Y-m-d H:i:s'));
        $this->assertEquals('2026-06-10 14:00:00', $booking->shift_end->format('Y-m-d H:i:s'));
    }

    public function test_confirm_booking_populates_overnight_shift_end(): void
    {
        $scheduledAt = '2026-06-10 20:00:00'; // 20:00 is Night shift (overnight)

        $response = $this->actingAs($this->user)
            ->postJson(route('tms.confirm'), [
                'direction'          => 'inbound',
                'pickup_address'     => 'Baker St, London NW1 6XE',
                'pickup_lat'         => 51.5237,
                'pickup_lng'         => -0.1585,
                'dropoff_address'    => '1 Hospital Rd, London',
                'dropoff_lat'        => 51.5000,
                'dropoff_lng'        => -0.1200,
                'driver_distance_km' => 10.0,
                'waiting_minutes'    => 0,
                'addons'             => 0.00,
                'scheduled_at'       => $scheduledAt,
                'cluster_id'         => $this->cluster->id,
                'hospital_id'        => $this->hospital->id,
                'driver_id'          => $this->driver->id,
                'org_id'             => $this->org->id,
                'nurse_ids'          => [$this->nurse->id],
            ]);

        $response->assertStatus(200);

        // Assert booking details
        $booking = TmsBooking::first();
        $this->assertNotNull($booking);
        $this->assertEquals('Band 5 Nurse', $booking->role);
        $this->assertEquals('2026-06-10', $booking->shift_date->toDateString());
        $this->assertEquals('2026-06-10 20:00:00', $booking->shift_start->format('Y-m-d H:i:s'));
        // Night shift ends at 08:00 the next day
        $this->assertEquals('2026-06-11 08:00:00', $booking->shift_end->format('Y-m-d H:i:s'));
    }
}
