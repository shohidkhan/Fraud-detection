<?php

namespace App\Http\Controllers\Api\Subscription;

use Exception;
use Stripe\Stripe;
use App\Models\Plan;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Stripe\Checkout\Session;
use Laravel\Cashier\Checkout;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Models\FraudCount;
use Carbon\Carbon;
use Illuminate\Support\Facades\Validator;
use Laravel\Cashier\Subscription;
use Stripe\Product;

class SubscriptionController extends Controller
{
    use ApiResponse;



    public function createCheckoutSession(Request $request){
        $validator = Validator::make($request->all(), [
            'slug' => 'required',
            'success_redirect_url' => 'required|string',
            'cancel_redirect_url' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->error([],$validator->errors()->first(),422);
        }

        $plan = Plan::where('slug', $request->slug)->first();

        Stripe::setApiKey(config('services.stripe.stripe_secret'));


        $currentSubscription = $request->user()->subscriptions()->latest()->first();

        if($currentSubscription && ($currentSubscription->active() || $currentSubscription->onGracePeriod())){
            $checkout = $request->user()
            ->newSubscription($plan->slug, $plan->price_id)
            ->checkout([
                'success_url' => $request->success_redirect_url,
                'cancel_url' => $request->cancel_redirect_url,
                 'metadata' => [
                    'price_id' => $plan->price_id,
                    'type'=>$plan->slug,
                    'product_id'=>$plan->product_id
                ],
            ]);
            return $this->success($checkout->url,'make payment',200);
        }

        $checkout = $request->user()
            ->newSubscription($plan->slug, $plan->price_id)
            ->checkout([
                'success_url' => $request->success_redirect_url,
                'cancel_url' => $request->cancel_redirect_url,
                 'metadata' => [
                    'price_id' => $plan->price_id,
                    'type'=>$plan->slug,
                    'product_id'=>$plan->product_id
                ],
            ]);
        return $this->success($checkout->url,'make payment',200);
    }

    public function SuccessPayment(){
        return "success";
    }
    public function CancelPayment(){
        return "cancel";
    }

    public function suggested(){
        return "Purchase our plan please";
    }


    public function cancelSubscription(Request $request)
        {
            $subscription = $request->user()->subscriptions()->latest()->first();
            $isCanceled=false;
            if (!$subscription) {
                return $this->error([], 'No active subscription found.', 404);
            }

            if ($subscription->canceled()) {
                $isCanceled=true;
                $subscriptionData=[
                    'subscription'=>$subscription,
                    'isCanceled'=>$isCanceled
                ];
                return $this->error($subscriptionData, 'You have already canceled this subscription.', 422);
            }

            $subscription->cancel();

            return $this->success(
                $subscription,
                "Your subscription has been cancelled.",
                200
            );
    }

   public function freeTrialSubscription(Request $request){
        $validator = Validator::make($request->all(), [
            'success_redirect_url' => 'required|string',
            'cancel_redirect_url' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->error([], $validator->errors()->first(), 422);
        }

        $user = auth()->user();


        // return $user;

        if (!$user) {
            return $this->error([], 'User not authenticated.', 401);
        }

        $plan = Plan::where('slug', 'free')->first();

        $isSubscribed = $user->subscriptions()->get();

        if ($isSubscribed->isNotEmpty()) {
            return $this->error([], 'You can not use free trial. To continue please upgrade your plan.');
        }

        if ($user->trial_used) {
            $isTrialUsed = [
                'isTrialUsed' => true
            ];
            return $this->error($isTrialUsed, 'You have already used your free trial. Please purchase a plan to continue.', 422);
        }

        Stripe::setApiKey(config('services.stripe.stripe_secret'));

        $checkout = $user // ✅ use $user directly
            ->newSubscription($plan->slug, $plan->price_id)
            ->trialDays(7)
            ->checkout([
                'success_url' => $request->success_redirect_url,
                'cancel_url' => $request->cancel_redirect_url,
                'metadata' => [
                    'price_id' => $plan->price_id,
                    'type' => $plan->slug,
                    'product_id' => $plan->product_id
                ],
            ]);

        return $this->success($checkout->url, 'make payment', 200);
    }


    public function subscriptionDetails(Request $request){

        $user = auth()->user()->enterpriseUser ?? auth()->user();

        // return $user->subscriptions()->get();
        // return $user->onTrial();

        if ($user->subscriptions()->active()->count() > 0) {
            // User has an active paid subscription
            $userSubscription = Subscription::where('user_id', $user->enterpriseUser ? $user->enterpriseUser->id : $user->id)->latest()->first();

            $plan = Plan::where('price_id', $userSubscription->stripe_price)->first();
            Stripe::setApiKey(config('services.stripe.stripe_secret'));
            $product = Product::retrieve($plan->product_id);

            $subscription = $user->enterpriseUser ? $user->enterpriseUser->subscription($plan->slug) : $user->subscription($plan->slug);

            $isSubscriptionActive = false;
            $currentPeriodEnd = false;

            if ($subscription->active()) {
                $stripeSubscription = $subscription->asStripeSubscription();
                $currentPeriodEnd = Carbon::createFromTimestamp($stripeSubscription->current_period_end)
                    ->format('D, F d, Y, g:i A');
                $isSubscriptionActive = true;
            } elseif ($subscription->onGracePeriod()) {
                $stripeSubscription = $subscription->asStripeSubscription();
                $currentPeriodEnd = Carbon::createFromTimestamp($stripeSubscription->current_period_end)
                    ->format('D, F d, Y, g:i A');
                $isSubscriptionActive = false;
            }

            $invoices = $user->invoices();

                $invoiceData = [];

                foreach ($invoices as $invoice) {
                    Stripe::setApiKey(config('services.stripe.stripe_secret'));
                    $stripeInvoice = \Stripe\Invoice::retrieve($invoice->id);

                // Get Payment Intent ID (for payment method & transaction ID)

                $invoicePlan = Plan::where('price_id', $stripeInvoice->lines->data[0]->price->id ?? '')->first();
                $planName = $invoicePlan ? $invoicePlan->slug : 'Unknown Plan';

                // return $planName;
                // return $paymentIntentId;
                    $invoiceData[] = [
                        'id' => $invoice->id,
                        'total' => $invoice->total(), // formatted total with currency
                        'date' => $invoice->date()->toFormattedDateString(),
                        'paid' => $invoice->paid ? 'Yes' : 'No',
                        'download_url' => $stripeInvoice->hosted_invoice_url, // PDF link
                        'plan'=>$planName,
                    ];
                }

                // return response()->json([
                //     'invoices' => $invoiceData
                // ]);

            $userRole = $user->role;

            $userSubscriptionDetails = [
                'description' => $product->description ?? '',
                'plan' => $plan->name,
                'isSubscriptionActive' => $isSubscriptionActive,
                'expire_date' => $currentPeriodEnd,
                'userRole' => $userRole,
                'invoices'=>$invoiceData,
            ];
        } elseif ($user->onTrial()) {
            // Still on trial and no paid subscription
            $isSubscriptionActive = false;
            $currentPeriodEnd = Carbon::parse($user->trial_ends_at)->format('D, F d, Y, g:i A');
             $invoices = $user->invoices();

                $invoiceData = [];

                foreach ($invoices as $invoice) {
                    Stripe::setApiKey(config('services.stripe.stripe_secret'));
                    $stripeInvoice = \Stripe\Invoice::retrieve($invoice->id);

                // Get Payment Intent ID (for payment method & transaction ID)

                $plan = Plan::where('price_id', $stripeInvoice->lines->data[0]->price->id ?? '')->first();
                $planName = $plan ? $plan->slug : 'Unknown Plan';

                // return $planName;
                // return $paymentIntentId;
                    $invoiceData[] = [
                        'id' => $invoice->id,
                        'total' => $invoice->total(), // formatted total with currency
                        'date' => $invoice->date()->toFormattedDateString(),
                        'paid' => $invoice->paid ? 'Yes' : 'No',
                        'download_url' => $stripeInvoice->hosted_invoice_url, // PDF link
                        'plan'=>$planName,
                    ];
                }
            $userSubscriptionDetails = [
                'description' => '',
                'plan' => 'Free Trial',
                'isSubscriptionActive' => $isSubscriptionActive,
                'expire_date' => $currentPeriodEnd,
                'userRole' => $user->role,
                'invoices'=>$invoiceData,
            ];
        } else {
            // No trial and no subscription
            $userSubscriptionDetails = [
                'description' => '',
                'plan' => 'No Plan',
                'isSubscriptionActive' => false,
                'expire_date' => null,
                'userRole' => $user->role
            ];
        }

        return $userSubscriptionDetails;

    }



}

