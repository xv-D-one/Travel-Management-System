<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Models\TmsNurse;
use App\Models\TmsDriver;
use App\Models\TmsHospital;
use App\Models\TmsOrganisation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CrmSyncController extends Controller
{
    /**
     * Synchronize a nurse from the CRM.
     */
    public function syncNurse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id'  => 'required|string',
            'full_name'    => 'required|string|max:255',
            'phone'        => 'nullable|string',
            'home_address' => 'required|string',
            'home_lat'     => 'required|numeric',
            'home_lng'     => 'required|numeric',
            'role'         => 'nullable|string',
            'is_active'    => 'nullable|boolean',
            'org_id'       => 'nullable|integer',
        ]);

        $orgId = $validated['org_id'] ?? TmsOrganisation::value('id');

        $nurse = TmsNurse::updateOrCreate(
            ['employee_id' => $validated['employee_id']],
            array_merge($validated, [
                'org_id'    => $orgId,
                'is_active' => $request->input('is_active', true),
            ])
        );

        return response()->json([
            'success' => true,
            'message' => 'Nurse synced successfully',
            'data'    => $nurse
        ]);
    }

    /**
     * Synchronize a driver from the CRM.
     */
    public function syncDriver(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'licence_number' => 'required|string',
            'full_name'      => 'required|string|max:255',
            'phone'          => 'nullable|string',
            'car_make'       => 'nullable|string',
            'car_model'      => 'nullable|string',
            'car_reg'        => 'nullable|string',
            'car_capacity'   => 'required|integer',
            'base_address'   => 'required|string',
            'base_lat'       => 'required|numeric',
            'base_lng'       => 'required|numeric',
            'is_active'      => 'nullable|boolean',
            'org_id'         => 'nullable|integer',
        ]);

        $orgId = $validated['org_id'] ?? TmsOrganisation::value('id');

        $driver = TmsDriver::updateOrCreate(
            ['licence_number' => $validated['licence_number']],
            array_merge($validated, [
                'org_id'    => $orgId,
                'is_active' => $request->input('is_active', true),
            ])
        );

        return response()->json([
            'success' => true,
            'message' => 'Driver synced successfully',
            'data'    => $driver
        ]);
    }

    /**
     * Synchronize a hospital from the CRM.
     */
    public function syncHospital(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'        => 'required|integer',
            'name'      => 'required|string|max:255',
            'address'   => 'required|string',
            'lat'       => 'required|numeric',
            'lng'       => 'required|numeric',
            'is_active' => 'nullable|boolean',
        ]);

        $hospital = TmsHospital::find($validated['id']);
        if (!$hospital) {
            $hospital = new TmsHospital();
            $hospital->id = $validated['id'];
        }
        
        $hospital->name      = $validated['name'];
        $hospital->address   = $validated['address'];
        $hospital->lat       = $validated['lat'];
        $hospital->lng       = $validated['lng'];
        $hospital->is_active = $request->input('is_active', true);
        $hospital->save();

        return response()->json([
            'success' => true,
            'message' => 'Hospital synced successfully',
            'data'    => $hospital
        ]);
    }
}
