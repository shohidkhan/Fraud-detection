

<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\Contact\ContactController;


Route::post("/contact", [ContactController::class, "store"]);
