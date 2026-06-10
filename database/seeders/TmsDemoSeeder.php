<?php

namespace Database\Seeders;

use App\Models\TmsCluster;
use App\Models\TmsDriver;
use App\Models\TmsNurse;
use App\Models\TmsOrganisation;
use App\Models\TmsHospital;
use App\Models\TmsTrip;
use App\Models\TmsBooking;
use App\Models\TmsFareAllocation;
use App\Models\User;
use App\Services\HospitalClusteringService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class TmsDemoSeeder extends Seeder
{
    public function run(): void
    {
        // Demo admin user
        User::updateOrCreate(
            ['email' => 'admin@nsg-tms.local'],
            [
                'name'     => 'NSG Admin',
                'password' => Hash::make('password'),
                'role'     => 'admin',
            ]
        );

        // Demo booking agent user
        User::updateOrCreate(
            ['email' => 'agent@nsg-tms.local'],
            [
                'name'     => 'NSG Agent',
                'password' => Hash::make('password'),
                'role'     => 'booking_agent',
            ]
        );

        // Demo organisation — 8% fuel adjustment
        $org = TmsOrganisation::updateOrCreate(
            ['name' => 'NSG Healthcare Trust'],
            [
                'contact_email'         => 'transport@nsg.local',
                'contact_phone'         => '+44 20 7946 0000',
                'fuel_adjustment_type'  => 'percentage',
                'fuel_adjustment_value' => 8.00,
                'is_active'             => true,
            ]
        );

        // Clean old data to prevent foreign key errors during fresh seed
        \App\Models\TmsBooking::query()->delete();
        \App\Models\TmsFareAllocation::query()->delete();
        TmsTrip::withTrashed()->forceDelete();
        TmsNurse::query()->delete();
        TmsHospital::query()->delete();
        TmsCluster::query()->delete();
        \App\Models\TmsShiftConfiguration::query()->delete();

        // 1. Seed 8 London Hospitals
        $hospitalData = [
            // Cluster 1: Central/South-East London (St Thomas' + Guy's)
            [
                'name'    => 'St Thomas\' Hospital',
                'address' => 'Westminster Bridge Rd, London SE1 7EH',
                'lat'     => 51.4988,
                'lng'     => -0.1187,
            ],
            [
                'name'    => 'Guy\'s Hospital',
                'address' => 'Great Maze Pond, London SE1 9RT',
                'lat'     => 51.5042,
                'lng'     => -0.0864,
            ],
            // Cluster 2: North London (Royal Free + Whittington)
            [
                'name'    => 'Royal Free Hospital',
                'address' => 'Pond St, London NW3 2QG',
                'lat'     => 51.5540,
                'lng'     => -0.1652,
            ],
            [
                'name'    => 'Whittington Hospital',
                'address' => 'Magdala Ave, London N19 5NF',
                'lat'     => 51.5670,
                'lng'     => -0.1388,
            ],
            // Cluster 3: West London (Chelsea & Westminster + Royal Brompton)
            [
                'name'    => 'Chelsea & Westminster Hospital',
                'address' => '369 Fulham Rd, London SW10 9NH',
                'lat'     => 51.4842,
                'lng'     => -0.1818,
            ],
            [
                'name'    => 'Royal Brompton Hospital',
                'address' => 'Sydney St, London SW3 6NP',
                'lat'     => 51.4883,
                'lng'     => -0.1698,
            ],
            // Cluster 4: South London (King's College + Maudsley)
            [
                'name'    => 'King\'s College Hospital',
                'address' => 'Denmark Hill, London SE5 9RS',
                'lat'     => 51.4679,
                'lng'     => -0.0919,
            ],
            [
                'name'    => 'Maudsley Hospital',
                'address' => 'Denmark Hill, London SE5 8AZ',
                'lat'     => 51.4687,
                'lng'     => -0.0934,
            ],
            // Cluster 5: Yeovil (Yeovil District + Summerlands)
            [
                'name'    => 'Yeovil District Hospital',
                'address' => 'Higher Kingston, Yeovil BA21 4AT',
                'lat'     => 50.9493,
                'lng'     => -2.6322,
            ],
            [
                'name'    => 'Summerlands Hospital',
                'address' => 'Preston Road, Yeovil BA20 2BX',
                'lat'     => 50.9419,
                'lng'     => -2.6560,
            ],
            // Cluster 6: Poole (Poole Hospital + Alderney Hospital)
            [
                'name'    => 'Poole Hospital',
                'address' => 'Longfleet Road, Poole BH15 2JB',
                'lat'     => 50.7229,
                'lng'     => -1.9723,
            ],
            [
                'name'    => 'Alderney Hospital',
                'address' => 'Ringwood Road, Poole BH12 4NB',
                'lat'     => 50.7490,
                'lng'     => -1.9362,
            ],
            // Cluster 7: Salisbury (Salisbury District Hospital)
            [
                'name'    => 'Salisbury District Hospital',
                'address' => 'Odstock Road, Salisbury SP2 8BJ',
                'lat'     => 51.0456,
                'lng'     => -1.7925,
            ],
            // Cluster 8: Bournemouth (Royal Bournemouth + Christchurch Hospital)
            [
                'name'    => 'Royal Bournemouth Hospital',
                'address' => 'Castle Lane East, Bournemouth BH7 7DW',
                'lat'     => 50.7410,
                'lng'     => -1.7950,
            ],
            [
                'name'    => 'Christchurch Hospital',
                'address' => 'Fairmile Road, Christchurch BH23 2JX',
                'lat'     => 50.7441,
                'lng'     => -1.7820,
            ],
        ];

        $hospitals = [];
        foreach ($hospitalData as $h) {
            $hospitals[] = TmsHospital::create($h + ['is_active' => true]);
        }

        // 2. Run the dynamic locality clustering service to group hospitals into tms_clusters
        $clusteringService = new HospitalClusteringService();
        $clusteringService->syncHospitalsToClusters();

        // Reload hospitals to get their newly assigned cluster IDs
        $hospitals = TmsHospital::all();

        // 3. Demo drivers — multi-branch profiles with home addresses as trip starting points
        $driverData = [
            // ── Yeovil Branch ─────────────────────────────────────────────────────
            [
                'full_name'      => 'Abhiram GIREESAN',
                'phone'          => '07897734414',
                'email'          => 'abhi.girees@gmail.com',
                'branch'         => 'Yeovil',
                'car_make'       => 'Toyota',
                'car_model'      => 'Prius',
                'car_reg'        => 'LK21 ABC',
                'car_capacity'   => 4,
                'licence_number' => 'OKAFJ701010JO',
                'base_address'   => '14 Chilton Grove, Yeovil BA20 1QB',
                'base_lat'       => 50.9424,
                'base_lng'       => -2.6283,
            ],
            [
                'full_name'      => 'Abhishek SUNDHARAN',
                'phone'          => '07776715929',
                'email'          => 'abhishek.s@nsg.local',
                'branch'         => 'Yeovil',
                'car_make'       => 'Ford',
                'car_model'      => 'Galaxy',
                'car_reg'        => 'BT19 XYZ',
                'car_capacity'   => 7,
                'licence_number' => 'SHARMP801010PS',
                'base_address'   => '8 Roping Road, Yeovil BA22 8RT',
                'base_lat'       => 50.9499,
                'base_lng'       => -2.6014,
            ],
            [
                'full_name'      => 'Aby Varghese SHAJU',
                'phone'          => '07880342408',
                'email'          => 'abyshaju89@gmail.com',
                'branch'         => 'Yeovil',
                'car_make'       => 'Mercedes',
                'car_model'      => 'Vito',
                'car_reg'        => 'SL23 DEF',
                'car_capacity'   => 8,
                'licence_number' => 'DIALLM901010MD',
                'base_address'   => '22 Preston Road, Yeovil BA20 2EN',
                'base_lat'       => 50.9346,
                'base_lng'       => -2.6421,
            ],
            // ── Poole Branch ──────────────────────────────────────────────────────
            [
                'full_name'      => 'Robert CHAMBERS',
                'phone'          => '07912 345678',
                'email'          => 'r.chambers@nsg.local',
                'branch'         => 'Poole',
                'car_make'       => 'Vauxhall',
                'car_model'      => 'Vivaro',
                'car_reg'        => 'PL20 GHJ',
                'car_capacity'   => 8,
                'licence_number' => 'CHAMBR801122RC',
                'base_address'   => '5 Harbour View Road, Poole BH15 4EQ',
                'base_lat'       => 50.7172,
                'base_lng'       => -1.9839,
            ],
            [
                'full_name'      => 'Janet OWUSU',
                'phone'          => '07700 900123',
                'email'          => 'j.owusu@nsg.local',
                'branch'         => 'Poole',
                'car_make'       => 'Renault',
                'car_model'      => 'Trafic',
                'car_reg'        => 'PL21 KMN',
                'car_capacity'   => 6,
                'licence_number' => 'OWUSUJ791115JO',
                'base_address'   => '17 High Street, Poole BH15 1AB',
                'base_lat'       => 50.7156,
                'base_lng'       => -1.9869,
            ],
            [
                'full_name'      => 'Marcus OSEI',
                'phone'          => '07800 654321',
                'email'          => 'm.osei@nsg.local',
                'branch'         => 'Poole',
                'car_make'       => 'Toyota',
                'car_model'      => 'Proace',
                'car_reg'        => 'PL22 VBN',
                'car_capacity'   => 5,
                'licence_number' => 'OSEIMK851203MO',
                'base_address'   => '3 Sandbanks Road, Poole BH14 8BX',
                'base_lat'       => 50.7107,
                'base_lng'       => -1.9571,
            ],
            // ── Salisbury Branch ──────────────────────────────────────────────────
            [
                'full_name'      => 'Thomas HEALY',
                'phone'          => '07831 987654',
                'email'          => 't.healy@nsg.local',
                'branch'         => 'Salisbury',
                'car_make'       => 'Ford',
                'car_model'      => 'Transit',
                'car_reg'        => 'SA20 RTU',
                'car_capacity'   => 8,
                'licence_number' => 'HEALYT780908TH',
                'base_address'   => '6 Castle Street, Salisbury SP1 3TP',
                'base_lat'       => 51.0683,
                'base_lng'       => -1.7944,
            ],
            [
                'full_name'      => 'Patricia NKRUMAH',
                'phone'          => '07788 112233',
                'email'          => 'p.nkrumah@nsg.local',
                'branch'         => 'Salisbury',
                'car_make'       => 'Peugeot',
                'car_model'      => 'Traveller',
                'car_reg'        => 'SA21 JKL',
                'car_capacity'   => 7,
                'licence_number' => 'NKRUMP891024PN',
                'base_address'   => '11 Fisherton Street, Salisbury SP2 7QY',
                'base_lat'       => 51.0681,
                'base_lng'       => -1.8011,
            ],
            // ── Bournemouth Branch ────────────────────────────────────────────────
            [
                'full_name'      => 'Daniel FERREIRA',
                'phone'          => '07999 876543',
                'email'          => 'd.ferreira@nsg.local',
                'branch'         => 'Bournemouth',
                'car_make'       => 'Volkswagen',
                'car_model'      => 'Transporter',
                'car_reg'        => 'BM22 QRS',
                'car_capacity'   => 8,
                'licence_number' => 'FERREIRAD831117DF',
                'base_address'   => '42 Old Christchurch Road, Bournemouth BH1 1LR',
                'base_lat'       => 50.7210,
                'base_lng'       => -1.8795,
            ],
            [
                'full_name'      => 'Adul PACKAL',
                'phone'          => '07491735777',
                'email'          => 'adulpackal@gmail.com',
                'branch'         => 'Bournemouth',
                'car_make'       => 'Hyundai',
                'car_model'      => 'Ioniq 5',
                'car_reg'        => 'YR22 GHI',
                'car_capacity'   => 4,
                'licence_number' => 'KOWALL701010LK',
                'base_address'   => '15 Wimborne Road, Bournemouth BH3 7AB',
                'base_lat'       => 50.7350,
                'base_lng'       => -1.8620,
            ],
            [
                'full_name'      => 'Grace MENSAH',
                'phone'          => '07662 334455',
                'email'          => 'g.mensah@nsg.local',
                'branch'         => 'Bournemouth',
                'car_make'       => 'Citroen',
                'car_model'      => 'Berlingo',
                'car_reg'        => 'BM23 HJK',
                'car_capacity'   => 5,
                'licence_number' => 'MENSAHG921206GM',
                'base_address'   => '99 Seamoor Road, Bournemouth BH4 9AE',
                'base_lat'       => 50.7283,
                'base_lng'       => -1.9026,
            ],
            // ── London Central (Floating) ─────────────────────────────────────────
            [
                'full_name'      => 'Emmanuel ASAMOAH',
                'phone'          => '07543 223344',
                'email'          => 'e.asamoah@nsg.local',
                'branch'         => 'London Central',
                'car_make'       => 'Mercedes',
                'car_model'      => 'Sprinter',
                'car_reg'        => 'LN23 PLQ',
                'car_capacity'   => 9,
                'licence_number' => 'ASAMOHE881030EA',
                'base_address'   => '5 Station Road, Balham, London SW12 9AS',
                'base_lat'       => 51.4436,
                'base_lng'       => -0.1525,
            ],
            // Salisbury Branch Extra
            [
                'full_name'      => 'David BLAIR',
                'phone'          => '07700 900044',
                'email'          => 'd.blair@nsg.local',
                'branch'         => 'Salisbury',
                'car_make'       => 'Volkswagen',
                'car_model'      => 'Golf',
                'car_reg'        => 'SA21 EFG',
                'car_capacity'   => 4,
                'licence_number' => 'BLAIRD850110DB',
                'base_address'   => '12 Fisherton Street, Salisbury SP2 7RG',
                'base_lat'       => 51.0690,
                'base_lng'       => -1.8020,
            ],
            // Bournemouth Branch Extra
            [
                'full_name'      => 'Elena ROSTOVA',
                'phone'          => '07700 900055',
                'email'          => 'e.rostova@nsg.local',
                'branch'         => 'Bournemouth',
                'car_make'       => 'Tesla',
                'car_model'      => 'Model 3',
                'car_reg'        => 'BM21 TSL',
                'car_capacity'   => 4,
                'licence_number' => 'ROSTOVE900215ER',
                'base_address'   => '50 Christchurch Road, Bournemouth BH1 3PE',
                'base_lat'       => 50.7235,
                'base_lng'       => -1.8610,
            ],
            // Yeovil Branch Extra
            [
                'full_name'      => 'Fiona GALLAGHER',
                'phone'          => '07700 900066',
                'email'          => 'f.gallagher@nsg.local',
                'branch'         => 'Yeovil',
                'car_make'       => 'Nissan',
                'car_model'      => 'Leaf',
                'car_reg'        => 'YV21 NSF',
                'car_capacity'   => 5,
                'licence_number' => 'GALLAGF880520FG',
                'base_address'   => '24 Preston Road, Yeovil BA20 2EF',
                'base_lat'       => 50.9350,
                'base_lng'       => -2.6430,
            ],
        ];

        foreach ($driverData as $d) {
            TmsDriver::updateOrCreate(
                ['licence_number' => $d['licence_number']],
                array_merge($d, ['org_id' => $org->id, 'is_active' => true])
            );
        }

        // 4. Demo nurses linked to their primary hospitals (inheriting the cluster)
        $nurseData = [
            [
                'full_name' => 'Flordeline LAMBIQUIT',  
                'employee_id' => 'NSE001', 
                'phone' => '07776715929', 
                'home_address' => '14 Baker Street, London NW1 5RT',     
                'home_lat' => 51.5226, 
                'home_lng' => -0.1571, 
                'hosp_idx' => 0,
                'home_branch' => 'Yeovil',
                'zone' => 'Yeovil - Center',
                'band' => 'NHA',
                'tier' => 'Tier 3',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Night',
                'booking_team' => 'A - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => 'No prior Experience in Health care. Need 2 Shadow shift',
                'onboarding_steps' => 'Completed documents review, assigned Yeovil shift.',
                'gender' => 'Female',
                'whatsapp_number' => '07776715929',
                'working_type' => 'Part Time',
                'max_hours_week' => 30,
                'is_permanent' => false,
                'ni_number' => 'TK939315D',
                'first_vaccine_dose' => '2021-06-04',
                'second_vaccine_dose' => '2021-08-31',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'abhi04hari',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Antonio Jose PEREIRA MENDONCA',  
                'employee_id' => 'NSE002', 
                'phone' => '+44 7700 910002', 
                'home_address' => '7 Oxford Street, London W1D 2DU',      
                'home_lat' => 51.5154, 
                'home_lng' => -0.1426, 
                'hosp_idx' => 1,
                'home_branch' => 'Yeovil',
                'zone' => 'Yeovil - Center',
                'band' => 'NHA',
                'tier' => 'Tier 3',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Day',
                'booking_team' => 'A - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => 'Permanent staff member.',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910002',
                'working_type' => 'Full Time',
                'max_hours_week' => 40,
                'is_permanent' => true,
                'ni_number' => 'AB123456C',
                'first_vaccine_dose' => '2021-05-10',
                'second_vaccine_dose' => '2021-07-15',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'antonio02',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Sebastian JOSEPH //',  
                'employee_id' => 'NSE003', 
                'phone' => '+44 7700 910003', 
                'home_address' => '22 Holloway Road, London N7 8JH',      
                'home_lat' => 51.5529, 
                'home_lng' => -0.1131, 
                'hosp_idx' => 2,
                'home_branch' => 'Yeovil',
                'zone' => 'Yeovil - Center',
                'band' => 'NHA',
                'tier' => 'Tier 3',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Both',
                'booking_team' => 'A - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => 'Available for weekend shifts.',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910003',
                'working_type' => 'Part Time',
                'max_hours_week' => 24,
                'is_permanent' => true,
                'ni_number' => 'XY987654Z',
                'first_vaccine_dose' => '2021-04-20',
                'second_vaccine_dose' => '2021-06-18',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'sebastian03',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'David Singh',  
                'employee_id' => 'NSE004', 
                'phone' => '+44 7700 910004', 
                'home_address' => '5 Highbury Grove, London N5 1TH',      
                'home_lat' => 51.5521, 
                'home_lng' => -0.0989, 
                'hosp_idx' => 3,
                'home_branch' => 'Poole',
                'zone' => 'Poole - Center',
                'band' => 'NHA',
                'tier' => 'Tier 2',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Day',
                'booking_team' => 'B - Team',
                'mode_of_transport' => 'Required',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910004',
                'working_type' => 'Full Time',
                'max_hours_week' => 37,
                'is_permanent' => false,
                'ni_number' => 'CD654321B',
                'first_vaccine_dose' => '2021-03-12',
                'second_vaccine_dose' => '2021-05-20',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => false,
                'username' => 'david04',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Mary Smith',
                'employee_id' => 'NSE005',
                'phone' => '+44 7700 910005',
                'home_address' => '50 Euston Road, London NW1 2DB',
                'home_lat' => 51.5299,
                'home_lng' => -0.1276,
                'hosp_idx' => 4,
                'home_branch' => 'Yeovil',
                'zone' => 'Yeovil - Center',
                'band' => 'NHA',
                'tier' => 'Tier 1',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Day',
                'booking_team' => 'A - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => 'Experienced nurse.',
                'onboarding_steps' => '',
                'gender' => 'Female',
                'whatsapp_number' => '07700910005',
                'working_type' => 'Full Time',
                'max_hours_week' => 37,
                'is_permanent' => true,
                'ni_number' => 'EF123456D',
                'first_vaccine_dose' => '2021-02-10',
                'second_vaccine_dose' => '2021-04-15',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'mary05',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'John Doe',
                'employee_id' => 'NSE006',
                'phone' => '+44 7700 910006',
                'home_address' => '100 Piccadilly, London W1J 7NH',
                'home_lat' => 51.5072,
                'home_lng' => -0.1425,
                'hosp_idx' => 5,
                'home_branch' => 'Poole',
                'zone' => 'Poole - Center',
                'band' => 'NHA',
                'tier' => 'Tier 2',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Night',
                'booking_team' => 'B - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910006',
                'working_type' => 'Part Time',
                'max_hours_week' => 20,
                'is_permanent' => false,
                'ni_number' => 'GH654321A',
                'first_vaccine_dose' => '2021-01-20',
                'second_vaccine_dose' => '2021-03-15',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'john06',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Sarah Connor',
                'employee_id' => 'NSE007',
                'phone' => '+44 7700 910007',
                'home_address' => '12 Richmond Road, London TW9 2QA',
                'home_lat' => 51.4632,
                'home_lng' => -0.3012,
                'hosp_idx' => 6,
                'home_branch' => 'Yeovil',
                'zone' => 'Yeovil - Center',
                'band' => 'NHA',
                'tier' => 'Tier 3',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Day',
                'booking_team' => 'A - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Female',
                'whatsapp_number' => '07700910007',
                'working_type' => 'Full Time',
                'max_hours_week' => 37,
                'is_permanent' => true,
                'ni_number' => 'IJ123456B',
                'first_vaccine_dose' => '2021-03-25',
                'second_vaccine_dose' => '2021-05-30',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'sarah07',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Michael Scott',
                'employee_id' => 'NSE008',
                'phone' => '+44 7700 910008',
                'home_address' => '25 Kensington High St, London W8 5NP',
                'home_lat' => 51.5012,
                'home_lng' => -0.1921,
                'hosp_idx' => 7,
                'home_branch' => 'Poole',
                'zone' => 'Poole - Center',
                'band' => 'NHA',
                'tier' => 'Tier 3',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Night',
                'booking_team' => 'B - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910008',
                'working_type' => 'Part Time',
                'max_hours_week' => 15,
                'is_permanent' => false,
                'ni_number' => 'KL987654C',
                'first_vaccine_dose' => '2021-04-10',
                'second_vaccine_dose' => '2021-06-15',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'michael08',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Amara OKAFOR',
                'employee_id' => 'NSE009',
                'phone' => '+44 7700 910009',
                'home_address' => '5 Chilton Grove, Yeovil BA20 1PP',
                'home_lat' => 50.9430,
                'home_lng' => -2.6290,
                'hosp_idx' => 8,
                'home_branch' => 'Yeovil',
                'zone' => 'Yeovil - Center',
                'band' => 'NHA',
                'tier' => 'Tier 2',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Day',
                'booking_team' => 'A - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Female',
                'whatsapp_number' => '07700910009',
                'working_type' => 'Full Time',
                'max_hours_week' => 37,
                'is_permanent' => true,
                'ni_number' => 'MN123456A',
                'first_vaccine_dose' => '2021-03-10',
                'second_vaccine_dose' => '2021-05-15',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'amara09',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Binh NGUYEN',
                'employee_id' => 'NSE010',
                'phone' => '+44 7700 910010',
                'home_address' => '9 Preston Road, Yeovil BA20 2EN',
                'home_lat' => 50.9348,
                'home_lng' => -2.6415,
                'hosp_idx' => 9,
                'home_branch' => 'Yeovil',
                'zone' => 'Yeovil - Center',
                'band' => 'NHA',
                'tier' => 'Tier 3',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Night',
                'booking_team' => 'A - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910010',
                'working_type' => 'Part Time',
                'max_hours_week' => 20,
                'is_permanent' => false,
                'ni_number' => 'OP123456B',
                'first_vaccine_dose' => '2021-04-12',
                'second_vaccine_dose' => '2021-06-20',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'binh10',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Chidi ANAGONYE',
                'employee_id' => 'NSE011',
                'phone' => '+44 7700 910011',
                'home_address' => '12 Harbour View Road, Poole BH15 4EQ',
                'home_lat' => 50.7175,
                'home_lng' => -1.9830,
                'hosp_idx' => 10,
                'home_branch' => 'Poole',
                'zone' => 'Poole - Center',
                'band' => 'NHA',
                'tier' => 'Tier 2',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Day',
                'booking_team' => 'B - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910011',
                'working_type' => 'Full Time',
                'max_hours_week' => 40,
                'is_permanent' => true,
                'ni_number' => 'QR123456C',
                'first_vaccine_dose' => '2021-02-15',
                'second_vaccine_dose' => '2021-04-20',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'chidi11',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Daniel KOWALSKI',
                'employee_id' => 'NSE012',
                'phone' => '+44 7700 910012',
                'home_address' => '20 High Street, Poole BH15 1BP',
                'home_lat' => 50.7160,
                'home_lng' => -1.9860,
                'hosp_idx' => 11,
                'home_branch' => 'Poole',
                'zone' => 'Poole - Center',
                'band' => 'NHA',
                'tier' => 'Tier 3',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Night',
                'booking_team' => 'B - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910012',
                'working_type' => 'Part Time',
                'max_hours_week' => 24,
                'is_permanent' => false,
                'ni_number' => 'ST123456D',
                'first_vaccine_dose' => '2021-05-18',
                'second_vaccine_dose' => '2021-07-25',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'daniel12',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Emily BRONTE',
                'employee_id' => 'NSE013',
                'phone' => '+44 7700 910013',
                'home_address' => '8 Castle Street, Salisbury SP1 3TP',
                'home_lat' => 51.0685,
                'home_lng' => -1.7940,
                'hosp_idx' => 12,
                'home_branch' => 'Salisbury',
                'zone' => 'Salisbury - Center',
                'band' => 'NHA',
                'tier' => 'Tier 2',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Day',
                'booking_team' => 'B - Team',
                'mode_of_transport' => 'Required',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Female',
                'whatsapp_number' => '07700910013',
                'working_type' => 'Full Time',
                'max_hours_week' => 37,
                'is_permanent' => true,
                'ni_number' => 'UV123456E',
                'first_vaccine_dose' => '2021-01-10',
                'second_vaccine_dose' => '2021-03-15',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'emily13',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'Fatimah AL-SAYED',
                'employee_id' => 'NSE014',
                'phone' => '+44 7700 910014',
                'home_address' => '44 Old Christchurch Road, Bournemouth BH1 1LR',
                'home_lat' => 50.7215,
                'home_lng' => -1.8790,
                'hosp_idx' => 13,
                'home_branch' => 'Bournemouth',
                'zone' => 'Bournemouth - Center',
                'band' => 'NHA',
                'tier' => 'Tier 2',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Day',
                'booking_team' => 'A - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Female',
                'whatsapp_number' => '07700910014',
                'working_type' => 'Full Time',
                'max_hours_week' => 37,
                'is_permanent' => true,
                'ni_number' => 'WX123456F',
                'first_vaccine_dose' => '2021-03-20',
                'second_vaccine_dose' => '2021-05-28',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'fatimah14',
                'password_masked' => '••••••••'
            ],
            [
                'full_name' => 'George GOMEZ',
                'employee_id' => 'NSE015',
                'phone' => '+44 7700 910015',
                'home_address' => '100 Seamoor Road, Bournemouth BH4 9AE',
                'home_lat' => 50.7285,
                'home_lng' => -1.9020,
                'hosp_idx' => 14,
                'home_branch' => 'Bournemouth',
                'zone' => 'Bournemouth - Center',
                'band' => 'NHA',
                'tier' => 'Tier 3',
                'payment_mode' => 'Payee',
                'preferred_shift' => 'Both',
                'booking_team' => 'B - Team',
                'mode_of_transport' => 'Self Transport',
                'quick_notes' => '',
                'onboarding_steps' => '',
                'gender' => 'Male',
                'whatsapp_number' => '07700910015',
                'working_type' => 'Part Time',
                'max_hours_week' => 16,
                'is_permanent' => false,
                'ni_number' => 'YZ123456G',
                'first_vaccine_dose' => '2021-04-05',
                'second_vaccine_dose' => '2021-06-10',
                'company_assigned' => 'Wonder Staff',
                'home_type' => 'HC Staff',
                'covid_pass' => true,
                'username' => 'george15',
                'password_masked' => '••••••••'
            ]
        ];

        foreach ($nurseData as $n) {
            $hospital = $hospitals[$n['hosp_idx']] ?? null;
            unset($n['hosp_idx']);
            TmsNurse::create(array_merge($n, [
                'org_id'      => $org->id,
                'hospital_id' => $hospital?->id,
                'cluster_id'  => $hospital?->cluster_id,
                'is_active'   => true,
            ]));
        }

        // Seed shift configurations
        \App\Models\TmsShiftConfiguration::create([
            'shift_name'   => 'Early',
            'start_time'   => '09:00',
            'end_time'     => '14:00',
            'unit_break'   => '00:00',
            'staff_break'  => '00:00',
            'units_hours'  => 5,
            'staffs_hours' => 5,
        ]);
        \App\Models\TmsShiftConfiguration::create([
            'shift_name'   => 'Late',
            'start_time'   => '14:00',
            'end_time'     => '20:00',
            'unit_break'   => '00:00',
            'staff_break'  => '00:00',
            'units_hours'  => 6,
            'staffs_hours' => 6,
        ]);
        \App\Models\TmsShiftConfiguration::create([
            'shift_name'   => 'Longday',
            'start_time'   => '08:00',
            'end_time'     => '20:00',
            'unit_break'   => '00:00',
            'staff_break'  => '00:00',
            'units_hours'  => 12,
            'staffs_hours' => 12,
        ]);
        \App\Models\TmsShiftConfiguration::create([
            'shift_name'   => 'Night',
            'start_time'   => '20:00',
            'end_time'     => '08:00',
            'unit_break'   => '00:00',
            'staff_break'  => '00:00',
            'units_hours'  => 12,
            'staffs_hours' => 12,
        ]);
        \App\Models\TmsShiftConfiguration::create([
            'shift_name'   => 'Half Night',
            'start_time'   => '22:00',
            'end_time'     => '12:00',
            'unit_break'   => '01:00',
            'staff_break'  => '01:00',
            'units_hours'  => 0,
            'staffs_hours' => 0,
        ]);
        \App\Models\TmsShiftConfiguration::create([
            'shift_name'   => 'SLP Night',
            'start_time'   => '',
            'end_time'     => '',
            'unit_break'   => '',
            'staff_break'  => '',
            'units_hours'  => 0,
            'staffs_hours' => 0,
        ]);
        \App\Models\TmsShiftConfiguration::create([
            'shift_name'   => 'HC Shift',
            'start_time'   => '',
            'end_time'     => '',
            'unit_break'   => '',
            'staff_break'  => '',
            'units_hours'  => 0,
            'staffs_hours' => 0,
        ]);
        \App\Models\TmsShiftConfiguration::create([
            'shift_name'   => 'Live-in',
            'start_time'   => '',
            'end_time'     => '',
            'unit_break'   => '',
            'staff_break'  => '',
            'units_hours'  => 0,
            'staffs_hours' => 0,
        ]);

        // Seed a demo Pending Trip with 2 bookings and different pickup times
        $driver1 = TmsDriver::first();
        $cluster1 = TmsCluster::first();
        $nurse1 = TmsNurse::first();
        $nurse2 = TmsNurse::skip(1)->first();
        $agentUser = User::where('role', 'booking_agent')->first() ?? User::first();

        $trip1 = TmsTrip::create([
            'trip_id' => 'NSG_TRIP_0001',
            'org_id' => $org->id,
            'booking_agent_id' => $agentUser->id,
            'cluster_id' => $cluster1->id,
            'driver_id' => $driver1->id,
            'direction' => 'inbound',
            'status' => 'pending',
            'pickup_zone_address' => 'Euston Station, London NW1 2HS',
            'pickup_zone_lat' => 51.5281,
            'pickup_zone_lng' => -0.1336,
            'dropoff_zone_address' => 'St Thomas\' Hospital, London SE1 7EH',
            'dropoff_zone_lat' => 51.4988,
            'dropoff_zone_lng' => -0.1187,
            'driver_distance_km' => 8.5,
            'scheduled_at' => now()->addHours(2),
            'total_approved_miles' => 5.28,
            'mileage_rate' => 0.4500,
            'waiting_minutes' => 0,
            'add_ons' => [],
            'mileage_correction' => 0.00,
            'fuel_surcharge' => 0.00,
            'driver_pay' => 7.00,
            'cost_pool' => 7.00,
            'per_passenger_share' => 3.50,
            'org_wallet_contribution' => 0.00,
        ]);

        TmsBooking::create([
            'booking_ref' => 'BK-0000001',
            'trip_id' => $trip1->id,
            'org_id' => $org->id,
            'booking_agent_id' => $agentUser->id,
            'nurse_id' => $nurse1->id,
            'hospital_id' => $nurse1->hospital_id,
            'pickup_address' => $nurse1->home_address,
            'pickup_lat' => $nurse1->home_lat,
            'pickup_lng' => $nurse1->home_lng,
            'dropoff_address' => $nurse1->hospital?->address ?? 'St Thomas\' Hospital',
            'dropoff_lat' => $nurse1->hospital?->lat,
            'dropoff_lng' => $nurse1->hospital?->lng,
            'distance_km' => 8.5,
            'waiting_minutes' => 0,
            'fare_share' => 3.50,
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'role' => $nurse1->role ?? 'Nurse',
            'shift_date' => now()->toDateString(),
            'shift_start' => now()->addHours(3),
            'shift_end' => now()->addHours(11),
            'pickup_time' => now()->addHours(2),
        ]);

        TmsBooking::create([
            'booking_ref' => 'BK-0000002',
            'trip_id' => $trip1->id,
            'org_id' => $org->id,
            'booking_agent_id' => $agentUser->id,
            'nurse_id' => $nurse2->id,
            'hospital_id' => $nurse2->hospital_id,
            'pickup_address' => $nurse2->home_address,
            'pickup_lat' => $nurse2->home_lat,
            'pickup_lng' => $nurse2->home_lng,
            'dropoff_address' => $nurse2->hospital?->address ?? 'St Thomas\' Hospital',
            'dropoff_lat' => $nurse2->hospital?->lat,
            'dropoff_lng' => $nurse2->hospital?->lng,
            'distance_km' => 8.5,
            'waiting_minutes' => 0,
            'fare_share' => 3.50,
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'role' => $nurse2->role ?? 'Nurse',
            'shift_date' => now()->toDateString(),
            'shift_start' => now()->addHours(3),
            'shift_end' => now()->addHours(11),
            'pickup_time' => now()->addHours(2)->addMinutes(15),
        ]);

        TmsFareAllocation::create([
            'trip_id' => $trip1->id,
            'driver_distance_km' => 8.5,
            'mileage_rate_per_km' => 0.28,
            'base_fare' => 7.00,
            'waiting_minutes' => 0,
            'waiting_charge' => 0.00,
            'addons' => 0.00,
            'fuel_adjustment_type' => 'percentage',
            'fuel_adjustment_value' => 8.00,
            'fuel_adjustment_amt' => 0.00,
            'total_fare' => 7.00,
            'nurse_count' => 2,
            'per_nurse' => 3.50,
            'org_wallet_contribution' => 0.00,
            'calculated_at' => now(),
        ]);

        // Seed a demo Completed Trip with 2 bookings, different pickup times, and fare exceeding £10.00 (Org wallet contribution)
        $nurse3 = TmsNurse::skip(2)->first();
        $nurse4 = TmsNurse::skip(3)->first();

        // Ensure they have hospital and cluster assigned
        if ($nurse3) {
            $nurse3->update([
                'hospital_id' => $hospitals[0]->id,
                'cluster_id'  => $cluster1->id,
            ]);
        }
        if ($nurse4) {
            $nurse4->update([
                'hospital_id' => $hospitals[0]->id,
                'cluster_id'  => $cluster1->id,
            ]);
        }

        $trip2 = TmsTrip::create([
            'trip_id' => 'NSG_TRIP_0002',
            'org_id' => $org->id,
            'booking_agent_id' => $agentUser->id,
            'cluster_id' => $cluster1->id,
            'driver_id' => $driver1->id,
            'direction' => 'inbound',
            'status' => 'completed',
            'pickup_zone_address' => 'Paddington Station, London W2 1HB',
            'pickup_zone_lat' => 51.5175,
            'pickup_zone_lng' => -0.1772,
            'dropoff_zone_address' => 'St Thomas\' Hospital, London SE1 7EH',
            'dropoff_zone_lat' => 51.4988,
            'dropoff_zone_lng' => -0.1187,
            'driver_distance_km' => 30.0,
            'scheduled_at' => now()->subHours(4),
            'trip_start_time' => now()->subHours(4)->subMinutes(30),
            'trip_end_time' => now()->subHours(2),
            'trip_duration_minutes' => 150,
            'total_approved_miles' => 18.64,
            'mileage_rate' => 0.4500,
            'waiting_minutes' => 45,
            'add_ons' => [],
            'mileage_correction' => 0.00,
            'fuel_surcharge' => 0.00,
            'driver_pay' => 15.89,
            'cost_pool' => 15.89,
            'per_passenger_share' => 5.00,
            'org_wallet_contribution' => 5.89,
        ]);

        TmsBooking::create([
            'booking_ref' => 'BK-0000003',
            'trip_id' => $trip2->id,
            'org_id' => $org->id,
            'booking_agent_id' => $agentUser->id,
            'nurse_id' => $nurse3->id,
            'hospital_id' => $nurse3->hospital_id,
            'pickup_address' => $nurse3->home_address,
            'pickup_lat' => $nurse3->home_lat,
            'pickup_lng' => $nurse3->home_lng,
            'dropoff_address' => $nurse3->hospital?->address ?? 'St Thomas\' Hospital',
            'dropoff_lat' => $nurse3->hospital?->lat,
            'dropoff_lng' => $nurse3->hospital?->lng,
            'distance_km' => 30.0,
            'waiting_minutes' => 45,
            'fare_share' => 5.00,
            'status' => 'confirmed',
            'confirmed_at' => now()->subHours(5),
            'role' => $nurse3->role ?? 'Nurse',
            'shift_date' => now()->toDateString(),
            'shift_start' => now()->subHours(3),
            'shift_end' => now()->addHours(5),
            'pickup_time' => now()->subHours(4),
        ]);

        TmsBooking::create([
            'booking_ref' => 'BK-0000004',
            'trip_id' => $trip2->id,
            'org_id' => $org->id,
            'booking_agent_id' => $agentUser->id,
            'nurse_id' => $nurse4->id,
            'hospital_id' => $nurse4->hospital_id,
            'pickup_address' => $nurse4->home_address,
            'pickup_lat' => $nurse4->home_lat,
            'pickup_lng' => $nurse4->home_lng,
            'dropoff_address' => $nurse4->hospital?->address ?? 'St Thomas\' Hospital',
            'dropoff_lat' => $nurse4->hospital?->lat,
            'dropoff_lng' => $nurse4->hospital?->lng,
            'distance_km' => 30.0,
            'waiting_minutes' => 45,
            'fare_share' => 5.00,
            'status' => 'confirmed',
            'confirmed_at' => now()->subHours(5),
            'role' => $nurse4->role ?? 'Nurse',
            'shift_date' => now()->toDateString(),
            'shift_start' => now()->subHours(3),
            'shift_end' => now()->addHours(5),
            'pickup_time' => now()->subHours(4)->addMinutes(15),
        ]);

        TmsFareAllocation::create([
            'trip_id' => $trip2->id,
            'driver_distance_km' => 30.0,
            'mileage_rate_per_km' => 0.28,
            'base_fare' => 8.39,
            'waiting_minutes' => 45,
            'waiting_charge' => 7.50,
            'addons' => 0.00,
            'fuel_adjustment_type' => 'percentage',
            'fuel_adjustment_value' => 8.00,
            'fuel_adjustment_amt' => 0.00,
            'total_fare' => 15.89,
            'nurse_count' => 2,
            'per_nurse' => 5.00,
            'org_wallet_contribution' => 5.89,
            'calculated_at' => now(),
        ]);

        // Historical trips for dashboard chart data
        $this->seedHistoricalTrips($org, $agentUser, $driver1, $cluster1, $nurse1, $nurse2, $nurse3);
    }

    private function seedHistoricalTrips($org, $agentUser, $driver1, $cluster1, $nurse1, $nurse2, $nurse3): void
    {
        $tripCounter    = 3;
        $bookingCounter = 5;

        $days = [
            ['days' => 6, 'nurses' => 2, 'fare' => 8.40,  'wallet' => 0.00],
            ['days' => 5, 'nurses' => 3, 'fare' => 12.50, 'wallet' => 2.50],
            ['days' => 4, 'nurses' => 1, 'fare' => 10.20, 'wallet' => 0.20],
            ['days' => 3, 'nurses' => 3, 'fare' => 14.75, 'wallet' => 4.75],
            ['days' => 2, 'nurses' => 2, 'fare' => 9.60,  'wallet' => 0.00],
            ['days' => 1, 'nurses' => 4, 'fare' => 18.30, 'wallet' => 8.30],
        ];

        $allNurses = array_filter([$nurse1, $nurse2, $nurse3]);

        foreach ($days as $h) {
            $tripCounter++;
            $scheduledAt    = now()->subDays($h['days'])->setHour(7)->setMinute(30);
            $firstPickupTime = $scheduledAt->copy()->subMinutes(30);
            $tripId          = 'NSG_TRIP_' . str_pad($tripCounter, 4, '0', STR_PAD_LEFT);
            $nurseCount      = min($h['nurses'], count($allNurses));
            $perNurse        = round($h['fare'] / $nurseCount, 2);

            $trip = \App\Models\TmsTrip::create([
                'trip_id'               => $tripId,
                'org_id'                => $org->id,
                'booking_agent_id'      => $agentUser->id,
                'cluster_id'            => $cluster1->id,
                'driver_id'             => $driver1->id,
                'direction'             => 'inbound',
                'status'                => 'completed',
                'pickup_zone_address'   => '14 Chilton Grove, Yeovil BA20 1QB',
                'pickup_zone_lat'       => 50.9424,
                'pickup_zone_lng'       => -2.6283,
                'dropoff_zone_address'  => 'Yeovil District Hospital, Higher Kingston BA21 4AT',
                'dropoff_zone_lat'      => 50.9388,
                'dropoff_zone_lng'      => -2.6178,
                'driver_distance_km'    => 12.5,
                'scheduled_at'          => $scheduledAt,
                'trip_start_time'       => $firstPickupTime,
                'trip_end_time'         => $scheduledAt->copy()->addHours(1)->addMinutes(15),
                'trip_duration_minutes' => 105,
                'total_approved_miles'  => 7.77,
                'mileage_rate'          => 0.45,
                'waiting_minutes'       => 0,
                'add_ons'               => [],
                'mileage_correction'    => 0.00,
                'fuel_surcharge'        => 0.00,
                'driver_pay'            => $h['fare'],
                'cost_pool'             => $h['fare'],
                'per_passenger_share'   => $perNurse,
                'org_wallet_contribution' => $h['wallet'],
            ]);

            $idx = 0;
            foreach ($allNurses as $n) {
                if ($idx >= $nurseCount) break;
                $bookingCounter++;

                \App\Models\TmsBooking::create([
                    'booking_ref'      => 'BK-' . str_pad($bookingCounter, 7, '0', STR_PAD_LEFT),
                    'trip_id'          => $trip->id,
                    'org_id'           => $org->id,
                    'booking_agent_id' => $agentUser->id,
                    'nurse_id'         => $n->id,
                    'hospital_id'      => $n->hospital_id,
                    'pickup_address'   => $n->home_address,
                    'pickup_lat'       => $n->home_lat,
                    'pickup_lng'       => $n->home_lng,
                    'dropoff_address'  => 'Yeovil District Hospital, Higher Kingston BA21 4AT',
                    'dropoff_lat'      => 50.9388,
                    'dropoff_lng'      => -2.6178,
                    'distance_km'      => 12.5,
                    'waiting_minutes'  => 0,
                    'fare_share'       => $perNurse,
                    'status'           => 'confirmed',
                    'confirmed_at'     => $scheduledAt->copy()->subHours(2),
                    'shift_date'       => $scheduledAt->toDateString(),
                    'shift_start'      => $scheduledAt,
                    'shift_end'        => $scheduledAt->copy()->addHours(12),
                    'pickup_time'      => $firstPickupTime->copy()->addMinutes($idx * 10),
                ]);
                $idx++;
            }

            \App\Models\TmsFareAllocation::create([
                'trip_id'               => $trip->id,
                'driver_distance_km'    => 12.5,
                'mileage_rate_per_km'   => 0.28,
                'base_fare'             => max(7.00, 12.5 * 0.28),
                'waiting_minutes'       => 0,
                'waiting_charge'        => 0.00,
                'addons'                => 0.00,
                'fuel_adjustment_type'  => 'percentage',
                'fuel_adjustment_value' => 8.00,
                'fuel_adjustment_amt'   => 0.00,
                'total_fare'            => $h['fare'],
                'nurse_count'           => $nurseCount,
                'per_nurse'             => $perNurse,
                'org_wallet_contribution' => $h['wallet'],
                'calculated_at'         => $scheduledAt,
            ]);
        }
    }
}
