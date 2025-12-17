<?php

namespace App\Http\Controllers;

use App\Services\TelegramWebhookService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

class TelegramFileController extends Controller
{
    public function __construct(private TelegramWebhookService $service)
    {
    }

    public function show(string $fileId)
    {
        $file = $this->service->resolveFile($fileId);
        $url = $file['url'] ?? null;
        if (!$url) {
            abort(404, 'File not found');
        }

        try {
            $response = Http::withOptions(['stream' => true])->get($url);
            if (!$response->ok()) {
                abort(404, 'File not found');
            }

            $contentType = $response->header('Content-Type', 'application/octet-stream');

            return new Response(
                $response->body(),
                200,
                ['Content-Type' => $contentType]
            );
        } catch (\Throwable) {
            abort(404, 'File not found');
        }
    }
}
