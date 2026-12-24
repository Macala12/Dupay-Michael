<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Closure;

class Cors {
        /**
         * Handle an incoming request.
         *
         * @param  \Illuminate\Http\Request  $request
         * @param  \Closure  $next
         * @return mixed
         */
        public function handle($request, Closure $next) {
            $response = $next($request);
            $origin = (string) $request->headers->get('Origin', '');
            $allowedOrigins = config('cors.allowed_origins', []);

            if ($origin !== '' && (in_array('*', $allowedOrigins, true) || in_array($origin, $allowedOrigins, true))) {
                $response->headers->set('Access-Control-Allow-Origin', $origin);
                $response->headers->set('Vary', 'Origin');
            }

            return $response
              ->header('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS')
              ->header('Access-Control-Allow-Headers', 'Origin, Content-Type, Accept, Authorization, X-Request-With, Idempotency-Key, X-Device-ID, ismart');
        }
    }