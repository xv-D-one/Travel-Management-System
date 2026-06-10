<?php

namespace Database\Seeders;

use App\Models\TmsBooking;
use App\Models\TmsDriver;
use App\Models\TmsHospital;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsTrip;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * CrmDummySeeder — seeds realistic trip/booking data matching the CRM payload spec.
 *
 * Run: php artisan db:seed --class=CrmDummySeeder
 */
class CrmDummySeeder extends Seeder
{
    public function run(): void
    {
        $org      = TmsOrganisation::firstOrCreate(['name' => 'NSG Healthcare'], ['contact_email' => 'ops@nsghealthcare.co.uk', 'is_active' => true]);
        $hospital = TmsHospital::firstOrCreate(['name' => 'Signature Nursing Home'], [
            'address'   => '14 Elm Park Road, Finchley, London N3 1AL',
            'lat'       => 51.6021,
            'lng'       => -0.1927,
            'is_active' => true,
        ]);
        $driver = TmsDriver::where('is_active', true)->first() ?? TmsDriver::create([
            'full_name'     => 'Mohammed Rahman',
            'phone'         => '07700 900100',
            'vehicle_label' => 'Toyota Prius • NL23 XYZ',
            'car_capacity'  => 4,
            'is_active'     => true,
        ]);

        // ── Nurses ────────────────────────────────────────────────────────
        $nurses = [
            ['full_name'=>'Priya Sharma',  'role'=>'RGN',  'employee_id'=>'NSG-1001', 'home_address'=>'22 Baker St, London NW1 6XE', 'home_lat'=>51.5226, 'home_lng'=>-0.1571, 'mode_of_transport'=>'Required', 'preferred_shift'=>'Early'],
            ['full_name'=>'Claire Murphy', 'role'=>'HCA',  'employee_id'=>'NSG-1002', 'home_address'=>'45 Grove End Rd, St John\'s Wood, London NW8 9NE', 'home_lat'=>51.5320, 'home_lng'=>-0.1745, 'mode_of_transport'=>'Self Transport', 'preferred_shift'=>'Night'],
            ['full_name'=>'Amara Osei',   'role'=>'Band 5','employee_id'=>'NSG-1003', 'home_address'=>'8 Hendon Lane, London N3 1TR', 'home_lat'=>51.5996, 'home_lng'=>-0.1905, 'mode_of_transport'=>'Required', 'preferred_shift'=>'Early'],
        ];

        $nurseModels = [];
        foreach ($nurses as $nd) {
            $nurseModels[] = TmsNurse::firstOrCreate(['employee_id' => $nd['employee_id']], array_merge($nd, [
                'org_id'          => $org->id,
                'gender'          => 'Female',
                'working_type'    => 'Part Time',
                'max_hours_week'  => 32,
                'is_permanent'    => true,
                'company_assigned'=> 'NSG Healthcare',
                'booking_team'    => 'A - Team',
                'is_active'       => true,
                'covid_pass'      => true,
            ]));
        }

        // ── Trip ──────────────────────────────────────────────────────────
        $shiftDate  = Carbon::parse('2026-05-01');
        $shiftStart = $shiftDate->copy()->setTime(7, 0);
        $shiftEnd   = $shiftDate->copy()->setTime(19, 0);
        $tripStart  = $shiftDate->copy()->setTime(6, 0);
        $tripEnd    = $shiftDate->copy()->setTime(7, 25);

        $tripId = 'NSG_TRIP' . str_pad(TmsTrip::count() + 1, 4, '0', STR_PAD_LEFT);

        $trip = TmsTrip::firstOrCreate(['trip_id' => $tripId], [
            'org_id'          => $org->id,
            'driver_id'       => $driver->id,
            'direction'       => 'inbound',
            'status'          => 'completed',
            'scheduled_at'    => $shiftDate->copy()->setTime(6, 0),
            'trip_start_time' => $tripStart,
            'trip_end_time'   => $tripEnd,
            'trip_duration_minutes' => 85,
            'driver_distance_km'    => 22.4,
            'total_km'        => 22.4,
            'high_cost'       => false,
            'per_passenger_km' => [
                ['staff_id'=>null,'staff_name'=>'Priya Sharma',  'role'=>'RGN',  'pickup_point'=>'22 Baker St, London NW1 6XE','drop_point'=>'14 Elm Park Road, Finchley, London N3 1AL','shift_start'=>'07:00','shift_end'=>'19:00','km'=>8.2],
                ['staff_id'=>null,'staff_name'=>'Claire Murphy', 'role'=>'HCA',  'pickup_point'=>"45 Grove End Rd, St John's Wood, London NW8 9NE",'drop_point'=>'14 Elm Park Road, Finchley, London N3 1AL','shift_start'=>'07:00','shift_end'=>'19:00','km'=>7.6],
                ['staff_id'=>null,'staff_name'=>'Amara Osei',   'role'=>'Band 5','pickup_point'=>'8 Hendon Lane, London N3 1TR','drop_point'=>'14 Elm Park Road, Finchley, London N3 1AL','shift_start'=>'07:00','shift_end'=>'19:00','km'=>6.6],
            ],
        ]);

        // ── Bookings ───────────────────────────────────────────────────────
        $bookingData = [
            ['nurse'=>$nurseModels[0],'crm_id'=>'CRM-20210501-001','km'=>8.2,'fare'=>7.40,'pickup_lat'=>51.5226,'pickup_lng'=>-0.1571],
            ['nurse'=>$nurseModels[1],'crm_id'=>'CRM-20210501-002','km'=>7.6,'fare'=>6.85,'pickup_lat'=>51.5320,'pickup_lng'=>-0.1745],
            ['nurse'=>$nurseModels[2],'crm_id'=>'CRM-20210501-003','km'=>6.6,'fare'=>5.95,'pickup_lat'=>51.5996,'pickup_lng'=>-0.1905],
        ];

        foreach ($bookingData as $bd) {
            $ref = 'BK-' . $shiftDate->format('Ymd') . '-' . substr($bd['crm_id'], -3);
            TmsBooking::firstOrCreate(['booking_ref' => $ref], [
                'crm_booking_id'  => $bd['crm_id'],
                'trip_id'         => $trip->id,
                'org_id'          => $org->id,
                'hospital_id'     => $hospital->id,
                'nurse_id'        => $bd['nurse']->id,
                'role'            => $bd['nurse']->role,
                'shift_date'      => $shiftDate,
                'shift_start'     => $shiftStart,
                'shift_end'       => $shiftEnd,
                'status'          => 'confirmed',
                'confirmed_at'    => now(),
                'pickup_address'  => $bd['nurse']->home_address,
                'pickup_lat'      => $bd['pickup_lat'],
                'pickup_lng'      => $bd['pickup_lng'],
                'dropoff_address' => $hospital->address,
                'dropoff_lat'     => $hospital->lat,
                'dropoff_lng'     => $hospital->lng,
                'distance_km'     => $bd['km'],
                'fare_share'      => $bd['fare'],
                'direction'       => 'inbound',
            ]);
        }

        $this->command->info("CRM dummy seeder complete: Trip {$tripId}, 3 bookings, 3 nurses.");
    }
}
