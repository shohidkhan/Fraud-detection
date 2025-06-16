<?php

namespace App\Http\Middleware;

use App\Models\Plan;
use App\Traits\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Laravel\Cashier\Subscription;
use Symfony\Component\HttpFoundation\Response;

class IsEnterpriseUser
{
    use ApiResponse;
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {

        $lateSubscription=Subscription::where('user_id',auth()->user()->id)->latest()->first();
        if(!$lateSubscription){
            return $this->error([],'You did not purchase our any subscription plan.',422);
        }
        $plan=Plan::where('price_id',$lateSubscription->stripe_price)->first();

        if($plan->slug != 'enterprise'){
            return $this->error([],'You do not have right access ',422);
        }
        return $next($request);
    }
}
