<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceTicket extends Model
{
    protected $fillable = [
        'tenant_id',
        'contact_id',
        'ticket_number',
        'category',
        'sub_category',
        'status',
        'priority',
        'product_name',
        'quantity',
        'purchase_date',
        'delivery_date',
        'invoice_url',
        'purchase_source',
        'address',
        'city',
        'state',
        'pincode',
        'charges_amount',
        'payment_status',
        'payment_reference',
        'meta',
        'assigned_agent_id',
        'closed_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'purchase_date' => 'date',
        'delivery_date' => 'date',
        'charges_amount' => 'decimal:2',
        'closed_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ServiceTicketUpdate::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(ServiceBooking::class);
    }
}
