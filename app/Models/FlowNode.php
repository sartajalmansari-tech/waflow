<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class);
    }
}
