<?php

namespace App\Http\Controllers;

use App\Services\TelegramWebhookService;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class TelegramInboxController extends Controller
{
    public function __construct(private TelegramWebhookService $service)
    {
    }

    public function index(Request $request): View
    {
        $threads = $this->service->getThreads();
        $selectedChatId = $request->query('chat_id');

        if ($selectedChatId && $threads->has($selectedChatId)) {
            $threads = collect([$selectedChatId => $threads->get($selectedChatId)]);
        }

        return view('telegram.inbox', [
            'threads' => $threads,
            'allThreads' => $this->service->getThreads(),
            'selectedChatId' => $selectedChatId,
        ]);
    }

    public function messages(Request $request): JsonResponse
    {
        $threads = $this->service->getThreads();
        $selectedChatId = $request->query('chat_id');

        if ($selectedChatId && $threads->has($selectedChatId)) {
            $threads = collect([$selectedChatId => $threads->get($selectedChatId)]);
        }

        $html = view('telegram.partials.threads', ['threads' => $threads])->render();

        return response()->json(['html' => $html]);
    }
}
