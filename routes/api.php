<?php

use App\Http\Controllers\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Payment Gateway Webhook Endpoints (Midtrans, Xendit)
|
*/

Route::post('webhooks/payment/{gateway}', [PaymentWebhookController::class, 'handle'])
    // Per IP. A gateway that hits the limit sends the notification again later.
    ->middleware('throttle:120,1')
    ->name('api.webhooks.payment');
