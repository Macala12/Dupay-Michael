<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class VerifySafeHavenWebhook
{
    /**
     * Ensure SafeHaven webhook requests come from an allowed SafeHaven IP/CIDR
     * or forward-confirmed reverse DNS (FCrDNS) domain when configured.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $allowedIps = config('security.safehaven_webhook_allowed_ips', []);
        $allowedDomains = config('security.safehaven_webhook_allowed_domains', []);

        // If neither is configured yet, allow through (API verification still protects funds).
        if (empty($allowedIps) && empty($allowedDomains)) {
            return $next($request);
        }

        $clientIp = $this->resolveClientIp($request);

        if (!empty($allowedIps) && $clientIp !== '' && IpUtils::checkIp($clientIp, $allowedIps)) {
            return $next($request);
        }

        if (!empty($allowedDomains) && $clientIp !== '' && $this->matchesConfirmedDomain($clientIp, $allowedDomains)) {
            return $next($request);
        }

        Log::warning('Rejected SafeHaven webhook from unauthorized source', [
            'ip' => $clientIp,
            'host' => $request->getHost(),
        ]);

        return response()->json([
            'status' => 'failed',
            'message' => 'Unauthorized webhook source.',
        ], 403);
    }

    private function resolveClientIp(Request $request): string
    {
        $cfIp = trim((string) $request->header('CF-Connecting-IP', ''));
        if ($cfIp !== '' && filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }

        return (string) $request->ip();
    }

    private function matchesConfirmedDomain(string $ip, array $allowedDomains): bool
    {
        $ptr = @gethostbyaddr($ip);
        if (!$ptr || $ptr === $ip) {
            return false;
        }

        $ptrLower = strtolower(rtrim($ptr, '.'));
        $domainMatches = false;
        foreach ($allowedDomains as $domain) {
            $domain = ltrim(strtolower($domain), '.');
            if ($domain !== '' && ($ptrLower === $domain || str_ends_with($ptrLower, '.' . $domain))) {
                $domainMatches = true;
                break;
            }
        }

        if (!$domainMatches) {
            return false;
        }

        // Forward-confirm DNS so spoofed PTR records cannot bypass the check.
        $resolvedIps = @gethostbynamel($ptrLower);
        return is_array($resolvedIps) && in_array($ip, $resolvedIps, true);
    }
}
