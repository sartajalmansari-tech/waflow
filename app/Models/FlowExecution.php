<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlowExecution extends Model
{
    protected $fillable = [
        'tenant_id',
        'flow_id',
        'contact_phone',
        'current_node_id',
        'context',
        'status',
    ];
    protected $casts = [
        'context' => 'array'
    ];


}
