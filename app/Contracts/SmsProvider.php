<?php

namespace App\Contracts;

use App\Models\TmsBooking;

/**
 * SmsProvider — canonical interface for all SMS dispatch actions.
 *
 * Implement this interface to swap providers via config('tms.sms.provider').
 * Supported values: 'stub' (default, logs only) | 'twilio'.
 */
interface SmsProvider
{
    /**
     * Notify the nurse that they have been assigned to a trip.
     */
    public function sendAssignment(TmsBooking $booking): bool;

    /**
     * Send a pickup reminder (e.g. 30 minutes before pickup time).
     */
    public function sendPickupReminder(TmsBooking $booking): bool;

    /**
     * Send final booking confirmation with fare and trip details.
     */
    public function sendFinalConfirmation(TmsBooking $booking): bool;
}
