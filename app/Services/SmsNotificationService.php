<?php

namespace App\Services;

use App\Contracts\SmsProvider;
use App\Models\TmsBooking;
use Illuminate\Support\Facades\Log;

/**
 * SmsNotificationService — high-level notification façade.
 *
 * Delegates actual sending to the bound SmsProvider implementation.
 * Provider is resolved via config('tms.sms.provider'):
 *   'stub'   → StubSmsProvider (default; logs only)
 *   'twilio' → TwilioSmsProvider (requires Twilio env credentials)
 *
 * Business logic (when to send, to whom) lives here.
 * Transport logic (how to send) lives in the provider.
 */
class SmsNotificationService
{
    public function __construct(private readonly SmsProvider $provider) {}

    /**
     * Send booking confirmation SMS — called after a booking is confirmed.
     */
    public function sendBookingConfirmation(TmsBooking $booking): bool
    {
        if (!$booking->nurse?->phone) {
            Log::warning('[TMS SMS] No phone number — skipping confirmation', [
                'booking_ref' => $booking->booking_ref,
                'nurse_id'    => $booking->nurse_id,
            ]);
            return false;
        }

        return $this->provider->sendFinalConfirmation($booking);
    }

    /**
     * Send assignment notification when a nurse is assigned to a shift.
     */
    public function sendAssignmentNotification(TmsBooking $booking): bool
    {
        if (!$booking->nurse?->phone) {
            return false;
        }

        return $this->provider->sendAssignment($booking);
    }

    /**
     * Send pickup reminder (e.g. 30 min before scheduled pickup).
     */
    public function sendPickupReminder(TmsBooking $booking): bool
    {
        if (!$booking->nurse?->phone) {
            return false;
        }

        return $this->provider->sendPickupReminder($booking);
    }

    /**
     * Notify nurse of a fare update after cancellation / no-show re-share.
     */
    public function sendFareUpdateNotification(TmsBooking $booking, float $newFareShare): bool
    {
        $phone = $booking->nurse?->phone;
        if (!$phone) {
            return false;
        }

        // Build a custom message and delegate via final-confirmation channel
        // (The provider interface doesn't have a generic "send" — use confirmation as closest)
        $booking->fare_share = $newFareShare; // temporary override for message body
        return $this->provider->sendFinalConfirmation($booking);
    }
}
