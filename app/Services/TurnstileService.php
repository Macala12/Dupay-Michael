<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class TurnstileService
{
    public function verify(?string $token, string $action, ?string $ip = null): array
    {
        $secret = (string) config('services.turnstile.secret');
        $hostnames = array_values(array_filter(array_map('trim', explode(',', (string) config('services.turnstile.hostnames')))));
        if ($secret === '' || $token === null || $token === '' || strlen($token) > 2048 || $hostnames === []) {
            return ['success' => false, 'message' => 'Bot verification is unavailable. Please try again later.'];
        }
        try {
            $response = Http::asForm()->timeout(10)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array_filter([
                'secret' => $secret, 'response' => $token, 'remoteip' => $ip,
            ], static fn ($value) => $value !== null));
        } catch (\Throwable $e) {
            report($e);
            return ['success' => false, 'message' => 'Bot verification is temporarily unavailable. Please try again.'];
        }
        if (!$response->successful()) return ['success' => false, 'message' => 'Bot verification failed. Please try again.'];
        $result = $response->json();
        $valid = ($result['success'] ?? false) === true && ($result['action'] ?? null) === $action && in_array($result['hostname'] ?? null, $hostnames, true);
        return $valid ? ['success' => true] : ['success' => false, 'message' => 'Bot verification failed. Please try again.'];
    }
}
