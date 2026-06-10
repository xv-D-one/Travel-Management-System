<?php

namespace App\Jobs;

use App\Models\TmsBooking;
use App\Models\TmsFareAllocation;
use App\Models\TmsTrip;
use App\Models\TmsOrganisation;
use App\Services\AuditLogService;
use App\Services\SmsNotificationService;
use App\Services\OpenRouteService;
use App\Services\FareCalculatorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class RecalculateFareShareJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(private int $tripId, private string $reason = 'cancellation') {}

    public function handle(SmsNotificationService $sms, AuditLogService $audit): void
    {
        DB::transaction(function () use ($sms, $audit) {
            $allocation = TmsFareAllocation::where('trip_id', $this->tripId)->first();

            if (!$allocation) {
                return;
            }

            // Count remaining active nurses
            $remaining = TmsBooking::where('trip_id', $this->tripId)
                ->whereIn('status', ['pending', 'confirmed'])
                ->count();

            if ($remaining < 1) {
                return;
            }

            $trip = TmsTrip::with('driver')->findOrFail($this->tripId);
            $maps = new OpenRouteService();

            // Recalculate optimized distance for remaining route
            $optimizedDistance = $trip->calculateTotalDistanceKm($maps);

            $org = TmsOrganisation::find($trip->org_id) ?? TmsOrganisation::first();
            $fares = new FareCalculatorService();

            $totalApprovedMiles = $trip->total_approved_miles;
            if ($totalApprovedMiles <= 0.00 || $this->reason === 'cancellation') {
                $totalApprovedMiles = round($optimizedDistance * 0.621371, 2);
            }

            $fareBreakdown = $fares->calculate(
                driverDistanceKm:   $optimizedDistance,
                waitingMinutes:     $trip->waiting_minutes ?? $allocation->waiting_minutes,
                nurseCount:         $remaining,
                org:                $org,
                addons:             $allocation->addons,
                totalApprovedMiles: $totalApprovedMiles,
                mileageRate:        $trip->mileage_rate ?? 0.4500,
                addOnsArray:        $trip->add_ons ?? [],
                mileageCorrection:  $trip->mileage_correction ?? 0.00,
                fuelSurcharge:      $trip->fuel_surcharge ?? 0.00,
            );

            // Update trip record
            $trip->update([
                'driver_distance_km'   => $optimizedDistance,
                'total_approved_miles' => $fareBreakdown['total_approved_miles'],
                'mileage_rate'         => $fareBreakdown['mileage_rate'],
                'waiting_minutes'      => $fareBreakdown['waiting_minutes'],
                'add_ons'              => $fareBreakdown['add_ons_array'],
                'mileage_correction'   => $fareBreakdown['mileage_correction'],
                'fuel_surcharge'       => $fareBreakdown['fuel_surcharge'],
                'driver_pay'           => $fareBreakdown['driver_pay'],
                'cost_pool'            => $fareBreakdown['cost_pool'],
                'per_passenger_share'  => $fareBreakdown['per_nurse'],
                'org_wallet_contribution' => $fareBreakdown['org_wallet_contribution'],
            ]);

            $oldPerNurse = $allocation->per_nurse;
            $oldNurseCount = $allocation->nurse_count;

            // Update fare allocation record
            $allocation->update([
                'driver_distance_km' => $optimizedDistance,
                'base_fare'          => $fareBreakdown['base_fare'],
                'fuel_adjustment_amt'=> $fareBreakdown['fuel_adjustment_amt'],
                'total_fare'         => $fareBreakdown['total_fare'],
                'nurse_count'        => $remaining,
                'per_nurse'          => $fareBreakdown['per_nurse'],
                'org_wallet_contribution' => $fareBreakdown['org_wallet_contribution'],
                'calculated_at'      => now(),
            ]);

            // Update all active bookings on this trip
            TmsBooking::where('trip_id', $this->tripId)
                ->whereIn('status', ['pending', 'confirmed'])
                ->update([
                    'distance_km' => $optimizedDistance,
                    'fare_share'  => $fareBreakdown['per_nurse']
                ]);

            // Recalculate dynamic pickup times for updated route
            $trip->calculateDynamicPickupTimes();

            // Audit
            $audit->log('fare', $allocation->id, 'fare_recalc', [
                'old_per_nurse'   => $oldPerNurse,
                'old_nurse_count' => $oldNurseCount,
            ], [
                'new_per_nurse'   => $fareBreakdown['per_nurse'],
                'new_nurse_count' => $remaining,
                'reason'          => $this->reason,
            ], 'system');

            // SMS each remaining nurse about updated fare
            TmsBooking::where('trip_id', $this->tripId)
                ->whereIn('status', ['pending', 'confirmed'])
                ->with('nurse')
                ->get()
                ->each(function (TmsBooking $b) use ($sms, $fareBreakdown) {
                    if ($b->nurse?->phone) {
                        $sms->sendFareUpdateNotification($b, $fareBreakdown['per_nurse']);
                    }
                });
        });
    }
}
