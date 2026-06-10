<?php

namespace App\Http\Requests\TMS;

use Illuminate\Foundation\Http\FormRequest;

class BookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            // Trip direction (global fallback or per-nurse directions array)
            'direction'          => ['nullable', 'in:inbound,outbound,mixed'],
            'directions'         => ['nullable', 'array'],
            'directions.*'       => ['string', 'in:inbound,outbound,mixed'],
            'pickup_times'       => ['nullable', 'array'],
            'pickup_times.*'     => ['nullable', 'date'],

            // Addresses & distance
            'pickup_address'     => ['required', 'string', 'min:5'],
            'pickup_lat'         => ['nullable', 'numeric', 'between:-90,90'],
            'pickup_lng'         => ['nullable', 'numeric', 'between:-180,180'],
            'dropoff_address'    => ['required', 'string', 'min:5'],
            'dropoff_lat'        => ['nullable', 'numeric', 'between:-90,90'],
            'dropoff_lng'        => ['nullable', 'numeric', 'between:-180,180'],
            'driver_distance_km' => ['required', 'numeric', 'min:0.1', 'max:2000'],

            // Time & optional charges
            'waiting_minutes'    => ['nullable', 'integer', 'min:0', 'max:480'],
            'driver_arrived_at'  => ['nullable', 'date'],
            'picked_up_at'       => ['nullable', 'date', 'after_or_equal:driver_arrived_at'],
            'addons'             => ['nullable', 'numeric', 'min:0'],
            'scheduled_at'       => ['required', 'date', 'after:' . now()->subMinutes(5)->toDateTimeString()],

            // Assignment
            'cluster_id'         => ['required', 'exists:tms_clusters,id'],
            'hospital_id'        => ['required', 'exists:tms_hospitals,id'],
            'hospital_ids'       => ['nullable', 'array'],
            'hospital_ids.*'     => ['integer', 'exists:tms_hospitals,id'],
            'driver_id'          => ['required', 'exists:tms_drivers,id'],
            'org_id'             => ['nullable', 'exists:tms_organisations,id'],
            'booking_agent_id'   => ['nullable', 'exists:users,id'],

            // Nurses — array of nurse IDs selected by the org
            'nurse_ids'          => ['required', 'array', 'min:1'],
            'nurse_ids.*'        => ['integer', 'exists:tms_nurses,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'direction.required'          => 'Please select trip direction (inbound or outbound).',
            'nurse_ids.required'          => 'Please select at least one nurse for this trip.',
            'nurse_ids.min'               => 'At least one nurse must be selected.',
            'scheduled_at.after_or_equal' => 'Scheduled time must be in the future.',
            'driver_distance_km.required' => 'Please validate addresses first to calculate the distance.',
        ];
    }
}
