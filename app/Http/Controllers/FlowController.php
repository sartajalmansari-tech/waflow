<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Flow;
use App\Models\FlowNode;
use App\Models\FlowEdge;

class FlowController extends Controller
{
    public function store(Request $request)
    {
        $flow = Flow::create([
            'tenant_id' => 1,
            'name' => $request->name
        ]);

        foreach ($request->nodes as $node) {
            $created = FlowNode::create([
                'flow_id' => $flow->id,
                'type' => $node['type'],
                'config' => $node['config'],
                'next_node_id' => $node['next'] ?? null
            ]);
        }

        foreach ($request->edges as $edge) {
            FlowEdge::create([
                'flow_id' => $flow->id,
                'from_node_id' => $edge['from'],
                'to_node_id' => $edge['to'],
                'field' => $edge['field'] ?? null,
                'operator' => $edge['operator'] ?? null,
                'value' => $edge['value'] ?? null
            ]);
        }

        return response()->json(['status' => 'saved']);
    }
}