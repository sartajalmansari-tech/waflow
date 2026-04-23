<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlowTrigger extends Model
{
    protected $fillable = [
        'tenant_id',
        'event_name',
        'conditions',
        'flow_id',
    ];
    protected $casts = [
        'conditions' => 'array'
    ];
}
