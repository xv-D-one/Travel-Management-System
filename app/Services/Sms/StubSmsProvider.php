<?php

namespace App\Services\Sms;

use App\Contracts\SmsProvider;
use App\Models\TmsBooking;
use Illuminate\Support\Facades\Log;

/**
 * StubSmsProvider — MVP stub that logs all messages without sending them.
 *
 * Every call writes a structured log entry with:
 *   - recipient phone number
 *   - message body
 *   - action type
 *   - status = STUB_SENT
 *
 * Swap to TwilioSmsProvider by setting SMS_PROVIDER=twilio in .env.
 */
class StubSmsProvider implements SmsProvider
{
    public function sendAssignment(TmsBooking $booking): bool
    {
        $phone = $booking->nurse?->phone;
        $body  = sprintf(
            "NSG TMS: Hi %s, you have been assigned to trip %s.\n" .
            "Pickup: %s → %s\nShift: %s\nRef: %s",
            $booking->nurse?->full_name ?? 'Staff',
            $booking->trip?->trip_id ?? '—',
            $booking->pickup_address,
            $booking->dropoff_address,
            $booking->shift_window ?? 'TBC',
            $booking->booking_ref,
        );

        return $this->logStub('assignment', $phone, $body, $booking->booking_ref);
    }

    public function sendPickupReminder(TmsBooking $booking): bool
    {
        $phone = $booking->nurse?->phone;
        $body  = sprintf(
            "NSG TMS Reminder: Hi %s, your pickup is soon.\n" .
            "Trip: %s | From: %s\nRef: %s",
            $booking->nurse?->full_name ?? 'Staff',
            $booking->trip?->trip_id ?? '—',
            $booking->pickup_address,
            $booking->booking_ref,
        );

        return $this->logStub('pickup_reminder', $phone, $body, $booking->booking_ref);
    }

    public function sendFinalConfirmation(TmsBooking $booking): bool
    {
        $phone = $booking->nurse?->phone;
        $body  = sprintf(
            "NSG TMS Confirmed! Hi %s, booking %s confirmed.\n" .
            "Trip: %s | From: %s → To: %s\n" .
            "Fare share: £%.2f | Distance: %.1f km.\n" .
            "Shift: %s\nThank you — NSG Transport",
            $booking->nurse?->full_name ?? 'Staff',
            $booking->booking_ref,
            $booking->trip?->trip_id ?? '—',
            $booking->pickup_address,
            $booking->dropoff_address,
            $booking->fare_share ?? 0,
            $booking->distance_km ?? 0,
            $booking->shift_window ?? 'TBC',
        );

        return $this->logStub('final_confirmation', $phone, $body, $booking->booking_ref);
    }

    // ────────────────────────────────────────────────────────────────────────

    private function logStub(string $action, ?string $recipient, string $body, string $ref): bool
    {
        Log::info('[TMS SMS STUB]', [
            'action'      => $action,
            'recipient'   => $recipient ?? 'NO_PHONE',
            'booking_ref' => $ref,
            'message'     => $body,
            'status'      => 'STUB_SENT',
            'timestamp'   => now()->toIso8601String(),
        ]);

        return true; // Stub always "succeeds"
    }
}
