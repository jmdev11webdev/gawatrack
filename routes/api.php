<?php

use App\Http\Controllers\PayMongoWebhookController;
use App\Http\Middleware\VerifyPayMongoSignature;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/paymongo', PayMongoWebhookController::class)
    ->middleware(['throttle:paymongo-webhook', VerifyPayMongoSignature::class])
    ->name('webhooks.paymongo');
