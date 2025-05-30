<?php

namespace App\Http\Middleware;

use Closure;
use App\Models\UserToken;
use Illuminate\Http\Request;
use Tymon\JWTAuth\Facades\JWTAuth;
use Symfony\Component\HttpFoundation\Response;

class PreventMultiBrowserLogin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
         $user = auth()->user();
         $token = JWTAuth::getToken()->get();
        //  return response()->json(['token'=>$token],200);

        if (!$user || !$token) {
            return response()->json(['message' => 'Unauthorized'], 401);
        }

        $storedToken = UserToken::where('user_id', $user->id)->value('token');

        if ($storedToken !== $token) {
            JWTAuth::invalidate($storedToken);
            return response()->json(['message' => 'You have been logged out from this device.'], 401);
        }

        return $next($request);
    }
}
