<?php

namespace App\Services;

use App\Notifications\TelegramDynamic;
use App\Models\TelegramMessage;
use App\Services\TelegramWebhookService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Illuminate\Support\Facades\File;

class TelegramReplyService
{
    public function __construct(private TelegramWebhookService $configService)
    {
    }

    /**
     * Build payload, upload files if needed, and send via Telegram channel.
     */
    public function send(array $validated, Request $request): void
    {
        $localPreview = null;
        $remoteUrl = null;
        $mediaForLog = null;

        $token = $this->configService->getTelegramToken();
        if (!$token) {
            throw new InvalidArgumentException('Telegram credentials are not set.');
        }
        config(['services.telegram-bot-api.token' => $token]);

        $payload = match ($validated['type']) {
            'photo' => function () use ($validated, $request) {
                $file = $validated['photo_file'] ?? null;
                if ($request->hasFile('photo_upload')) {
                    $moved = $this->moveUpload($request->file('photo_upload'), 'photo');
                    $file = $moved['abs'];
                    $this->tempPreviews[] = $moved['abs'];
                    $this->lastPreviewWeb = $moved['web'];
                }

                return [
                    'file' => $file,
                    'caption' => $validated['photo_caption'] ?? null,
                ];
            },
            'document' => function () use ($validated, $request) {
                $file = $validated['document_file'] ?? null;
                if ($request->hasFile('document_upload')) {
                    $moved = $this->moveUpload($request->file('document_upload'), 'document');
                    $file = $moved['abs'];
                    $this->tempPreviews[] = $moved['abs'];
                    $this->lastPreviewWeb = $moved['web'];
                }

                return [
                    'file' => $file,
                    'filename' => $validated['document_filename'] ?? null,
                    'caption' => $validated['document_caption'] ?? null,
                ];
            },
            'animation' => function () use ($validated, $request) {
                $file = $validated['animation_file'] ?? null;
                if ($request->hasFile('animation_upload')) {
                    $moved = $this->moveUpload($request->file('animation_upload'), 'animation');
                    $file = $moved['abs'];
                    $this->tempPreviews[] = $moved['abs'];
                    $this->lastPreviewWeb = $moved['web'];
                }

                return [
                    'file' => $file,
                    'caption' => $validated['animation_caption'] ?? null,
                ];
            },
            'contact' => [
                'phone' => $validated['phone'],
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'] ?? null,
            ],
            'location' => [
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
            ],
            'poll' => [
                'question' => $validated['question'],
                'choices' => collect(explode(',', $validated['choices']))
                    ->map(fn ($c) => trim($c))
                    ->filter()
                    ->values()
                    ->all(),
            ],
            default => [
                'message' => $validated['message'],
            ],
        };

        if ($payload instanceof \Closure) {
            $payload = $payload();
        }

        if ($validated['type'] === 'poll' && count($payload['choices']) < 2) {
            throw new InvalidArgumentException('Poll needs at least two choices.');
        }

        if (in_array($validated['type'], ['photo', 'document', 'animation'], true)) {
            if (empty($payload['file'])) {
                throw new InvalidArgumentException('File is required.');
            }
            $filePath = $payload['file'];
            if ($filePath && str_starts_with($filePath, '/')) {
                // already moved to public/media
                $localPreview = $this->lastPreviewWeb;
                $mediaForLog = [
                    'kind' => $validated['type'],
                    'file_id' => null,
                    'local_path' => $localPreview,
                    'remote_url' => null,
                    'file_name' => $payload['filename'] ?? null,
                    'caption' => $payload['caption'] ?? null,
                ];
            } elseif ($filePath && filter_var($filePath, FILTER_VALIDATE_URL)) {
                $remoteUrl = $filePath;
                $mediaForLog = [
                    'kind' => $validated['type'],
                    'file_id' => null,
                    'local_path' => null,
                    'remote_url' => $remoteUrl,
                    'file_name' => $payload['filename'] ?? null,
                    'caption' => $payload['caption'] ?? null,
                ];
            }
            $bodyForLog = $payload['caption'] ?? '[' . $validated['type'] . ']';
        } else {
            $bodyForLog = match ($validated['type']) {
                'text' => $payload['message'] ?? null,
                'contact' => 'Contact: ' . ($payload['first_name'] ?? '') . ' ' . ($payload['last_name'] ?? ''),
                'location' => 'Location: ' . ($payload['latitude'] ?? '') . ',' . ($payload['longitude'] ?? ''),
                'poll' => 'Poll: ' . ($payload['question'] ?? ''),
                default => $payload['message'] ?? '[' . $validated['type'] . ']',
            };
        }

        Notification::route('telegram', $validated['chat_id'])
            ->notify(new TelegramDynamic($validated['type'], $payload, $validated['chat_id']));

        $meta = TelegramMessage::where('chat_id', $validated['chat_id'])->latest()->first();
        TelegramMessage::create([
            'channel' => 'telegram',
            'update_id' => null,
            'provider_message_id' => null,
            'message_id' => null,
            'chat_id' => $validated['chat_id'],
            'chat_type' => $meta->chat_type ?? null,
            'chat_title' => $meta->chat_title ?? null,
            'from_id' => 'me',
            'from_username' => 'outbound',
            'from_first_name' => 'You',
            'from_last_name' => null,
            'direction' => 'out',
            'kind' => $validated['type'],
            'status' => 'sent',
            'body' => $bodyForLog,
            'media' => $mediaForLog,
            'payload' => [
                'outbound' => true,
                'kind' => $validated['type'],
                'local_path' => $localPreview,
                'remote_url' => $remoteUrl,
                'filename' => $payload['filename'] ?? null,
                'caption' => $payload['caption'] ?? null,
                'media' => $mediaForLog,
            ],
        ]);
    }

    protected function normalizePath(string $path): string
    {
        return realpath($path) ?: $path;
    }

    protected function copyMediaToPublic(string $filePath, string $kind): array
    {
        try {
            $ext = pathinfo($filePath, PATHINFO_EXTENSION);
            if (!$ext) {
                $ext = match ($kind) {
                    'photo' => 'jpg',
                    'animation' => 'mp4',
                    default => 'bin',
                };
            }

            $dir = public_path('media');
            if (!File::isDirectory($dir)) {
                File::makeDirectory($dir, 0755, true);
            }

            $name = 'out_' . uniqid() . '.' . $ext;
            $dest = $dir . DIRECTORY_SEPARATOR . $name;
            File::copy($filePath, $dest);

            return [
                'abs' => $dest,
                'web' => '/media/' . $name,
            ];
        } catch (\Throwable) {
            return [];
        }
    }

    protected array $tempPreviews = [];
    protected ?string $lastPreviewWeb = null;

    protected function moveUpload(UploadedFile $file, string $kind): array
    {
        $ext = $file->getClientOriginalExtension() ?: match ($kind) {
            'photo' => 'jpg',
            'animation' => 'mp4',
            'document' => 'bin',
            default => 'bin',
        };

        $dir = public_path('media');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $name = 'out_' . uniqid() . '.' . $ext;
        $dest = $dir . DIRECTORY_SEPARATOR . $name;
        $file->move($dir, $name);

        return [
            'abs' => $dest,
            'web' => '/media/' . $name,
        ];
    }
}
