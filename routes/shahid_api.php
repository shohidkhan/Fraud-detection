

<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StripeWebhookController;
use App\Http\Controllers\Api\Contact\ContactController;
use App\Http\Controllers\Api\Scan\EmailScanningController;
use App\Http\Controllers\Api\Scan\FraudDetectionController;
use App\Http\Controllers\Api\Subscription\SubscriptionController;

Route::middleware(['jwt.verify'])->group(function () {
   Route::post("/contact", [ContactController::class, "store"]);

   // Fraud Detection Routes for files
   Route::controller(FraudDetectionController::class)->group(function(){
       Route::post("/scan-file",  "scanFile");
       Route::post("/scan-url", "scanUrl")->middleware('subscribed');
       Route::get("/all-scanned",'index');
   });

   Route::controller(EmailScanningController::class)->group(function(){
       Route::post("/scan-email", "scanEmail");
   });

   Route::controller(SubscriptionController::class)->group(function(){
        // Route::get('/client_secret','clientSecret');
        // Route::post('/subscription','subscription');

        Route::post('/create-checkout-session','createCheckoutSession')->middleware('subscribed');
        Route::get('/cancel-subscription','cancelSubscription')->middleware('subscribed');
        Route::get('/success','SuccessPayment');
        Route::get('/cancel','CancelPayment');
        Route::get('/suggested','suggested');
        Route::post('/free-trial','freeTrialSubscription');
        Route::post('/stripe/webhook', [StripeWebhookController::class, 'handleWebhook']);

   });
});
