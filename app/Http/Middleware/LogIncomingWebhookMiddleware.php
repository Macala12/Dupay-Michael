<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LogIncomingWebhookMiddleware
{
    /**
     * Capture incoming webhook requests to storage/logs/webhooks-YYYY-MM-DD.log
     * before any downstream middleware or controller sends a response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $path = '/' . ltrim($request->path(), '/');

        if ($this->isWebhookPath($path)) {
            try {
                $headers = $request->headers->all();
                foreach (['authorization', 'cookie', 'x-origin-secret'] as $sensitive) {
                    if (isset($headers[$sensitive])) {
                        $headers[$sensitive] = ['[REDACTED]'];
                    }
                }

                $rawBody = (string) $request->getContent();
                if (strlen($rawBody) > 16384) {
                    $rawBody = substr($rawBody, 0, 16384) . '...[TRUNCATED]';
                }

                Log::channel('webhooks')->info('incoming_webhook', [
                    'request_id' => $request->attributes->get('request_id'),
                    'ip' => $request->ip(),
                    'cf_connecting_ip' => $request->header('CF-Connecting-IP'),
                    'method' => $request->method(),
                    'path' => $path,
                    'query' => $request->query(),
                    'headers' => $headers,
                    'payload' => $request->all(),
                    'raw_body' => $rawBody,
                ]);
            } catch (\Throwable $e) {
                // Never let webhook logging break live traffic
            }
        }

        return $next($request);
    }

    private function isWebhookPath(string $path): bool
    {
        $lower = strtolower($path);

        return str_contains($lower, 'webhook') || str_contains($lower, '-atm-payment');
    }
}
