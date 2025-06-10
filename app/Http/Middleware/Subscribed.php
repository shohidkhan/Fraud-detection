<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class Subscribed
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next):Response
    {
        // if (!$request->user()?->subscribed()) {

        //     return response()->json([
        //         'message' => 'You must subscribe to access this resource.',
        //     ], 403);

        // }
        return $next($request);
    }
}
