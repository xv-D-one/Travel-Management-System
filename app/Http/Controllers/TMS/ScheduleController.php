<?php

namespace App\Http\Controllers\TMS;

use App\Http\Controllers\Controller;
use App\Models\TmsShiftConfiguration;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function index()
    {
        $shifts = TmsShiftConfiguration::all();
        return view('tms.schedule.index', compact('shifts'));
    }

    public function save(Request $request)
    {
        $validated = $request->validate([
            'shift_name'   => 'required|string|max:40',
            'start_time'   => 'nullable|string|max:10',
            'end_time'     => 'nullable|string|max:10',
            'unit_break'   => 'nullable|string|max:10',
            'staff_break'  => 'nullable|string|max:10',
            'units_hours'  => 'required|integer|min:0',
            'staffs_hours' => 'required|integer|min:0',
        ]);

        $shift = TmsShiftConfiguration::updateOrCreate(
            ['shift_name' => $validated['shift_name']],
            $validated
        );

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'shift' => $shift]);
        }

        return back()->with('success', "Shift configuration for {$validated['shift_name']} saved successfully.");
    }
}
