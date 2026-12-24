<?php

use AlignEx\Laravel\Http\Controllers\ResultWebhookController;
use Illuminate\Support\Facades\Route;

$webhookPath = ltrim((string) config('alignex.webhook_path', 'api/alignex/webhooks/results'), '/');
$webhookRateLimit = max(1, (int) config('alignex.webhook_rate_limit', 1200));

Route::middleware("throttle:$webhookRateLimit,1")
    ->post($webhookPath, ResultWebhookController::class)
    ->name('alignex.webhooks.results');
