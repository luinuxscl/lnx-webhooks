<?php

use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Luinuxscl\LnxWebhooks\Http\ReceiveWebhookController;

Route::post('webhooks/in/{source:slug}', ReceiveWebhookController::class)
    ->middleware([SubstituteBindings::class, 'throttle:60,1'])
    ->name('lnx-webhooks.receive');
