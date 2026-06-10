<?php

namespace App\Services;

use App\Models\TmsOrganisation;

class FareCalculatorService
{
    protected float $ratePerKm;
    protected int   $waitingBlockMinutes;
    protected float $waitingChargePerBlock;
    protected float $costThreshold;

    public function __construct()
    {
        $hasConfig = false;
        try {
            if (function_exists('app') && app()->bound('config')) {
                $hasConfig = true;
            }
        } catch (\Throwable $e) {
        }

        if ($hasConfig) {
            $this->ratePerKm             = (float) config('tms.mileage_rate_per_km', 0.28);
            $this->waitingBlockMinutes   = (int)   config('tms.waiting.block_minutes', 15);
            $this->waitingChargePerBlock = (float) config('tms.waiting.charge_per_block', 2.50);
            $this->costThreshold         = (float) config('tms.cost_threshold_gbp', 150.0);
        } else {
            $this->ratePerKm             = 0.28;
            $this->waitingBlockMinutes   = 15;
            $this->waitingChargePerBlock = 2.50;
            $this->costThreshold         = 150.0;
        }
    }

    protected function isFareFixEnabled(): bool
    {
        try {
            if (function_exists('app') && app()->bound('config')) {
                return (bool) config('tms.fare_fix_v1', true);
            }
        } catch (\Throwable $e) {
        }
        return true;
    }

    /**
     * Calculate a full itemised fare breakdown for a nurse trip.
     *
     * Formula:
     *   base_fare       = driver_distance_km × rate_per_km
     *   waiting_charge  = FLOOR(waiting_minutes / 15) × £2.50
     *   fuel_adjustment = base_fare × (value/100)  ← if percentage
     *                   | flat value               ← if flat
     *   total_fare      = base + waiting + addons + fuel_adj
     *   per_nurse       = round(total_fare / nurse_count, 2)
     *
     * @param  float            $driverDistanceKm   Total km the driver travels for this trip
     * @param  int              $waitingMinutes      Total waiting time in minutes
     * @param  int              $nurseCount          Active nurses sharing the trip cost
     * @param  TmsOrganisation  $org                 Org supplies fuel adjustment config
     * @param  float            $addons              Any fixed add-on charges
     * @param  float|null       $totalApprovedMiles  Operator-approved miles (new)
     * @param  float|null       $mileageRate         Mileage rate per mile (new)
     * @param  array|null       $addOnsArray         Array of {type, amount, applied_to} (new)
     * @param  float|null       $mileageCorrection   Mileage correction adjustment (new)
     * @param  float|null       $fuelSurcharge       Fuel surcharge adjustment (new)
     */
    public function calculate(
        float           $driverDistanceKm,
        int             $waitingMinutes,
        int             $nurseCount,
        TmsOrganisation $org,
        float           $addons = 0.0,
        ?float          $totalApprovedMiles = null,
        ?float          $mileageRate = null,
        ?array          $addOnsArray = null,
        ?float          $mileageCorrection = null,
        ?float          $fuelSurcharge = null,
    ): array {
        $nurseCount = max(1, $nurseCount);

        // Check if new fare calculation fix is enabled
        if ($this->isFareFixEnabled()) {
            // Default miles = km converted to miles if not provided
            if ($totalApprovedMiles === null) {
                $totalApprovedMiles = round($driverDistanceKm * 0.621371, 2);
            }
            if ($mileageRate === null) {
                $mileageRate = 0.4500;
            }
            if ($mileageCorrection === null) {
                $mileageCorrection = 0.00;
            }
            if ($fuelSurcharge === null) {
                $fuelSurcharge = 0.00;
            }
            if ($addOnsArray === null) {
                $addOnsArray = [];
            }

            // 1. Base Pay: max(£7.00, total_approved_miles * mileage_rate)
            $basePay = max(7.00, round($totalApprovedMiles * $mileageRate, 2));

            // 2. Waiting Pay: floor(waiting_minutes / 15) * £2.50
            $waitingBlocks = intdiv($waitingMinutes, $this->waitingBlockMinutes);
            $waitingPay = round($waitingBlocks * $this->waitingChargePerBlock, 2);

            // 3. Add-ons: itemized by applied_to
            $addOnsDriverSum = 0.00;
            $addOnsCostPoolSum = 0.00;
            $addOnsTotalSum = 0.00;

            foreach ($addOnsArray as $addOn) {
                $amt = (float) ($addOn['amount'] ?? 0);
                $appliesTo = strtolower($addOn['applied_to'] ?? 'both');
                
                $addOnsTotalSum += $amt;

                if ($appliesTo === 'driver') {
                    $addOnsDriverSum += $amt;
                } elseif ($appliesTo === 'cost_pool') {
                    $addOnsCostPoolSum += $amt;
                } else { // 'both'
                    $addOnsDriverSum += $amt;
                    $addOnsCostPoolSum += $amt;
                }
            }

            // 4. Driver Pay
            $driverPay = round($basePay + $waitingPay + $mileageCorrection + $addOnsDriverSum, 2);

            // 5. Cost Pool
            $costPool = round($basePay + $waitingPay + $mileageCorrection + $fuelSurcharge + $addOnsCostPoolSum, 2);

            // 6. Per Passenger Share & Org Wallet Contribution: Cap nurse share at threshold, excess paid by org
            $threshold = $this->costThreshold;
            if ($costPool > $threshold) {
                $orgWalletContribution = round($costPool - $threshold, 2);
                $perPassengerShare = round($threshold / $nurseCount, 2);
            } else {
                $orgWalletContribution = 0.00;
                $perPassengerShare = round($costPool / $nurseCount, 2);
            }

            // 7. Threshold check
            $thresholdExceeded = $this->exceedsTotalThreshold($costPool, $this->costThreshold);

            return [
                'driver_distance_km'     => $driverDistanceKm,
                'mileage_rate_per_km'    => $this->ratePerKm,
                'base_fare'              => $basePay,
                'waiting_minutes'        => $waitingMinutes,
                'waiting_blocks'         => $waitingBlocks,
                'waiting_charge'         => $waitingPay,
                'addons'                 => $addOnsTotalSum,
                'fuel_adjustment_type'   => $org->fuel_adjustment_type,
                'fuel_adjustment_value'  => $org->fuel_adjustment_value,
                'fuel_adjustment_amt'    => $fuelSurcharge,
                'total_fare'             => $costPool,
                'nurse_count'            => $nurseCount,
                'per_nurse'              => $perPassengerShare,
                'penny_correction'       => 0.00,
                'currency'               => 'GBP',
                'cost_threshold_gbp'     => $this->costThreshold,
                'threshold_exceeded'     => $thresholdExceeded,
                // New persisted fields
                'total_approved_miles'   => $totalApprovedMiles,
                'mileage_rate'           => $mileageRate,
                'mileage_correction'     => $mileageCorrection,
                'fuel_surcharge'         => $fuelSurcharge,
                'add_ons_array'          => $addOnsArray,
                'driver_pay'             => $driverPay,
                'cost_pool'              => $costPool,
                'org_wallet_contribution'=> $orgWalletContribution,
            ];
        }

        // ── OLD CALCULATION FALLBACK ──────────────────────────────────────
        // 1. Base fare: starts with £7.00 base fare plus distance-based increment
        $baseFare = 7.00 + round($driverDistanceKm * $this->ratePerKm, 2);

        // 2. Waiting charge: assumed as zero for Phase 1 MVP
        $waitingBlocks = 0;
        $waitingCharge = 0.00;

        // 3. Fuel adjustment (org-controlled: % of base or flat £)
        $fuelAmt = $org->computeFuelAdjustment($baseFare);

        // 4. Total
        $total = round($baseFare + $waitingCharge + $addons + $fuelAmt, 2);

        // 5. Equal split with minimum fare normalization of £7.00 GBP
        $perNurse    = round($total / $nurseCount, 2);
        if ($perNurse < 7.00) {
            $perNurse = 7.00;
        }
        $total       = round($perNurse * $nurseCount, 2);
        $distributed = round($perNurse * $nurseCount, 2);
        $correction  = 0.00;

        // 6. £70 total trip cost threshold check
        $thresholdExceeded = $this->exceedsTotalThreshold($total, $this->costThreshold);

        return [
            'driver_distance_km'     => $driverDistanceKm,
            'mileage_rate_per_km'    => $this->ratePerKm,
            'base_fare'              => $baseFare,
            'waiting_minutes'        => $waitingMinutes,
            'waiting_blocks'         => $waitingBlocks,
            'waiting_charge'         => $waitingCharge,
            'addons'                 => $addons,
            'fuel_adjustment_type'   => $org->fuel_adjustment_type,
            'fuel_adjustment_value'  => $org->fuel_adjustment_value,
            'fuel_adjustment_amt'    => $fuelAmt,
            'total_fare'             => $total,
            'nurse_count'            => $nurseCount,
            'per_nurse'              => $perNurse,
            'penny_correction'       => $correction,
            'currency'               => 'GBP',
            'cost_threshold_gbp'     => $this->costThreshold,
            'threshold_exceeded'     => $thresholdExceeded,
            // Fallback defaults
            'total_approved_miles'   => round($driverDistanceKm * 0.621371, 2),
            'mileage_rate'           => 0.4500,
            'mileage_correction'     => 0.00,
            'fuel_surcharge'         => $fuelAmt,
            'add_ons_array'          => [['type' => 'addons', 'amount' => $addons, 'applied_to' => 'both']],
            'driver_pay'             => $total,
            'cost_pool'              => $total,
            'org_wallet_contribution'=> 0.00,
        ];
    }

    /**
     * Scenarios table — calculate per-nurse cost for 1..max_nurses passengers.
     * Used for the live fare estimate preview in the UI.
     */
    public function scenarios(
        float           $driverDistanceKm,
        int             $waitingMinutes,
        int             $maxNurses,
        TmsOrganisation $org,
        float           $addons = 0.0,
    ): array {
        $result = [];
        for ($n = 1; $n <= $maxNurses; $n++) {
            $result[$n] = $this->calculate($driverDistanceKm, $waitingMinutes, $n, $org, $addons);
        }
        return $result;
    }

    /**
     * Recalculate per-nurse share when nurses change (cancel / no-show).
     */
    public function recalculateShare(float $totalFare, int $remainingNurses): float
    {
        $share = round($totalFare / max(1, $remainingNurses), 2);
        if ($this->isFareFixEnabled()) {
            return $share;
        }
        return max(7.00, $share);
    }

    /**
     * Check whether the TOTAL trip cost exceeds the configured threshold.
     * Default threshold is £150 GBP (configurable via tms.cost_threshold_gbp).
     *
     * This cap applies to the ENTIRE trip cost, not per-nurse.
     * When exceeded, the trip is tagged high_cost but NOT blocked.
     */
    public function exceedsTotalThreshold(float $totalFare, float $threshold = 150.0): bool
    {
        return $totalFare > $threshold;
    }
}
