<?php

namespace App\Http\Controllers;

use App\Models\Flow;
use App\Models\FlowEdge;
use App\Models\FlowNode;
use App\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class FlowController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);

        $flows = Flow::where('tenant_id', $tenant->id)
            ->latest('id')
            ->get()
            ->map(fn(Flow $flow) => [
                'id' => $flow->id,
                'name' => $flow->name,
                'is_active' => (bool) $flow->is_active,
                'updated_at' => optional($flow->updated_at)->toDateTimeString(),
            ])
            ->toArray();

        return Inertia::render('Flows/Index', [
            'flows' => $flows,
        ]);
    }

    public function createDraft(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $flow = Flow::create([
            'tenant_id' => $tenant->id,
            'name' => (string) $request->input('name', 'Untitled Flow'),
            'is_active' => true,
        ]);

        return redirect()->route('flows.builder', ['flow' => $flow->id]);
    }

    public function destroy(Request $request, Flow $flow): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($flow->tenant_id !== $tenant->id, 404);

        FlowEdge::where('flow_id', $flow->id)->delete();
        FlowNode::where('flow_id', $flow->id)->delete();
        $flow->delete();

        return back();
    }

    public function builder(Request $request, ?Flow $flow = null): Response
    {
        $tenant = $this->tenant($request);

        if ($flow && $flow->tenant_id !== $tenant->id) {
            abort(404);
        }

        if (!$flow) {
            $flowIdFromQuery = (int) $request->query('flow_id');
            if ($flowIdFromQuery > 0) {
                $flow = Flow::where('tenant_id', $tenant->id)->find($flowIdFromQuery);
            }
        }

        if (!$flow) {
            $flow = Flow::where('tenant_id', $tenant->id)
                ->latest('id')
                ->first();
        }

        if (!$flow) {
            return Inertia::render('FlowBuilder', [
                'initialFlow' => null,
            ]);
        }

        $nodes = FlowNode::where('flow_id', $flow->id)
            ->orderBy('id')
            ->get()
            ->values()
            ->map(function (FlowNode $node, int $index) {
                $config = is_array($node->config) ? $node->config : [];
                $position = $config['position'] ?? null;

                if (is_array($position)) {
                    $x = (float) ($position['x'] ?? (120 + (($index % 4) * 220)));
                    $y = (float) ($position['y'] ?? (100 + (intdiv($index, 4) * 150)));
                } else {
                    $x = (float) (120 + (($index % 4) * 220));
                    $y = (float) (100 + (intdiv($index, 4) * 150));
                }

                unset($config['position']);
                $label = (string) ($config['label'] ?? ucfirst($node->type));
                unset($config['label']);

                return [
                    'id' => (string) $node->id,
                    'type' => (string) $node->type,
                    'label' => $label,
                    'position' => [
                        'x' => $x,
                        'y' => $y,
                    ],
                    'config' => $config,
                ];
            })
            ->all();

        $rawNodes = FlowNode::where('flow_id', $flow->id)
            ->orderBy('id')
            ->get();

        $normalEdges = $rawNodes
            ->filter(fn(FlowNode $node) => !empty($node->next_node_id))
            ->map(fn(FlowNode $node) => [
                'id' => 'n-' . $node->id . '-' . $node->next_node_id,
                'source' => (string) $node->id,
                'target' => (string) $node->next_node_id,
                'field' => null,
                'operator' => null,
                'value' => null,
            ])
            ->values();

        $conditionEdges = FlowEdge::where('flow_id', $flow->id)
            ->orderBy('id')
            ->get()
            ->map(fn(FlowEdge $edge) => [
                'id' => (string) $edge->id,
                'source' => (string) $edge->from_node_id,
                'target' => (string) $edge->to_node_id,
                'field' => $edge->field,
                'operator' => $edge->operator,
                'value' => $edge->value,
            ])
            ->values();

        $edges = $normalEdges->merge($conditionEdges)->values()->all();

        return Inertia::render('FlowBuilder', [
            'initialFlow' => [
                'id' => $flow->id,
                'name' => $flow->name,
                'nodes' => $nodes,
                'edges' => $edges,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'flow_id' => 'nullable|integer|exists:flows,id',
            'name' => 'nullable|string|max:255',
            'nodes' => 'required|array|min:1',
            'edges' => 'nullable|array',
        ]);

        $flow = DB::transaction(function () use ($data, $tenant) {
            $flowId = $data['flow_id'] ?? null;
            $flowName = $data['name'] ?? 'Untitled Flow';

            if ($flowId) {
                $flow = Flow::where('tenant_id', $tenant->id)->findOrFail($flowId);
                $flow->update(['name' => $flowName]);

                FlowEdge::where('flow_id', $flow->id)->delete();
                FlowNode::where('flow_id', $flow->id)->delete();
            } else {
                $flow = Flow::create([
                    'tenant_id' => $tenant->id,
                    'name' => $flowName,
                ]);
            }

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

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }
}
