<?php

namespace App\Http\Controllers;

use App\Models\Flow;
use App\Models\FlowEdge;
use App\Models\FlowNode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FlowController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'nullable|string|max:255',
            'nodes' => 'required|array|min:1',
            'edges' => 'nullable|array',
        ]);

        $flow = DB::transaction(function () use ($data) {
            $flow = Flow::create([
                'tenant_id' => 1,
                'name' => $data['name'] ?? 'Untitled Flow',
            ]);

            $nodeIdMap = [];

            foreach ($data['nodes'] as $node) {
                $type = strtolower((string) (
                    $node['flow_type']
                    ?? data_get($node, 'data.flow_type')
                    ?? data_get($node, 'data.type')
                    ?? $node['type']
                    ?? 'message'
                ));
                if ($type === 'default') {
                    $type = 'message';
                }

                $config = $node['config'] ?? data_get($node, 'data.config', []);
                if (!is_array($config)) {
                    $config = [];
                }

                $created = FlowNode::create([
                    'flow_id' => $flow->id,
                    'type' => $type,
                    'config' => $config,
                    'next_node_id' => null,
                ]);

                $clientNodeId = isset($node['id']) ? (string) $node['id'] : (string) $created->id;
                $nodeIdMap[$clientNodeId] = $created->id;
            }

            foreach (($data['edges'] ?? []) as $edge) {
                $fromKey = (string) ($edge['from'] ?? $edge['source'] ?? '');
                $toKey = (string) ($edge['to'] ?? $edge['target'] ?? '');

                if ($fromKey === '' || $toKey === '') {
                    continue;
                }

                $fromNodeId = $nodeIdMap[$fromKey] ?? (is_numeric($fromKey) ? (int) $fromKey : null);
                $toNodeId = $nodeIdMap[$toKey] ?? (is_numeric($toKey) ? (int) $toKey : null);

                if (!$fromNodeId || !$toNodeId) {
                    continue;
                }

                $field = $edge['field'] ?? data_get($edge, 'data.field');
                $operator = $edge['operator'] ?? data_get($edge, 'data.operator');
                $value = $edge['value'] ?? data_get($edge, 'data.value');

                $hasCondition = $field !== null || $operator !== null || $value !== null;

                if ($hasCondition) {
                    FlowEdge::create([
                        'flow_id' => $flow->id,
                        'from_node_id' => $fromNodeId,
                        'to_node_id' => $toNodeId,
                        'field' => $field ?: 'reply',
                        'operator' => $operator ?: '=',
                        'value' => $value,
                    ]);
                    continue;
                }

                FlowNode::whereKey($fromNodeId)->update(['next_node_id' => $toNodeId]);
            }

            return $flow;
        });

        return response()->json([
            'status' => 'saved',
            'flow_id' => $flow->id,
        ]);
    }
}
