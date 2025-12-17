<?php

use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\TelegramInboxController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/telegram', [TelegramWebhookController::class, 'handle']);
Route::get('/telegram/messages', [TelegramInboxController::class, 'messages']);
