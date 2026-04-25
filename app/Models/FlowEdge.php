<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FlowEdge extends Model
{
    protected $fillable = [
        'flow_id',
        'from_node_id',
        'to_node_id',
        'field',
        'operator',
        'value'
    ];
}