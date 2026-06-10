<?php

namespace App\Services\Sms;

use App\Contracts\SmsProvider;
use App\Models\TmsBooking;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * TwilioSmsProvider — production SMS via Twilio REST API.
 *
 * Enable by setting in .env:
 *   SMS_PROVIDER=twilio
 *   TWILIO_SID=ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
 *   TWILIO_TOKEN=your_auth_token
 *   TWILIO_FROM=+441234567890
 *
 * No code changes to business logic are required to switch providers.
 */
class TwilioSmsProvider implements SmsProvider
{
    private string $sid;
    private string $token;
    private string $from;
    private string $baseUrl;

    public function __construct()
    {
        $this->sid     = (string) config('services.twilio.sid', '');
        $this->token   = (string) config('services.twilio.token', '');
        $this->from    = (string) config('services.twilio.from', '');
        $this->baseUrl = "https://api.twilio.com/2010-04-01/Accounts/{$this->sid}/Messages.json";
    }

    public function sendAssignment(TmsBooking $booking): bool
    {
        $body = sprintf(
            "NSG TMS: Hi %s, you have been assigned to trip %s.\n" .
            "Pickup: %s → %s\nShift: %s\nRef: %s",
            $booking->nurse?->full_name ?? 'Staff',
            $booking->trip?->trip_id ?? '—',
            $booking->pickup_address,
            $booking->dropoff_address,
            $booking->shift_window ?? 'TBC',
            $booking->booking_ref,
        );

        return $this->send($booking->nurse?->phone, $body, $booking->booking_ref);
    }

    public function sendPickupReminder(TmsBooking $booking): bool
    {
        $body = sprintf(
            "NSG TMS Reminder: Hi %s, your pickup is soon.\n" .
            "Trip: %s | From: %s\nRef: %s",
            $booking->nurse?->full_name ?? 'Staff',
            $booking->trip?->trip_id ?? '—',
            $booking->pickup_address,
            $booking->booking_ref,
        );

        return $this->send($booking->nurse?->phone, $body, $booking->booking_ref);
    }

    public function sendFinalConfirmation(TmsBooking $booking): bool
    {
        $body = sprintf(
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

        return $this->send($booking->nurse?->phone, $body, $booking->booking_ref);
    }

    // ────────────────────────────────────────────────────────────────────────

    private function send(?string $to, string $body, string $ref): bool
    {
        if (!$to) {
            Log::warning('[TMS SMS Twilio] No phone number on record', ['booking_ref' => $ref]);
            return false;
        }

        if (empty($this->sid) || empty($this->token)) {
            Log::error('[TMS SMS Twilio] Missing TWILIO_SID or TWILIO_TOKEN credentials');
            return false;
        }

        try {
            $response = Http::withBasicAuth($this->sid, $this->token)
                ->timeout(10)
                ->asForm()
                ->post($this->baseUrl, [
                    'To'   => $to,
                    'From' => $this->from,
                    'Body' => $body,
                ]);

            if ($response->successful()) {
                Log::info('[TMS SMS Twilio] Sent', ['booking_ref' => $ref, 'to' => $to, 'sid' => $response->json('sid')]);
                return true;
            }

            Log::warning('[TMS SMS Twilio] API error', [
                'status'      => $response->status(),
                'body'        => $response->body(),
                'booking_ref' => $ref,
            ]);
            return false;

        } catch (\Throwable $e) {
            Log::error('[TMS SMS Twilio] Exception', ['error' => $e->getMessage(), 'booking_ref' => $ref]);
            return false;
        }
    }
}
