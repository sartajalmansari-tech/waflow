<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'status',
        'plan',
        'owner_name',
        'owner_email',
        'billing_email',
        'timezone',
        'locale',
        'monthly_message_limit',
        'api_key',
        'api_key_prefix',
        'api_key_hash',
        'api_key_last_used_at',
        'whatsapp_business_account_id',
        'whatsapp_phone_id',
        'whatsapp_access_token',
        'webhook_verify_token',
        'settings',
        'trial_ends_at',
    ];

    protected $casts = [
        'api_key_last_used_at' => 'datetime',
        'monthly_message_limit' => 'integer',
        'settings' => 'array',
        'trial_ends_at' => 'datetime',
        'whatsapp_access_token' => 'encrypted',
    ];

    public function flows(): HasMany
    {
        return $this->hasMany(Flow::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function templates(): HasMany
    {
        return $this->hasMany(WhatsAppTemplate::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function tags(): HasMany
    {
        return $this->hasMany(Tag::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function messageLogs(): HasMany
    {
        return $this->hasMany(MessageLog::class);
    }

    public function flowExecutions(): HasMany
    {
        return $this->hasMany(FlowExecution::class);
    }

    public function flowTriggers(): HasMany
    {
        return $this->hasMany(FlowTrigger::class);
    }

    public function serviceTickets(): HasMany
    {
        return $this->hasMany(ServiceTicket::class);
    }

    public function technicians(): HasMany
    {
        return $this->hasMany(Technician::class);
    }

    public function serviceBookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class);
    }

    public function whatsAppChannels(): HasMany
    {
        return $this->hasMany(WhatsAppChannel::class);
    }
}
