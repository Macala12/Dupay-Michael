<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AntiSpoofingMiddleware
{
    /**
     * Handle an incoming request.
     *
     * Enforces:
     * 1. App-layer IP blocklist (fallback behind Cloudflare WAF).
     * 2. Optional Cloudflare X-Origin-Secret verification to prevent origin bypass & IP header spoofing.
     * 3. API User-Agent anti-spoofing on /api/v1/* (excluding third-party webhooks).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $clientIp = $this->resolveClientIp($request);

        // 1. Block known attacker IPs
        $blockedIps = config('security.blocked_ips', []);
        if ($clientIp !== '' && in_array($clientIp, $blockedIps, true)) {
            return $this->deny($request, 'Access denied.');
        }

        // 2. Verify Cloudflare X-Origin-Secret if configured
        $originSecret = (string) config('security.cloudflare_origin_secret', '');
        if ($originSecret !== '') {
            $providedSecret = (string) $request->header('X-Origin-Secret', '');
            if ($providedSecret === '' || !hash_equals($originSecret, $providedSecret)) {
                return $this->deny($request, 'Direct origin access is not permitted.');
            }
        }

        // 3. Reject browser / spoofed / automated clients on /api/v1/* (excluding webhooks & payment callbacks)
        $path = '/' . ltrim($request->path(), '/');
        if (str_starts_with($path, '/api/v1/') && !$this->isWebhookOrCallback($path)) {
            $ua = trim((string) $request->userAgent());
            if ($ua === '') {
                return $this->deny($request, 'Invalid client.');
            }

            foreach (config('security.blocked_api_user_agents', []) as $blockedUa) {
                if ($blockedUa !== '' && stripos($ua, $blockedUa) !== false) {
                    return $this->deny($request, 'Invalid client.');
                }
            }

            if ($this->hasBrowserHeaders($request)) {
                return $this->deny($request, 'Invalid client.');
            }
        }

        return $next($request);
    }

    private function resolveClientIp(Request $request): string
    {
        $cfIp = trim((string) $request->header('CF-Connecting-IP', ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }

        return (string) $request->ip();
    }

    private function isWebhookOrCallback(string $path): bool
    {
        return str_starts_with($path, '/api/v1/webhooks/')
            || str_contains($path, 'webhook')
            || str_contains($path, '-atm-payment');
    }

    private function hasBrowserHeaders(Request $request): bool
    {
        foreach (['Sec-Fetch-Site', 'Sec-Fetch-Mode', 'Sec-Fetch-Dest', 'Sec-Ch-Ua', 'Origin', 'Referer'] as $header) {
            if ($request->headers->has($header)) {
                return true;
            }
        }

        return false;
    }

    private function deny(Request $request, string $message): Response
    {
        if ($request->expectsJson() || str_starts_with('/' . ltrim($request->path(), '/'), '/api/')) {
            return response()->json([
                'success' => false,
                'message' => $message,
            ], 403);
        }

        return response($message, 403);
    }
}
