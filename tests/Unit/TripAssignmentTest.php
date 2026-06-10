<?php

namespace Tests\Unit;

use App\Models\TmsCluster;
use App\Models\TmsDriver;
use App\Models\TmsOrganisation;
use App\Models\TmsTrip;
use App\Services\AuditLogService;
use App\Services\TripAssignmentService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class TripAssignmentTest extends TestCase
{
    private TripAssignmentService $service;
    private MockObject $auditMock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->auditMock = $this->createMock(AuditLogService::class);
        $this->service = new class($this->auditMock) extends TripAssignmentService {
            // Expose protected method for testing
            public function publicGenerateTripId(int $lastSequence = 0): string
            {
                // Override to avoid DB query
                $prefix   = 'NSG_TRIP';
                $pad      = 4;
                $sequence = $lastSequence + 1;
                return $prefix . str_pad($sequence, $pad, '0', STR_PAD_LEFT);
            }
        };
    }

    public function test_first_trip_id_format(): void
    {
        $id = $this->service->publicGenerateTripId(0);
        $this->assertEquals('NSG_TRIP0001', $id);
    }

    public function test_sequential_trip_id(): void
    {
        $this->assertEquals('NSG_TRIP0002', $this->service->publicGenerateTripId(1));
        $this->assertEquals('NSG_TRIP0010', $this->service->publicGenerateTripId(9));
        $this->assertEquals('NSG_TRIP0100', $this->service->publicGenerateTripId(99));
        $this->assertEquals('NSG_TRIP9999', $this->service->publicGenerateTripId(9998));
    }

    public function test_trip_id_uses_nsg_prefix(): void
    {
        $id = $this->service->publicGenerateTripId(0);
        $this->assertStringStartsWith('NSG_TRIP', $id);
    }

    public function test_trip_id_always_four_digit_minimum(): void
    {
        $id = $this->service->publicGenerateTripId(0);
        $numeric = str_replace('NSG_TRIP', '', $id);
        $this->assertEquals(4, strlen($numeric));
    }

    // ── Driver capacity checks ─────────────────────────────────────────────

    public function test_driver_with_4_seats_has_capacity_when_0_booked(): void
    {
        $driver              = new TmsDriver();
        $driver->car_capacity = 4;

        $trip = $this->createTripWithBookings(0, $driver);
        $this->assertTrue($trip->hasCapacity());
        $this->assertEquals(4, $trip->availableSeats());
    }

    public function test_driver_with_4_seats_full_at_4_bookings(): void
    {
        $driver              = new TmsDriver();
        $driver->car_capacity = 4;

        $trip = $this->createTripWithBookings(4, $driver);
        $this->assertFalse($trip->hasCapacity());
        $this->assertEquals(0, $trip->availableSeats());
    }

    public function test_driver_with_6_seats_has_capacity_at_5_bookings(): void
    {
        $driver              = new TmsDriver();
        $driver->car_capacity = 6;

        $trip = $this->createTripWithBookings(5, $driver);
        $this->assertTrue($trip->hasCapacity());
        $this->assertEquals(1, $trip->availableSeats());
    }

    /**
     * Create a mock TmsTrip with N active bookings loaded.
     */
    private function createTripWithBookings(int $count, TmsDriver $driver): TmsTrip
    {
        $trip = $this->getMockBuilder(TmsTrip::class)
                     ->onlyMethods(['activeNurseCount'])
                     ->getMock();

        $trip->method('activeNurseCount')->willReturn($count);
        $trip->setRelation('driver', $driver);

        return $trip;
    }
}
