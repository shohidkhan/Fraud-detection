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
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Log;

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
                    $currentTime=Carbon::now();
                    $trialEndsAt = Carbon::createFromTimestamp($currentTime);
                    // Save to user
                    $user->trial_ends_at = $trialEndsAt;
                    $user->trial_used = true;
                    $user->save();
                }

                // // Find the local subscription record (in your subscriptions table)
                // $subscription = $user->subscriptions()
                //                      ->where('stripe_id', $subscriptionId)
                //                      ->first();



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
            }
        }

        return response('Webhook handled', 200);
    }
}
