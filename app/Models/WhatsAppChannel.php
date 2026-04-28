<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppChannel extends Model
{
    protected $table = 'whatsapp_channels';

    protected $fillable = [
        'tenant_id',
        'name',
        'channel_key',
        'whatsapp_business_account_id',
        'whatsapp_phone_id',
        'whatsapp_access_token',
        'webhook_verify_token',
        'is_default',
        'is_active',
        'settings',
    ];

    protected $casts = [
        'whatsapp_access_token' => 'encrypted',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'settings' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}

