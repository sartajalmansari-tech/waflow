<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Flow extends Model
{
    protected $fillable = [
        'tenant_id',
        'name',
        'is_active',
    ];

}
