<?php

namespace Tests\Unit;

use App\Models\TmsOrganisation;
use App\Services\FareCalculatorService;
use PHPUnit\Framework\TestCase;

class FareCalculatorTest extends TestCase
{
    private FareCalculatorService $calc;
    private TmsOrganisation $orgPct;
    private TmsOrganisation $orgFlat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->calc = $this->makeCalc();

        // Org with 8% percentage fuel adjustment
        $this->orgPct  = new TmsOrganisation();
        $this->orgPct->fuel_adjustment_type  = 'percentage';
        $this->orgPct->fuel_adjustment_value = 8.00;

        // Org with £2.00 flat fuel adjustment
        $this->orgFlat = new TmsOrganisation();
        $this->orgFlat->fuel_adjustment_type  = 'flat';
        $this->orgFlat->fuel_adjustment_value = 2.00;
    }

    /** Build a calc service with fixed config values */
    private function makeCalc(?float $threshold = 10.0): FareCalculatorService
    {
        try {
            // Try to resolve config to see if Laravel is booted
            if (function_exists('config')) {
                config(['tms.cost_threshold_gbp' => $threshold]);
                return new FareCalculatorService();
            }
        } catch (\Throwable $e) {
            // Fall through to stub
        }

        // Stub config values for unit tests when Laravel is not booted
        return new class($threshold) extends FareCalculatorService {
            public function __construct(?float $threshold)
            {
                $this->ratePerKm             = 0.28;
                $this->waitingBlockMinutes   = 15;
                $this->waitingChargePerBlock = 2.50;
                $this->costThreshold         = $threshold ?? 10.0;
            }

            protected function isFareFixEnabled(): bool
            {
                return false;
            }
        };
    }

    // ── Basic fare with single nurse ──────────────────────────────────

    public function test_single_nurse_no_waiting_percentage_fuel(): void
    {
        $result = $this->calc->calculate(10.0, 0, 1, $this->orgPct);

        $this->assertEquals(9.80, $result['base_fare']);       // 7.00 + (10 × 0.28) = 9.80
        $this->assertEquals(0.00, $result['waiting_charge']);   // 0 min
        $this->assertEquals(0.78, $result['fuel_adjustment_amt']); // 8% of 9.80 = 0.784 → 0.78 (rounded)
        $this->assertEquals(10.58, $result['total_fare']);      // 9.80 + 0.78 = 10.58
        $this->assertEquals(10.58, $result['per_nurse']);       // 10.58
        $this->assertEquals(1,    $result['nurse_count']);
    }

    // ── Waiting charge: Assumed as zero for Phase 1 ───────────────────────────

    public function test_waiting_charge_14_minutes_is_zero(): void
    {
        $result = $this->calc->calculate(5.0, 14, 1, $this->orgPct);
        $this->assertEquals(0, $result['waiting_blocks']);
        $this->assertEquals(0.00, $result['waiting_charge']);
    }

    public function test_waiting_charge_15_minutes_is_zero_in_phase_1(): void
    {
        $result = $this->calc->calculate(5.0, 15, 1, $this->orgPct);
        $this->assertEquals(0,    $result['waiting_blocks']);
        $this->assertEquals(0.00, $result['waiting_charge']);
    }

    public function test_waiting_charge_29_minutes_is_zero_in_phase_1(): void
    {
        $result = $this->calc->calculate(5.0, 29, 1, $this->orgPct);
        $this->assertEquals(0,    $result['waiting_blocks']);
        $this->assertEquals(0.00, $result['waiting_charge']);
    }

    public function test_waiting_charge_30_minutes_is_zero_in_phase_1(): void
    {
        $result = $this->calc->calculate(5.0, 30, 1, $this->orgPct);
        $this->assertEquals(0,    $result['waiting_blocks']);
        $this->assertEquals(0.00, $result['waiting_charge']);
    }

    // ── Flat fuel adjustment ───────────────────────────────────────────────

    public function test_flat_fuel_adjustment(): void
    {
        $result = $this->calc->calculate(10.0, 0, 1, $this->orgFlat);
        $this->assertEquals(2.00, $result['fuel_adjustment_amt']); // flat £2.00
    }

    // ── Multi-nurse split ──────────────────────────────────────────────

    public function test_four_nurse_split(): void
    {
        $result = $this->calc->calculate(20.0, 0, 4, $this->orgPct);

        // base = 7.00 + (20 × 0.28) = 12.60 | fuel = 8% of 12.60 = 1.008 → 1.01 | total = 13.61
        // per_nurse = 13.61 / 4 = 3.40 -> normalized to 7.00
        $this->assertEquals(12.60, $result['base_fare']);
        $this->assertEquals(1.01, $result['fuel_adjustment_amt']);
        $this->assertEquals(28.00, $result['total_fare']);     // 7.00 * 4
        $this->assertEquals(7.00, $result['per_nurse']);
    }

    // ── Recalculate share ──────────────────────────────────────────────────

    public function test_recalculate_share_after_cancellation(): void
    {
        // Original: 4 nurses sharing £6.05 = £1.51 each
        // One cancels: 3 nurses sharing £6.05 = £2.02 each -> normalized to 7.00
        $newShare = $this->calc->recalculateShare(6.05, 3);
        $this->assertEquals(7.00, $newShare);
    }

    // ── Zero nurses guard ─────────────────────────────────────────────

    public function test_zero_nurses_defaults_to_one(): void
    {
        $result = $this->calc->calculate(5.0, 0, 0, $this->orgPct);
        $this->assertEquals(1, $result['nurse_count']);
    }

    // ── Add-ons ───────────────────────────────────────────────────────────

    public function test_addon_fee_included_in_total(): void
    {
        $result = $this->calc->calculate(10.0, 0, 1, $this->orgPct, addons: 5.00);
        $this->assertEquals(5.00, $result['addons']);
        // 9.80 base + 0.78 fuel + 5.00 addons = 15.58
        $this->assertEquals(15.58, $result['total_fare']);
    }

    // ── Fare Fix V1 Tests ───────────────────────────────────────────────

    private function makeNewCalc(?float $threshold = 10.0): FareCalculatorService
    {
        return new class($threshold) extends FareCalculatorService {
            public function __construct(?float $threshold)
            {
                $this->ratePerKm             = 0.28;
                $this->waitingBlockMinutes   = 15;
                $this->waitingChargePerBlock = 2.50;
                $this->costThreshold         = $threshold ?? 10.0;
            }

            protected function isFareFixEnabled(): bool
            {
                return true;
            }
        };
    }

    public function test_v1_base_pay_minimum(): void
    {
        $calcV1 = $this->makeNewCalc();
        // 1 mile * 0.45 = 0.45, which is < 7.00. Should normalize base pay to 7.00.
        $result = $calcV1->calculate(
            driverDistanceKm: 1.609, // ~1 mile
            waitingMinutes: 0,
            nurseCount: 1,
            org: $this->orgPct,
            addons: 0,
            totalApprovedMiles: 1.0,
            mileageRate: 0.45
        );

        $this->assertEquals(7.00, $result['base_fare']);
        $this->assertEquals(7.00, $result['driver_pay']);
        $this->assertEquals(7.00, $result['cost_pool']);
        $this->assertEquals(7.00, $result['per_nurse']);
    }

    public function test_v1_base_pay_calculated(): void
    {
        $calcV1 = $this->makeNewCalc();
        // 20 miles * 0.45 = 9.00, which is > 7.00. Base pay should be 9.00.
        $result = $calcV1->calculate(
            driverDistanceKm: 32.18, // ~20 miles
            waitingMinutes: 0,
            nurseCount: 1,
            org: $this->orgPct,
            addons: 0,
            totalApprovedMiles: 20.0,
            mileageRate: 0.45
        );

        $this->assertEquals(9.00, $result['base_fare']);
        $this->assertEquals(9.00, $result['driver_pay']);
        $this->assertEquals(9.00, $result['cost_pool']);
        $this->assertEquals(9.00, $result['per_nurse']);
    }

    public function test_v1_waiting_pay(): void
    {
        $calcV1 = $this->makeNewCalc();
        // 35 minutes = 2 blocks = 2 * 2.50 = 5.00 waiting pay.
        // Base pay = max(7.00, 10 * 0.45) = 7.00.
        $result = $calcV1->calculate(
            driverDistanceKm: 16.09,
            waitingMinutes: 35,
            nurseCount: 1,
            org: $this->orgPct,
            addons: 0,
            totalApprovedMiles: 10.0,
            mileageRate: 0.45
        );

        $this->assertEquals(5.00, $result['waiting_charge']);
        $this->assertEquals(12.00, $result['driver_pay']); // 7.00 base + 5.00 waiting
        $this->assertEquals(12.00, $result['cost_pool']);
    }

    public function test_v1_addons_split(): void
    {
        $calcV1 = $this->makeNewCalc();
        // Base pay = max(7.00, 10 * 0.45) = 7.00.
        // Waiting pay = 0.
        // Mileage correction = 1.50
        // Fuel surcharge = 2.00
        // Add-ons array:
        // - driver: 3.00
        // - cost_pool: 4.00
        // - both: 5.00
        $addOns = [
            ['type' => 'A', 'amount' => 3.00, 'applied_to' => 'driver'],
            ['type' => 'B', 'amount' => 4.00, 'applied_to' => 'cost_pool'],
            ['type' => 'C', 'amount' => 5.00, 'applied_to' => 'both'],
        ];

        $result = $calcV1->calculate(
            driverDistanceKm: 16.09,
            waitingMinutes: 0,
            nurseCount: 2,
            org: $this->orgPct,
            addons: 0,
            totalApprovedMiles: 10.0,
            mileageRate: 0.45,
            addOnsArray: $addOns,
            mileageCorrection: 1.50,
            fuelSurcharge: 2.00
        );

        // driver_pay = Base pay (7.00) + Waiting (0) + correction (1.50) + driver add-ons (3.00 + 5.00 = 8.00) = 16.50
        $this->assertEquals(16.50, $result['driver_pay']);

        // cost_pool = Base pay (7.00) + Waiting (0) + correction (1.50) + fuel surcharge (2.00) + cost_pool add-ons (4.00 + 5.00 = 9.00) = 19.50
        $this->assertEquals(19.50, $result['cost_pool']);

        // per_passenger_share = capped threshold (10.00) / 2 = 5.00
        $this->assertEquals(5.00, $result['per_nurse']);
        // org_wallet_contribution = cost_pool (19.50) - threshold (10.00) = 9.50
        $this->assertEquals(9.50, $result['org_wallet_contribution']);
    }

    public function test_v1_no_minimum_share_normalization(): void
    {
        $calcV1 = $this->makeNewCalc();
        // Base pay = max(7.00, 10 * 0.45) = 7.00.
        // 4 nurses sharing 7.00. Per nurse share = 7.00 / 4 = 1.75.
        // Under old formula this would normalize to 7.00.
        $result = $calcV1->calculate(
            driverDistanceKm: 16.09,
            waitingMinutes: 0,
            nurseCount: 4,
            org: $this->orgPct,
            addons: 0,
            totalApprovedMiles: 10.0,
            mileageRate: 0.45
        );

        $this->assertEquals(1.75, $result['per_nurse']);
    }

    public function test_v1_new_threshold_150(): void
    {
        // New default threshold = 150.0
        $calcV1 = $this->makeNewCalc(150.0);

        // Case A: Cost Pool <= 150.0 (e.g. £120.00 split by 3 nurses)
        $resultUnder = $calcV1->calculate(
            driverDistanceKm: 100.0,
            waitingMinutes: 0,
            nurseCount: 3,
            org: $this->orgPct,
            addons: 0,
            totalApprovedMiles: 200.0, // 200 * 0.45 = 90.00
            mileageRate: 0.45,
            fuelSurcharge: 30.00 // cost pool = 90.00 + 30.00 = 120.00
        );

        $this->assertEquals(120.00, $resultUnder['cost_pool']);
        $this->assertEquals(40.00, $resultUnder['per_nurse']); // 120.00 / 3
        $this->assertEquals(0.00, $resultUnder['org_wallet_contribution']);
        $this->assertFalse($resultUnder['threshold_exceeded']);

        // Case B: Cost Pool > 150.0 (e.g. £240.00 split by 3 nurses)
        $resultOver = $calcV1->calculate(
            driverDistanceKm: 200.0,
            waitingMinutes: 0,
            nurseCount: 3,
            org: $this->orgPct,
            addons: 0,
            totalApprovedMiles: 400.0, // 400 * 0.45 = 180.00
            mileageRate: 0.45,
            fuelSurcharge: 60.00 // cost pool = 180.00 + 60.00 = 240.00
        );

        $this->assertEquals(240.00, $resultOver['cost_pool']);
        $this->assertEquals(50.00, $resultOver['per_nurse']); // 150.00 / 3
        $this->assertEquals(90.00, $resultOver['org_wallet_contribution']); // 240.00 - 150.00
        $this->assertTrue($resultOver['threshold_exceeded']);
    }
}
