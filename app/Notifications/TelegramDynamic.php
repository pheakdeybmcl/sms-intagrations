<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\Telegram\TelegramContact;
use NotificationChannels\Telegram\TelegramFile;
use NotificationChannels\Telegram\TelegramLocation;
use NotificationChannels\Telegram\TelegramMessage;
use NotificationChannels\Telegram\TelegramPoll;

class TelegramDynamic extends Notification
{
    public function __construct(
        protected string $type,
        protected array $data,
        protected ?string $chatId = null,
    ) {
    }

    public function via($notifiable): array
    {
        return ['telegram'];
    }

    public function toTelegram($notifiable)
    {
        $chatId = $this->chatId
            ?? ($notifiable->telegram_chat_id ?? null)
            ?? (method_exists($notifiable, 'routeNotificationFor') ? $notifiable->routeNotificationFor('telegram', $this) : null);

        return match ($this->type) {
            'text' => $this->buildText($chatId),
            'photo' => $this->buildPhoto($chatId),
            'document' => $this->buildDocument($chatId),
            'animation' => $this->buildAnimation($chatId),
            'location' => $this->buildLocation($chatId),
            'contact' => $this->buildContact($chatId),
            'poll' => $this->buildPoll($chatId),
            default => TelegramMessage::create()->to($chatId)->content('Unknown message type'),
        };
    }

    protected function buildText(?string $chatId): TelegramMessage
    {
        return TelegramMessage::create()
            ->to($chatId)
            ->content($this->data['message']);
    }

    protected function buildPhoto(?string $chatId): TelegramFile
    {
        return TelegramFile::create()
            ->to($chatId)
            ->content($this->data['caption'] ?? '')
            ->photo($this->fileInput($this->data['file'] ?? ''));
    }

    protected function buildAnimation(?string $chatId): TelegramFile
    {
        return TelegramFile::create()
            ->to($chatId)
            ->content($this->data['caption'] ?? '')
            ->animation($this->fileInput($this->data['file'] ?? ''));
    }

    protected function buildDocument(?string $chatId): TelegramFile
    {
        return TelegramFile::create()
            ->to($chatId)
            ->content($this->data['caption'] ?? '')
            ->document($this->fileInput($this->data['file'] ?? ''), $this->data['filename'] ?? null);
    }

    protected function buildLocation(?string $chatId): TelegramLocation
    {
        return TelegramLocation::create()
            ->to($chatId)
            ->latitude($this->data['latitude'])
            ->longitude($this->data['longitude']);
    }

    protected function buildContact(?string $chatId): TelegramContact
    {
        return TelegramContact::create()
            ->to($chatId)
            ->firstName($this->data['first_name'])
            ->lastName($this->data['last_name'] ?? '')
            ->phoneNumber($this->data['phone']);
    }

    protected function buildPoll(?string $chatId): TelegramPoll
    {
        return TelegramPoll::create()
            ->to($chatId)
            ->question($this->data['question'])
            ->choices($this->data['choices']);
    }

    /**
     * Normalize file input for TelegramFile: if local file, open resource; otherwise return as-is (URL/file_id).
     */
    protected function fileInput(string $file)
    {
        if ($file && is_string($file)) {
            $path = realpath($file) ?: $file;
            if (file_exists($path) && is_readable($path)) {
                return $path;
            }
        }
        return $file;
    }
}
