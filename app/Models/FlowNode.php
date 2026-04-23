<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlowNode extends Model
{
    protected $fillable = [
        'flow_id',
        'type',
        'config',
        'next_node_id',
    ];
    protected $casts = [
        'config' => 'array'
    ];
}
