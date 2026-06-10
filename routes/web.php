<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\TMS\BookingController;
use App\Http\Controllers\TMS\ClusterController;
use App\Http\Controllers\TMS\DashboardController;
use App\Http\Controllers\TMS\DriverController;
use App\Http\Controllers\TMS\HospitalController;
use App\Http\Controllers\TMS\NurseController;
use App\Http\Controllers\TMS\ReportController;
use App\Http\Controllers\TMS\ScheduleController;
use App\Http\Controllers\TMS\TripController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication Routes
|--------------------------------------------------------------------------
*/
Route::get('/', fn() => redirect()->route('login'));

Route::get('/login',   [LoginController::class, 'showForm'])->name('login');
Route::post('/login',  [LoginController::class, 'login'])->name('login.post');
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

/*
|--------------------------------------------------------------------------
| TMS Routes — Protected by auth middleware
|--------------------------------------------------------------------------
*/
Route::prefix('tms')->name('tms.')->middleware('auth')->group(function () {

    // ── Booking wizard ────────────────────────────────────────────────────
    Route::get('/book',                      [BookingController::class, 'showForm'])->name('book');
    Route::post('/validate-address',         [BookingController::class, 'validateAddress'])->name('validate-address');
    Route::get('/address-autocomplete',      [BookingController::class, 'autocomplete'])->name('address-autocomplete');
    Route::post('/nearby-nurses',            [BookingController::class, 'nearbyNurses'])->name('nearby-nurses');
    Route::post('/auto-cluster',             [BookingController::class, 'autoCluster'])->name('auto-cluster');
    Route::post('/auto-pool',                [BookingController::class, 'autoPool'])->name('auto-pool');
    Route::post('/fare-estimate',            [BookingController::class, 'fareEstimate'])->name('fare-estimate');
    Route::post('/confirm',                  [BookingController::class, 'confirm'])->name('confirm');
    Route::get('/confirmation/{ref}',        [BookingController::class, 'confirmation'])->name('confirmation');
    Route::post('/bookings/{id}/cancel',     [BookingController::class, 'cancel'])->name('bookings.cancel');
    Route::post('/bookings/{id}/no_show',    [BookingController::class, 'noShow'])->name('bookings.no_show');

    // ── Dashboard (Accessible to both) ──────────────────────────────────
    Route::get('/dashboard',                 [DashboardController::class, 'index'])->name('dashboard');

    // ── Trips management ─────────────────────────────────────────────────
    Route::get('/trips',                     [TripController::class, 'index'])->name('trips.index');
    Route::get('/trips/{tripId}',            [TripController::class, 'show'])->name('trips.show');
    Route::post('/trips/{id}/complete',      [TripController::class, 'complete'])->name('trips.complete');
    Route::post('/trips/{id}/cancel',        [TripController::class, 'cancel'])->name('trips.cancel');
    Route::post('/trips/{id}/reassign',      [TripController::class, 'reassignDriver'])->name('trips.reassign');
    Route::post('/trips/{id}/timing',        [TripController::class, 'updateTiming'])->name('trips.timing');
    Route::post('/trips/{id}/sms',           [TripController::class, 'sendSms'])->name('trips.sms');
    Route::post('/trips/{id}/fare',          [TripController::class, 'updateFare'])->name('trips.fare');
    Route::get('/trips/{tripId}/waypoints',  [TripController::class, 'waypoints'])->name('trips.waypoints');

    // ── Staff (Nurses) Shift Assignment (Accessible to both) ──────────────
    Route::get('/nurses',                    [NurseController::class, 'index'])->name('nurses.index');
    Route::post('/nurses/assign',            [NurseController::class, 'assignShift'])->name('nurses.assign');
    Route::post('/nurses/clear-assignment',  [NurseController::class, 'clearAssignment'])->name('nurses.clear-assignment');
    Route::post('/nurses/save-status',       [NurseController::class, 'saveStatus'])->name('nurses.save-status');

    // ── Staff (Nurses) CRUD & Drivers Management (Accessible to Admin and Booking Agent) ──
    Route::middleware('role:admin,booking_agent')->group(function () {
        // Staff CRUD (except search/list which is open)
        Route::get('/nurses/create',             [NurseController::class, 'create'])->name('nurses.create');
        Route::post('/nurses',                   [NurseController::class, 'store'])->name('nurses.store');
        Route::get('/nurses/{id}/edit',          [NurseController::class, 'edit'])->name('nurses.edit');
        Route::post('/nurses/{id}/update',       [NurseController::class, 'update'])->name('nurses.update');
        Route::post('/nurses/{id}/deactivate',   [NurseController::class, 'destroy'])->name('nurses.destroy');

        // Drivers Management
        Route::get('/drivers',                   [DriverController::class, 'index'])->name('drivers.index');
        Route::post('/drivers',                  [DriverController::class, 'store'])->name('drivers.store');
        Route::post('/drivers/{id}/update',      [DriverController::class, 'update'])->name('drivers.update');
        Route::post('/drivers/{id}/delete',      [DriverController::class, 'destroy'])->name('drivers.destroy');
        Route::get('/drivers/{id}/location',     [DriverController::class, 'location'])->name('drivers.location');
    });

    // ── Admin-Only Routes ─────────────────────────────────────────────────
    Route::middleware('role:admin')->group(function () {
        // Audit Logs
        Route::get('/audit',                     [DashboardController::class, 'audit'])->name('audit');

        // Cluster pool board
        Route::get('/clusters',                  [ClusterController::class, 'index'])->name('clusters');
        Route::patch('/clusters/assign',         [ClusterController::class, 'assign'])->name('clusters.assign');
        Route::post('/clusters/recluster',       [ClusterController::class, 'recluster'])->name('clusters.recluster');
        Route::post('/clusters/threshold',       [ClusterController::class, 'updateThreshold'])->name('clusters.threshold');

        // Hospitals Management
        Route::get('/hospitals',                 [HospitalController::class, 'index'])->name('hospitals.index');
        Route::post('/hospitals',                [HospitalController::class, 'store'])->name('hospitals.store');
        Route::post('/hospitals/{id}/update',    [HospitalController::class, 'update'])->name('hospitals.update');
        Route::post('/hospitals/{id}/delete',    [HospitalController::class, 'destroy'])->name('hospitals.destroy');
        Route::post('/hospitals/recluster',      [HospitalController::class, 'recluster'])->name('hospitals.recluster');
        Route::get('/hospitals/geojson',         [HospitalController::class, 'geojson'])->name('hospitals.geojson');

        // Schedule Configuration
        Route::get('/schedule',                  [ScheduleController::class, 'index'])->name('schedule.index');
        Route::post('/schedule/save',            [ScheduleController::class, 'save'])->name('schedule.save');

        // Reports & Export
        Route::get('/reports',                   [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export/csv',        [ReportController::class, 'exportCsv'])->name('reports.csv');
        Route::get('/reports/export/pdf',        [ReportController::class, 'exportPdf'])->name('reports.pdf');
        Route::get('/reports/trips',             [ReportController::class, 'tripSummary'])->name('reports.trips');
    });
});

/*
|--------------------------------------------------------------------------
| CRM API Webhook Sync Routes
|--------------------------------------------------------------------------
*/
use App\Http\Controllers\TMS\CrmSyncController;

Route::prefix('api/crm')->group(function () {
    Route::post('/sync-nurse',    [CrmSyncController::class, 'syncNurse']);
    Route::post('/sync-driver',   [CrmSyncController::class, 'syncDriver']);
    Route::post('/sync-hospital', [CrmSyncController::class, 'syncHospital']);
});
