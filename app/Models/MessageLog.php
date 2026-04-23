<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MessageLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'phone',
        'message',
        'direction',
    ];

}
