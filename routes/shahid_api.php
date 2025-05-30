

<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Contact\ContactController;




Route::middleware(['jwt.verify'])->group(function () {
   Route::post("/contact", [ContactController::class, "store"]);
});
