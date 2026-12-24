<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AuditRequestResponseMiddleware
{
    private const REDACTED_HEADERS = [
        'authorization',
        'cookie',
        'x-csrf-token',
        'x-xsrf-token',
        'php-auth-pw',
        'x-api-key',
    ];

    private const REDACTED_FIELDS = [
        'password',
        'password_confirmation',
        'current_password',
        'transaction_pin',
        'pin',
        'old_pin',
        'otp',
        'code',
        'bvn',
        'nin',
        'cvv',
        'card_number',
        'card_pan',
        'access_token',
        'token',
        'secret',
        'secret_key',
    ];

    public function handle(Request $request, Closure $next)
    {
        $startedAt = microtime(true);
        $response = $next($request);

        try {
            $durationMs = round((microtime(true) - $startedAt) * 1000, 2);

            $headers = [];
            foreach ($request->headers->all() as $name => $values) {
                $lower = strtolower((string) $name);
                $headers[$name] = in_array($lower, self::REDACTED_HEADERS, true)
                    ? ['[REDACTED]']
                    : $values;
            }

            $input = $this->redactRecursive($request->except(['id_image', 'user_photo', 'proof', 'attachment', 'image', 'id_card', 'cac', 'nepa_bill']));

            $responseBody = null;
            $contentType = (string) $response->headers->get('Content-Type', '');
            if (str_contains(strtolower($contentType), 'application/json') || str_contains(strtolower($contentType), 'text/plain')) {
                $rawContent = $response->getContent();
                if (is_string($rawContent)) {
                    $decoded = json_decode($rawContent, true);
                    if (is_array($decoded)) {
                        $responseBody = mb_substr(json_encode($this->redactRecursive($decoded)), 0, 1500);
                    } else {
                        $responseBody = mb_substr($rawContent, 0, 1500);
                    }
                }
            }

            Log::channel('security_traffic')->info('http_request', [
                'request_id'       => $request->attributes->get('request_id'),
                'ip'               => $request->ip(),
                'cf_connecting_ip' => $request->header('CF-Connecting-IP'),
                'method'           => $request->method(),
                'path'             => '/' . ltrim($request->path(), '/'),
                'query'            => $request->query(),
                'user_id'          => Auth::guard('api')->id() ?? Auth::guard('web')->id(),
                'admin_id'         => Auth::guard('admin')->id(),
                'headers'          => $headers,
                'payload'          => $input,
                'status'           => $response->getStatusCode(),
                'duration_ms'      => $durationMs,
                'response'         => $responseBody,
            ]);
        } catch (\Throwable $e) {
            // Never let audit logging break live traffic
        }

        return $response;
    }

    private function redactRecursive($data)
    {
        if (!is_array($data)) {
            return is_string($data) ? mb_substr($data, 0, 500) : $data;
        }

        $out = [];
        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            if (in_array($lower, self::REDACTED_FIELDS, true)) {
                $out[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $out[$key] = $this->redactRecursive($value);
            } elseif (is_string($value)) {
                $out[$key] = mb_substr($value, 0, 500);
            } else {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
