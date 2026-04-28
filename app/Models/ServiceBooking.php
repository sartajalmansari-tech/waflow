<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceBooking extends Model
{
    protected $fillable = [
        'tenant_id',
        'service_ticket_id',
        'technician_id',
        'booking_type',
        'status',
        'slot_at',
        'city',
        'state',
        'pincode',
        'reschedule_count',
        'visit_id',
        'service_otp',
        'otp_sent_at',
        'customer_confirmed_at',
        'meta',
    ];

    protected $casts = [
        'slot_at' => 'datetime',
        'otp_sent_at' => 'datetime',
        'customer_confirmed_at' => 'datetime',
        'meta' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(ServiceTicket::class, 'service_ticket_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(ServiceBookingAssignment::class);
    }
}
