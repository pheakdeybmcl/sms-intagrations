<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChannelIntegration extends Model
{
    protected $fillable = [
        'tenant_id',
        'channel',
        'credentials',
        'settings_json',
        'active',
    ];

    protected $casts = [
        'settings_json' => 'array',
        'active' => 'boolean',
    ];
}
