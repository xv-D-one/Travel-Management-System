<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Models\TmsDriver;
use Illuminate\Http\Request;

class DriverController extends Controller
{
    public function index()
    {
        $drivers = TmsDriver::with('organisation')->orderBy('full_name')->get();
        return view('tms.drivers.index', compact('drivers'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name'      => 'required|string|max:120',
            'phone'          => 'nullable|string|max:20',
            'email'          => 'nullable|email|max:100',
            'branch'         => 'nullable|string|max:60',
            'licence_number' => 'nullable|string|max:40',
            'car_make'       => 'nullable|string|max:60',
            'car_model'      => 'nullable|string|max:60',
            'car_reg'        => 'nullable|string|max:20',
            'car_capacity'   => 'required|integer|min:1|max:20',
            'base_address'   => 'nullable|string',
        ]);

        $lat = null;
        $lng = null;

        if (!empty($validated['base_address'])) {
            $maps = resolve(\App\Services\OpenRouteService::class);
            $geo = $maps->validateAddress($validated['base_address']);
            if ($geo) {
                $lat = $geo['lat'];
                $lng = $geo['lng'];
                $validated['base_address'] = $geo['formatted_address'] ?? $validated['base_address'];
            }
        }

        $validated['org_id'] = 1;
        $validated['base_lat'] = $lat;
        $validated['base_lng'] = $lng;
        $validated['is_active'] = true;

        $driver = TmsDriver::create($validated);

        // Log audit
        $audit = resolve(\App\Services\AuditLogService::class);
        $audit->log('driver', $driver->id, 'driver_created', null, [
            'full_name' => $driver->full_name,
            'email' => $driver->email,
        ]);

        return back()->with('success', "Driver {$driver->full_name} added successfully.");
    }

    public function update(Request $request, $id)
    {
        $driver = TmsDriver::findOrFail($id);

        $validated = $request->validate([
            'full_name'      => 'sometimes|required|string|max:120',
            'phone'          => 'nullable|string|max:20',
            'email'          => 'nullable|email|max:100',
            'branch'         => 'nullable|string|max:60',
            'licence_number' => 'nullable|string|max:40',
            'car_make'       => 'nullable|string|max:60',
            'car_model'      => 'nullable|string|max:60',
            'car_reg'        => 'nullable|string|max:20',
            'car_capacity'   => 'sometimes|required|integer|min:1|max:20',
            'base_address'   => 'nullable|string',
            'is_active'      => 'nullable|boolean',
        ]);

        $oldData = $driver->toArray();

        if ($request->has('base_address') && $validated['base_address'] !== $driver->base_address) {
            if (!empty($validated['base_address'])) {
                $maps = resolve(\App\Services\OpenRouteService::class);
                $geo = $maps->validateAddress($validated['base_address']);
                if ($geo) {
                     $validated['base_lat'] = $geo['lat'];
                     $validated['base_lng'] = $geo['lng'];
                     $validated['base_address'] = $geo['formatted_address'] ?? $validated['base_address'];
                }
            } else {
                $validated['base_lat'] = null;
                $validated['base_lng'] = null;
            }
        }

        if (isset($validated['is_active'])) {
             $validated['is_active'] = (bool) $validated['is_active'];
        }

        $driver->update($validated);

        // Log audit
        $audit = resolve(\App\Services\AuditLogService::class);
        $audit->log('driver', $driver->id, 'driver_updated', $oldData, $driver->toArray());

        return back()->with('success', "Driver {$driver->full_name} updated successfully.");
    }

    public function destroy($id)
    {
        $driver = TmsDriver::findOrFail($id);
        $driverName = $driver->full_name;
        
        $oldData = $driver->toArray();
        $driver->delete();

        // Log audit
        $audit = resolve(\App\Services\AuditLogService::class);
        $audit->log('driver', $id, 'driver_deleted', $oldData, null);

        return back()->with('success', "Driver {$driverName} deleted successfully.");
    }

    public function location($id)
    {
        $driver = TmsDriver::findOrFail($id);
        return response()->json([
            'id' => $driver->id,
            'full_name' => $driver->full_name,
            'vehicle' => $driver->vehicle_label,
            'base_address' => $driver->base_address,
            'lat' => $driver->base_lat,
            'lng' => $driver->base_lng,
        ]);
    }
}
