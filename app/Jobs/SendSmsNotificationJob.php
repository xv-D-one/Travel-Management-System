<?php

namespace App\Jobs;

use App\Models\TmsBooking;
use App\Services\SmsNotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendSmsNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 30;

    public function __construct(private int $bookingId) {}

    public function handle(SmsNotificationService $sms): void
    {
        $booking = TmsBooking::with(['trip', 'nurse'])->find($this->bookingId);

        if (!$booking) {
            Log::warning('[TMS SMS Job] Booking not found', ['id' => $this->bookingId]);
            return;
        }

        if (empty($booking->nurse?->phone)) {
            Log::info('[TMS SMS Job] No phone number, skipping', ['ref' => $booking->booking_ref]);
            return;
        }

        $sms->sendBookingConfirmation($booking);
    }
}
