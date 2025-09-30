<?php

use App\Http\Controllers\Api\Admin\AdminDashboardController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StripeWebhookController;
use App\Http\Controllers\Api\Contact\ContactController;
use App\Http\Controllers\Api\EnterpriseUserController;
use App\Http\Controllers\Api\Scan\EmailScanningController;
use App\Http\Controllers\Api\Scan\FraudDetectionController;
use App\Http\Controllers\Api\Subscription\SubscriptionController;

Route::middleware(['jwt.verify'])->group(function () {

    Route::middleware(['admin'])->group(function(){
        Route::get("/admin/dashboard",[AdminDashboardController::class,'index']);
    });
   // Fraud Detection Routes for files
   Route::controller(FraudDetectionController::class)->group(function(){
       Route::post("/scan-file",  "scanFile")->middleware('subscribed');
       Route::post("/scan-url", "scanUrl")->middleware('subscribed');
       Route::get("/all-scanned",'index')->middleware('subscribed');
       Route::get('/scanned_files','getScannedFiles')->middleware('subscribed');
       Route::get('/scanned_url','getScannedUrls')->middleware('subscribed');
       Route::post('/delete_scanned/{id}','deleteScanned')->middleware('subscribed');
   });

   Route::controller(EmailScanningController::class)->group(function(){
       Route::post("/scan-email", "scanEmail")->middleware('subscribed');
   });

   Route::controller(SubscriptionController::class)->group(function(){
        // Route::get('/client_secret','clientSecret');
        // Route::post('/subscription','subscription');
        Route::post('/create-checkout-session','createCheckoutSession')->middleware('jwt.verify',);
        Route::get('/cancel-subscription','cancelSubscription')->middleware(['subscribed']);
        Route::get('/success','SuccessPayment');
        Route::get('/suggested','suggested');
        Route::get('/cancel','CancelPayment');

        Route::post('/free-trial','freeTrialSubscription');
        Route::get('/current-subscription-details','subscriptionDetails')->middleware('subscribed');

        // Route::get('/download-invoice/{invoiceId}', function ($invoiceId) {
        //     return auth()->user()->downloadInvoice($invoiceId, [
        //         'vendor'  => 'Your Company Name',
        //         'product' => 'Subscription Plan Name',
        //     ]);
        // });

   });

   // ->middleware(['enterpriseUser','subscribed'])
   Route::controller(EnterpriseUserController::class)->middleware(['enterpriseUser','subscribed'])->group(function(){
       Route::post('/enterprise-user-create','userCreate');
       Route::get('/enterprise_user_list','userList');
       Route::post('/enterprise_user_delete/{id}','userDelete');
    });



});
Route::post('/stripe/webhook', [StripeWebhookController::class, 'handleWebhook']);
Route::post("/contact", [ContactController::class, "store"]);

