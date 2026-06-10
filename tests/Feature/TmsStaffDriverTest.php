<?php

namespace Tests\Feature;

use App\Models\TmsBooking;
use App\Models\TmsCluster;
use App\Models\TmsDriver;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsHospital;
use App\Models\TmsTrip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TmsStaffDriverTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private TmsOrganisation $org;
    private TmsDriver $driver;
    private TmsNurse $nurse;
    private TmsHospital $hospital;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = TmsOrganisation::create([
            'name'                  => 'Test Organisation',
            'contact_email'         => 'test@org.local',
            'fuel_adjustment_type'  => 'percentage',
            'fuel_adjustment_value' => 5.0,
            'is_active'             => true,
        ]);

        $this->user = User::create([
            'name'     => 'Test User',
            'email'    => 'test@org.local',
            'password' => bcrypt('password'),
            'role'     => 'admin',
        ]);

        $this->driver = TmsDriver::create([
            'org_id'         => $this->org->id,
            'full_name'      => 'John Driver',
            'phone'          => '+447700900011',
            'licence_number' => 'DRV-ABC-1',
            'car_capacity'   => 4,
            'is_active'      => true,
        ]);

        $this->hospital = TmsHospital::create([
            'name'      => 'St Thomas\' Hospital',
            'address'   => 'Westminster Bridge Rd, London SE1 7EH',
            'lat'       => 51.4988,
            'lng'       => -0.1187,
            'is_active' => true,
        ]);

        $this->nurse = TmsNurse::create([
            'org_id'            => $this->org->id,
            'full_name'         => 'Jane Nurse',
            'employee_id'       => 'NSE100',
            'home_address'      => '10 Baker St, London NW1 5LJ',
            'home_lat'          => 51.5221,
            'home_lng'          => -0.1565,
            'mode_of_transport' => 'Self Transport',
            'is_active'         => true,
        ]);

        $trip = TmsTrip::create([
            'trip_id'            => 'NSG_TRIP0001',
            'org_id'             => $this->org->id,
            'driver_id'          => $this->driver->id,
            'direction'          => 'inbound',
            'status'             => 'pending',
            'scheduled_at'       => now()->addHours(2),
            'driver_distance_km' => 10.0,
            'total_km'           => 10.0,
        ]);

        TmsBooking::create([
            'booking_ref'     => 'BK-290721',
            'trip_id'         => $trip->id,
            'org_id'          => $this->org->id,
            'hospital_id'     => $this->hospital->id,
            'status'          => 'pending',
            'pickup_address'  => '10 Baker St, London NW1 5LJ',
            'pickup_lat'      => 51.5221,
            'pickup_lng'      => -0.1565,
            'dropoff_address' => 'Westminster Bridge Rd, London SE1 7EH',
            'dropoff_lat'     => 51.4988,
            'dropoff_lng'     => -0.1187,
        ]);
    }

    public function test_nurses_index_page_loads_and_creates_default_booking(): void
    {
        $response = $this->actingAs($this->user)->get(route('tms.nurses.index'));

        $response->assertStatus(200);

        $this->assertDatabaseHas('tms_bookings', [
            'booking_ref' => 'BK-290721',
            'status'      => 'pending',
        ]);
    }

    public function test_assign_nurse_to_shift_persists_in_database(): void
    {
        $response = $this->actingAs($this->user)->post(route('tms.nurses.assign'), [
            'nurse_id' => $this->nurse->id,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('tms_bookings', [
            'booking_ref' => 'BK-290721',
            'nurse_id'    => $this->nurse->id,
            'status'      => 'confirmed',
        ]);

        // Verify audit log
        $this->assertDatabaseHas('tms_audit_logs', [
            'entity_type' => 'booking',
            'action'      => 'booking_confirmed',
        ]);
    }

    public function test_clear_nurse_assignment_persists_in_database(): void
    {
        // Assign nurse first
        $this->actingAs($this->user)->post(route('tms.nurses.assign'), [
            'nurse_id' => $this->nurse->id,
        ]);

        // Clear assignment
        $response = $this->actingAs($this->user)->post(route('tms.nurses.clear-assignment'), [
            'booking_ref' => 'BK-290721',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('tms_bookings', [
            'booking_ref' => 'BK-290721',
            'nurse_id'    => null,
            'status'      => 'pending',
        ]);

        // Verify cancellation audit log
        $this->assertDatabaseHas('tms_audit_logs', [
            'entity_type' => 'booking',
            'action'      => 'booking_cancelled',
        ]);
    }

    public function test_save_shift_status_persists_in_database(): void
    {
        $response = $this->actingAs($this->user)->post(route('tms.nurses.save-status'), [
            'booking_ref' => 'BK-290721',
            'status'      => 'Declined',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('tms_bookings', [
            'booking_ref' => 'BK-290721',
            'status'      => 'cancelled', // Declined maps to cancelled
        ]);
    }

    public function test_driver_crud_operations(): void
    {
        // 1. Create Driver
        $response = $this->actingAs($this->user)->post(route('tms.drivers.store'), [
            'full_name'    => 'New Test Driver',
            'phone'        => '07700900022',
            'email'        => 'newdrv@test.local',
            'branch'       => 'Poole',
            'car_capacity' => 6,
            'base_address' => 'Euston Station, London NW1 2HS',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('tms_drivers', [
            'full_name' => 'New Test Driver',
            'email'     => 'newdrv@test.local',
        ]);

        $newDriver = TmsDriver::where('email', 'newdrv@test.local')->firstOrFail();

        // 2. Read Driver location
        $locResponse = $this->actingAs($this->user)->get(route('tms.drivers.location', $newDriver->id));
        $locResponse->assertStatus(200);
        $locResponse->assertJsonStructure(['id', 'full_name', 'vehicle', 'base_address', 'lat', 'lng']);

        // 3. Update Driver specs
        $updateResponse = $this->actingAs($this->user)->post(route('tms.drivers.update', $newDriver->id), [
            'full_name'    => 'Updated Driver Name',
            'phone'        => '07700900033',
            'email'        => 'newdrv@test.local',
            'branch'       => 'Yeovil',
            'car_capacity' => 8,
            'base_address' => 'Euston Station, London NW1 2HS',
            'is_active'    => 1,
        ]);

        $updateResponse->assertRedirect();
        $this->assertDatabaseHas('tms_drivers', [
            'id'           => $newDriver->id,
            'full_name'    => 'Updated Driver Name',
            'car_capacity' => 8,
        ]);

        // 4. Delete/archive driver
        $deleteResponse = $this->actingAs($this->user)->post(route('tms.drivers.destroy', $newDriver->id));
        $deleteResponse->assertRedirect();
        $this->assertDatabaseMissing('tms_drivers', [
            'id' => $newDriver->id,
        ]);
    }
}
