<?php

namespace App\Http\Middleware;

use App\Models\FraudCount;
use Closure;
use App\Models\Plan;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class Subscribed
{
    use ApiResponse;
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next):Response
    {


        $user = $request->user();
        // return response($user->enterpriseUser->subscriptions()->latest()->first()->canceled());


        // return response()->json("ok");

        // return response($request->user()->onTrial());
        if($request->user()->onTrial() || $user->role == 'admin'){
            //  return response()->json($user);
            return $next($request);
        }else{
            // return response()->json($user);
            $currentSubscription = $user->enterpriseUser ? $user->enterpriseUser->subscriptions()->latest()->first() : $request->user()->subscriptions()->latest()->first();
            if(!$request->user()->onTrial() || !$currentSubscription){
                return $this->error([], 'You must subscribe to access this resource. or You may use 7 days trial period.', 403);
            }

            $plan = Plan::where('price_id', $currentSubscription->stripe_price)->first();
            $subscription = $user->enterpriseUser ? $user->enterpriseUser->subscription($plan->slug) : $request->user()?->subscription($plan->slug);

            if (!$currentSubscription) {
                // No subscription exists — check user trial
                if (! $request->user()->onTrial()) {
                    return $this->error([], 'You must subscribe to access this resource. or Your trial period expired. Please purchase our plan to continue', 422);
                }
            } else {
                // Subscription exists — check its state
                if ($currentSubscription->ended()) {
                    return $this->error([], 'Your subscription has expired.', 422);
                }

                if ($currentSubscription->canceled() && ! $currentSubscription->onGracePeriod()) {
                    return $this->error([], 'Your subscription is cancelled.', 422);
                }

                if (! $currentSubscription->active()) {
                    return $this->error([], 'Your subscription is not active.', 422);
                }
            }

            return $next($request);
        }




    }
}
