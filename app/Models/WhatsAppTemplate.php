<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppTemplate extends Model
{
    protected $table = 'whatsapp_templates';

    protected $fillable = [
        'tenant_id',
        'name',
        'language',
        'category',
        'status',
        'meta_template_id',
        'components',
        'approved_at',
        'synced_at',
        'last_synced_from_meta_at',
        'last_error',
        'external_status_reason',
    ];

    protected $casts = [
        'components' => 'array',
        'approved_at' => 'datetime',
        'synced_at' => 'datetime',
        'last_synced_from_meta_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
