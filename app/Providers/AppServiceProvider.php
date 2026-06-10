<?php

namespace App\Providers;

use App\Contracts\SmsProvider;
use App\Services\Sms\StubSmsProvider;
use App\Services\Sms\TwilioSmsProvider;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Bind SmsProvider to the concrete class determined by config.
        // Switch provider: set SMS_PROVIDER=twilio in .env.
        $this->app->bind(SmsProvider::class, function () {
            return match (config('tms.sms.provider', 'stub')) {
                'twilio' => new TwilioSmsProvider(),
                default  => new StubSmsProvider(),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);
    }
}
