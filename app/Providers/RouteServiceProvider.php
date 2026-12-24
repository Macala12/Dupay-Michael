<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(180)->by($request->user('api')?->getAuthIdentifier() ?: $request->ip());
        });
        RateLimiter::for('auth', function (Request $request) {
            $identity = strtolower(trim((string) $request->input('email', $request->input('username', ''))));
            $device = trim((string) $request->input('device_id', $request->header('X-Device-ID', '')));
            $limits = [
                Limit::perMinute(15)->by('ip:' . $request->ip()),
            ];
            if ($identity !== '') {
                $limits[] = Limit::perMinute(10)->by('identity:' . hash('sha256', $identity));
            }
            if ($device !== '') {
                $limits[] = Limit::perMinute(15)->by('device:' . hash('sha256', $device));
            }
            return $limits;
        });
        RateLimiter::for('registration', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $device = trim((string) $request->input('device_id', $request->header('X-Device-ID', '')));
            $limits = [
                Limit::perHour(20)->by('ip:' . $request->ip()),
            ];
            if ($email !== '') {
                $limits[] = Limit::perHour(5)->by('email:' . hash('sha256', $email));
            }
            if ($device !== '') {
                $limits[] = Limit::perHour(10)->by('device:' . hash('sha256', $device));
            }
            return $limits;
        });
        RateLimiter::for('otp', function (Request $request) {
            $identity = strtolower(trim((string) $request->input('email', $request->input('phone_number', ''))));
            $device = trim((string) $request->input('device_id', $request->header('X-Device-ID', '')));
            $limits = [
                Limit::perMinute(10)->by('ip:' . $request->ip()),
            ];
            if ($identity !== '') {
                $limits[] = Limit::perMinute(5)->by('identity:' . hash('sha256', $identity));
            }
            if ($device !== '') {
                $limits[] = Limit::perMinute(10)->by('device:' . hash('sha256', $device));
            }
            return $limits;
        });
        RateLimiter::for('money', function (Request $request) {
            return [
                Limit::perMinute(30)->by('ip:' . $request->ip()),
                Limit::perMinute(20)->by('user:' . ($request->user('api')?->getAuthIdentifier() ?? $request->ip())),
            ];
        });
    }
}
