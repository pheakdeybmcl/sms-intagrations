<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramMessage extends Model
{
    protected $table = 'messages';

    protected $fillable = [
        'update_id',
        'message_id',
        'provider_message_id',
        'channel',
        'direction',
        'kind',
        'status',
        'chat_id',
        'chat_type',
        'chat_title',
        'from_id',
        'from_username',
        'from_first_name',
        'from_last_name',
        'body',
        'media',
        'payload',
    ];

    protected $casts = [
        'media' => 'array',
        'payload' => 'array',
    ];
}
