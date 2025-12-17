<?php

namespace App\Services;

use App\Models\TelegramMessage;
use App\Models\ChannelIntegration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;

class TelegramWebhookService
{
    protected ?array $configCache = null;

    public function getTelegramToken(): ?string
    {
        return $this->loadConfig()['token'] ?? null;
    }

    public function getTelegramSecret(): ?string
    {
        return $this->loadConfig()['secret'] ?? null;
    }

    protected function loadConfig(): array
    {
        if ($this->configCache !== null) {
            return $this->configCache;
        }

        $integration = ChannelIntegration::where('channel', 'telegram')
            ->where('active', true)
            ->orderByDesc('id')
            ->first();

        $credentials = $integration ? (json_decode($integration->credentials, true) ?: []) : [];
        $settings = $integration ? ($integration->settings_json ?? []) : [];

        $this->configCache = [
            'token' => $credentials['bot_token'] ?? env('TELEGRAM_BOT_TOKEN'),
            'secret' => $settings['secret_token'] ?? env('TELEGRAM_WEBHOOK_SECRET'),
        ];

        return $this->configCache;
    }

    public function storeUpdate(array $update): void
    {
        $message = $update['message'] ?? $update['channel_post'] ?? null;
        if (!$message) {
            return;
        }

        $chat = $message['chat'] ?? [];
        $from = $message['from'] ?? ($message['sender_chat'] ?? []);
        $text = $message['text'] ?? ($message['caption'] ?? '');
        $updateId = $update['update_id'] ?? null;
        $messageId = $message['message_id'] ?? null;

        if (!$updateId || !isset($chat['id'])) {
            return;
        }

        $enrichedPayload = $update;
        $mediaPayload = null;

        // Detect and download media (photo, animation, video, document, audio, voice, sticker)
        $media = $this->extractMedia($message);
        if ($media) {
            $fileMeta = $this->resolveFile($media['file_id']);
            $fileUrl = $fileMeta['url'] ?? null;
            $filePath = $fileMeta['path'] ?? null;
            $localPath = $this->downloadMedia($media['file_id'], $fileUrl, $filePath, $media['kind']);

            $mediaPayload = array_merge($media, [
                'file_url' => $fileUrl,
                'file_path' => $filePath,
                'local_path' => $localPath,
            ]);

            $enrichedPayload['media'] = $mediaPayload;

            // Backward compatibility for photos
            if ($media['kind'] === 'photo') {
                $enrichedPayload['resolved_photo'] = $mediaPayload;
            }
        }

        TelegramMessage::updateOrCreate(
            ['channel' => 'telegram', 'provider_message_id' => $messageId ?? $updateId],
            [
                'update_id' => $updateId,
                'message_id' => $messageId,
                'chat_id' => (string) $chat['id'],
                'chat_type' => $chat['type'] ?? null,
                'chat_title' => $chat['title'] ?? null,
                'from_id' => isset($from['id']) ? (string) $from['id'] : null,
                'from_username' => $from['username'] ?? null,
                'from_first_name' => $from['first_name'] ?? null,
                'from_last_name' => $from['last_name'] ?? null,
                'direction' => 'in',
                'kind' => ($mediaPayload['kind'] ?? $media['kind'] ?? ($text ? 'text' : null)) ?: 'text',
                'status' => 'received',
                'body' => $text ?: (($mediaPayload['kind'] ?? $media['kind'] ?? null) ? '[' . ($mediaPayload['kind'] ?? $media['kind']) . ']' : null),
                'media' => $mediaPayload ?? $media ?? null,
                'payload' => $enrichedPayload,
            ]
        );
    }

    public function getThreads(int $limitPerChat = 200)
    {
        $messages = TelegramMessage::query()
            ->orderBy('chat_id')
            ->orderByDesc('created_at')
            ->limit($limitPerChat * 10)
            ->get()
            ->groupBy('chat_id')
            ->map(function ($group) use ($limitPerChat) {
                return $group->take($limitPerChat)->sortBy('created_at')->values();
            });

        return $messages;
    }

    public function resolveFile(?string $fileId): array
    {
        if (!$fileId) {
            return ['url' => null, 'path' => null];
        }

        $token = $this->getTelegramToken();
        if (!$token) {
            return ['url' => null, 'path' => null];
        }

        try {
            $resp = Http::get("https://api.telegram.org/bot{$token}/getFile", [
                'file_id' => $fileId,
            ]);

            if ($resp->ok() && ($path = $resp->json('result.file_path'))) {
                return [
                    'url' => "https://api.telegram.org/file/bot{$token}/{$path}",
                    'path' => $path,
                ];
            }
        } catch (\Throwable) {
            // swallow errors; return null
        }

        return ['url' => null, 'path' => null];
    }

    protected function downloadMedia(?string $fileId, ?string $url, ?string $filePath, string $kind): ?string
    {
        if (!$fileId || !$url) {
            return null;
        }

        try {
            $response = Http::get($url);
            if (!$response->ok()) {
                return null;
            }

            $ext = pathinfo($filePath ?? '', PATHINFO_EXTENSION);
            if (!$ext) {
                $ext = match ($kind) {
                    'photo' => 'jpg',
                    'animation' => 'mp4',
                    'video' => 'mp4',
                    'document' => 'bin',
                    'audio' => 'mp3',
                    'voice' => 'ogg',
                    'sticker' => 'webp',
                    default => 'bin',
                };
            }

            $filename = "{$fileId}.{$ext}";
            $dir = public_path('media');

            if (!File::isDirectory($dir)) {
                File::makeDirectory($dir, 0755, true);
            }

            File::put($dir . DIRECTORY_SEPARATOR . $filename, $response->body());

            return '/media/' . $filename;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
    * Extract the first media file from the message.
    */
    protected function extractMedia(array $message): ?array
    {
        // Photo: choose largest
        if (!empty($message['photo']) && is_array($message['photo'])) {
            $largestPhoto = collect($message['photo'])->sortBy(function ($p) {
                return ($p['width'] ?? 0) * ($p['height'] ?? 0);
            })->last();

            return [
                'kind' => 'photo',
                'file_id' => $largestPhoto['file_id'] ?? null,
                'sizes' => $message['photo'],
            ];
        }

        // Animation (GIF/MP4)
        if (!empty($message['animation']['file_id'])) {
            return [
                'kind' => 'animation',
                'file_id' => $message['animation']['file_id'],
            ];
        }

        // Video
        if (!empty($message['video']['file_id'])) {
            return [
                'kind' => 'video',
                'file_id' => $message['video']['file_id'],
            ];
        }

        // Document (generic files)
        if (!empty($message['document']['file_id'])) {
            return [
                'kind' => 'document',
                'file_id' => $message['document']['file_id'],
                'file_name' => $message['document']['file_name'] ?? null,
            ];
        }

        // Audio
        if (!empty($message['audio']['file_id'])) {
            return [
                'kind' => 'audio',
                'file_id' => $message['audio']['file_id'],
            ];
        }

        // Voice note
        if (!empty($message['voice']['file_id'])) {
            return [
                'kind' => 'voice',
                'file_id' => $message['voice']['file_id'],
            ];
        }

        // Sticker
        if (!empty($message['sticker']['file_id'])) {
            return [
                'kind' => 'sticker',
                'file_id' => $message['sticker']['file_id'],
            ];
        }

        return null;
    }
}
