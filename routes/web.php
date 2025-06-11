<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\StripeWebhookController;

require __DIR__.'/auth.php';

Route::post('/stripe/webhook', [StripeWebhookController::class, 'handleWebhook']);
