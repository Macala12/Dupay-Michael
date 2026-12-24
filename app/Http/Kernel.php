<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array<int, class-string|string>
     */
    protected $middleware = [
        \App\Http\Middleware\CorrelationIdMiddleware::class,
        \App\Http\Middleware\LogIncomingWebhookMiddleware::class,
        \App\Http\Middleware\AuditRequestResponseMiddleware::class,
        \App\Http\Middleware\AntiSpoofingMiddleware::class,
        // \App\Http\Middleware\TrustHosts::class,
        //\Illuminate\Session\Middleware\StartSession::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        \App\Http\Middleware\Cors::class,//cors added here
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array<string, array<int, class-string|string>>
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Laravel\Passport\Http\Middleware\CreateFreshApiToken::class,
        ],

        'api' => [
            // \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\ProtectTransactionPin::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array<string, class-string|string>
     */
    protected $routeMiddleware = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'auth.session' => \Illuminate\Session\Middleware\AuthenticateSession::class,
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \App\Http\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'Ajax'=>\App\Http\Middleware\Ajax::class,
        'Admin' => \App\Http\Middleware\Admin::class,
        'AdminGuest' => \App\Http\Middleware\AdminGuest::class,
        'UserGuest' => \App\Http\Middleware\UserGuest::class,
        'User' => \App\Http\Middleware\User::class,
        'visitors' => \Shetabit\Visitor\Middlewares\LogVisits::class,
        'verifyUser' => \App\Http\Middleware\VerifyUser::class,
        'api.auth.validate' => \App\Http\Middleware\ValidateApiUser::class,
        'verifyTelecomAPiUsers' => \App\Http\Middleware\ValidateApiTelecomUser::class,
        'checkUserTransactionLimit' => \App\Http\Middleware\CheckUserTransactionLimit::class,
        'notBlocked' => \App\Http\Middleware\EnsureUserNotBlocked::class,
        'deduplicateMoney' => \App\Http\Middleware\DeduplicateMoneyRequest::class,
        'admin.pin' => \App\Http\Middleware\AdminPinMiddleware::class,
        'admin.2fa' => \App\Http\Middleware\EnsureAdmin2FaVerified::class,
        'safehaven.webhook' => \App\Http\Middleware\VerifySafeHavenWebhook::class,

    ];
}
