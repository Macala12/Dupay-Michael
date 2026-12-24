<?php

use Illuminate\Support\Facades\Route;

Route::post('/bridge/webhook', [App\Http\Controllers\BridgeWebhookController::class, 'receive'])->name('bridge.webhook');

Route::get('/bridge/onboarding/return', [App\Http\Controllers\BridgeOnboardingController::class, 'returned'])->name('bridge.onboarding.return');
Route::get('/bridge/onboarding/{accountRequest}/status', [App\Http\Controllers\BridgeOnboardingController::class, 'status'])->name('bridge.onboarding.status');
Route::get('/bridge/onboarding/{accountRequest}', [App\Http\Controllers\BridgeOnboardingController::class, 'start'])->name('bridge.onboarding.start');

// Public website user authentication is temporarily disabled while abuse is
// investigated. Mobile authentication continues through /api/v1/login and
// the admin panel keeps its separate authentication routes.
Auth::routes(['register' => false, 'login' => false]);
Route::get('/login/otp', [App\Http\Controllers\Auth\LoginController::class, 'showOtpForm'])->name('login.otp.form');
Route::post('/login/otp', [App\Http\Controllers\Auth\LoginController::class, 'verifyOtp'])->name('login.otp.verify');

include('web/user.php');
Route::domain('newadmin.mydupay.com')->group(function () {
    include('web/admin.php');
    include('web/card_disputes.php');

    Route::group(['prefix' => 'api/admin', 'middleware' => ['Admin', 'admin.2fa', 'admin.pin']], function () {
        Route::get('visitor-chart', [App\Http\Controllers\Admin\DashboardController::class, 'getVisitorChart'])->name('visitorChart');
        Route::get('get-js-item', [App\Http\Controllers\Admin\DashboardController::class, 'getJsItem'])->name('adminGetJsItem');
        Route::get('get-offer-js-item', [App\Http\Controllers\Admin\DashboardController::class, 'getOfferPlanJsItem'])->name('adminGetOfferJsItem');
    });
});

Route::get('/health-check', function () {
    return response()->json(['status' => 'ok']);
});
