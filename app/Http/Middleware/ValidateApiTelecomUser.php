<?php

namespace App\Http\Middleware;

use Closure;
use Auth;
use Illuminate\Support\Facades\Hash;

class ValidateApiTelecomUser
{

    public function handle($request, Closure $next)
    {
        if (!$request->bearerToken()) {
            return $next($request);
        }


        return $this->validateToken($request, $next);
    }

    private function validateToken($request, Closure $next)
    {
        try {
            Auth::shouldUse('api');
            $user = Auth::user();
            if (!$user) {
                return response()->json(['success' => false, 'message' => 'Login Expire Kindly Relogin'], 401);
            }

            $ismart = $request->header('ismart');
            if ($ismart !== 'app' && $ismart !== 'api') {
                return response()->json(['success' => false, 'message' => 'ismart header field is required.'], 403);
            }

            if ($ismart !== 'app' && (!$user->level || $user->level->enable_api == '0')) {
                return response()->json(['success' => false, 'message' => 'Use of api not allow'], 403);
            }
        } catch (\Throwable $th) {
            return response()->json(['success' => false, 'message' => 'Login Expire Kindly Relogin'], 401);
        }

        return $next($request);
    }
}
