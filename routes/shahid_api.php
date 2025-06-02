

<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Contact\ContactController;
use App\Http\Controllers\Api\Scan\EmailScanningController;
use App\Http\Controllers\Api\Scan\FraudDetectionController;

Route::middleware(['jwt.verify'])->group(function () {
   Route::post("/contact", [ContactController::class, "store"]);

   // Fraud Detection Routes for files
   Route::controller(FraudDetectionController::class)->group(function(){
       Route::post("/scan-file",  "scanFile");
       Route::post("/scan-url", "scanUrl");
       Route::get("/all-scanned",'index');
   });

   Route::controller(EmailScanningController::class)->group(function(){
       Route::post("/scan-email", "scanEmail");
   });
});
