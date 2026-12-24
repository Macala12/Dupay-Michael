<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ProtectTransactionPin
{
    public const MAX_ATTEMPTS = 5;
    public const LOCKOUT_MINUTES = 15;

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user('api');
        if (!$user || !$request->filled('transaction_pin')) {
            return $next($request);
        }

        $lockKey = 'tx_pin_locked_' . $user->getAuthIdentifier();
        $attemptsKey = 'tx_pin_attempts_' . $user->getAuthIdentifier();

        $lockedUntil = Cache::get($lockKey);
        if ($lockedUntil && now()->timestamp < (int) $lockedUntil) {
            return response()->json([
                'success' => false,
                'message' => 'Too many incorrect transaction PIN attempts. Please try again in 15 minutes.',
            ], 429);
        }

        $response = $next($request);

        $content = $response->getContent();
        if (is_string($content) && stripos($content, 'Incorrect Transaction Pin') !== false) {
            $attempts = (int) Cache::get($attemptsKey, 0) + 1;
            Cache::put($attemptsKey, $attempts, now()->addMinutes(self::LOCKOUT_MINUTES));

            if ($attempts >= self::MAX_ATTEMPTS) {
                Cache::put($lockKey, now()->addMinutes(self::LOCKOUT_MINUTES)->timestamp, now()->addMinutes(self::LOCKOUT_MINUTES));
                Cache::forget($attemptsKey);
                return response()->json([
                    'success' => false,
                    'message' => 'Too many incorrect transaction PIN attempts. Transaction PIN locked for 15 minutes.',
                ], 429);
            }
        } elseif ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            $decoded = json_decode((string) $content, true);
            if (is_array($decoded) && !empty($decoded['success'])) {
                Cache::forget($attemptsKey);
            }
        }

        return $response;
    }
}
