<?php

namespace App\Http\Controllers;

use App\Services\TelegramWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TelegramWebhookController extends Controller
{
    public function __construct(private TelegramWebhookService $service)
    {
    }

    public function handle(Request $request): JsonResponse
    {
        $secret = $this->service->getTelegramSecret();
        $token = $this->service->getTelegramToken();
        if (!$secret || !$token) {
            abort(500, 'Telegram credentials are not configured.');
        }

        if ($request->header('X-Telegram-Bot-Api-Secret-Token') !== $secret) {
            abort(403);
        }

        $update = $request->all();

        $this->service->storeUpdate($update);

        Log::info('telegram_webhook', $update);

        return response()->json(['ok' => true]);
    }
}
