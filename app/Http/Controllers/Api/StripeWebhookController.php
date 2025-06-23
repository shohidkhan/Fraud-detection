<?php

namespace App\Http\Controllers\Api;

use Exception;
use Carbon\Carbon;
use Stripe\Stripe;
use Stripe\Webhook;
use App\Models\Plan;
use App\Models\User;
use App\Models\FraudCount;
use Illuminate\Http\Request;
use Laravel\Cashier\Subscription;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Laravel\Cashier\SubscriptionItem;
use Stripe\Subscription as StripeSubscription;

class StripeWebhookController extends Controller
{
    public function handleWebhook(Request $request){

        $webHookSecret = config('services.stripe.webhook_secret');

        $payload=$request->getContent();
        $signature_header=$request->server('HTTP_STRIPE_SIGNATURE');

        try{
           $event=Webhook::constructEvent($payload,$signature_header,$webHookSecret);
        }catch(Exception $e){
            Log::error('Stripe Webhook error: ' . $e->getMessage());
            return response('Invalid signature', 400);
        }
         Log::info('Stripe Webhook event received:', ['type' => $event->type, 'payload' => $event]);

        if( $event->type == 'checkout.session.completed'){


            $session=$event->data->object;
            Log::info('Checkout Session Completed:', ['session' => $session]);

            // Get the customer from the session
            $customerId = $session->customer;
            // Find user by Stripe customer ID
            $user = User::where('stripe_id', $customerId)->first();

            if ($user) {
                if($session->amount_total == 0){
                    Log::info('User found for Stripe Customer ID:', ['user_id' => $user->id,'trial_used'=>'yes']);
                    $EndTime=Carbon::now()->addDays(7);
                    // Save to user
                    $user->trial_ends_at = $EndTime;
                    $user->trial_used = true;
                    $user->save();

                    $stripePriceId = $session->metadata->price_id ?? null;
                    // Find plan in your local DB
                    $plan = Plan::where('price_id', $stripePriceId)->first();
                    if ($plan) {
                        // Insert into fraud_counts table
                        FraudCount::updateOrCreate([
                            'user_id'          => $user->id,
                            'plan_id'          => $plan->id
                        ]);
                    }
                }else{
                    $stripePriceId = $session->metadata->price_id ?? null;
                    $user_id = $session->metadata->user_id ?? null;
                    $type = $session->metadata->type ?? null;
                    $stripeSubscriptionId = $session->subscription ?? null;
                    $product_id= $session->metadata->product_id ?? null;
                    Stripe::setApiKey(config('services.stripe.stripe_secret'));
                     // Fetch subscription details from Stripe
                    $StripeSubscription = StripeSubscription::retrieve($stripeSubscriptionId);
                    $items = $StripeSubscription->items->data;


                    $localSubscription=Subscription::create([
                        'user_id' => $user->id,
                        'type'=>$type,
                        'stripe_id'=>$stripeSubscriptionId,
                        'stripe_status'=>'active',
                        'stripe_price'=>$stripePriceId,
                        'quantity'=>1,
                    ]);

                    $user=User::find($user_id);
                    foreach($items as $item){
                        $subscriptionItemId = $item->id;
                        // Save or update in your local subscription_items table
                        SubscriptionItem::create(
                            [
                                'subscription_id' => $localSubscription->id,
                                'stripe_price' => $stripePriceId,
                                'stripe_id' => $subscriptionItemId,
                                'stripe_product'=>$product_id,
                                'quantity'=>1
                            ]
                        );
                    }
                    $plan = Plan::where('price_id', $stripePriceId)->first();
                    Log::info('User found for Stripe Customer ID:', ['plan' => $plan,'subscription' => $localSubscription, 'user_id' => $user->id]);
                    if ($plan) {
                        // Insert into fraud_counts table
                        FraudCount::updateOrCreate([
                            'user_id'          => $user->id,
                            'plan_id'          => $plan->id
                        ]);
                    }

                    if($user->trial_ends_at){
                         $user->forceFill([
                            'trial_ends_at' => null,
                        ])->save();
                    }

                }

                // // Find the local subscription record (in your subscriptions table)
                // $subscription = $user->subscriptions()
                //                      ->where('stripe_id', $subscriptionId)
                //                      ->first();
            }
        }

        return response('Webhook handled', 200);
    }
}
