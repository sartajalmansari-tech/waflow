import React, { useCallback, useMemo, useRef, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';
import ReactFlow, {
  addEdge,
  Background,
  Controls,
  Handle,
  MarkerType,
  MiniMap,
  Position,
  ReactFlowProvider,
  useEdgesState,
  useNodesState,
} from 'reactflow';
import 'reactflow/dist/style.css';

const FLOW_TYPES = [
  'start',
  'message',
  'template',
  'api_request',
  'input',
  'form',
  'action',
  'condition',
];
const OPERATORS = [
  '=',
  '!=',
  'contains',
  'starts_with',
  'ends_with',
  'in',
  'not_in',
  'regex',
  '>',
  '<',
  '>=',
  '<=',
  'exists',
  'not_exists',
  'empty',
  'not_empty',
];
const GENERIC_ACTION_TYPES = [
  'set_context',
  'copy_context',
  'clear_context',
  'parse_json',
  'update_contact',
  'noop',
];
const SERVICE_ACTION_TYPES = [
  'create_ticket',
  'lookup_ticket',
  'available_slots',
  'book_slot',
  'reschedule_slot',
  'issue_service_otp',
  'complete_with_otp',
];
const ACTION_TYPES = [...GENERIC_ACTION_TYPES, ...SERVICE_ACTION_TYPES];

const TYPE_META = {
  start: { label: 'Start', accent: '#0b8f6a' },
  message: { label: 'Message', accent: '#147cb8' },
  template: { label: 'Template', accent: '#5b21b6' },
  api_request: { label: 'API Request', accent: '#be123c' },
  input: { label: 'Input', accent: '#d97706' },
  form: { label: 'Form Input', accent: '#0f766e' },
  action: { label: 'Action', accent: '#b45309' },
  condition: { label: 'Condition', accent: '#b54708' },
};

function fallbackPosition(index) {
  return {
    x: 120 + (index % 4) * 220,
    y: 100 + Math.floor(index / 4) * 150,
  };
}

function normalizeNodeConfig(flowType, config = {}) {
  const base = { ...config };

  if (flowType === 'message') {
    return { text: base.text ?? 'Type your message here' };
  }

  if (flowType === 'template') {
    return {
      template_name: base.template_name ?? '',
      language_code: base.language_code ?? 'en',
      params: base.params ?? [],
      components: base.components ?? '',
    };
  }

  if (flowType === 'api_request') {
    return {
      method: base.method ?? 'POST',
      url: base.url ?? '',
      headers: base.headers ?? { 'Content-Type': 'application/json' },
      body: base.body ?? {},
      store_as: base.store_as ?? 'api_response',
    };
  }

  if (flowType === 'input') {
    return {
      key: base.key ?? 'reply',
      value_source: base.value_source ?? 'text',
      value_path: base.value_path ?? 'payload.button_payload',
      normalize: base.normalize ?? true,
    };
  }

  if (flowType === 'form') {
    return {
      key: base.key ?? 'form',
      fields: base.fields ?? ['name', 'email', 'city'],
    };
  }

  if (flowType === 'action') {
    return {
      action: base.action ?? 'set_context',
      source_key: base.source_key ?? 'form',
      store_key: base.store_key ?? 'result',
      ticket_number_key: base.ticket_number_key ?? 'ticket_number',
      ticket_key: base.ticket_key ?? 'ticket',
      slot_key: base.slot_key ?? 'preferred_slot',
      booking_type: base.booking_type ?? 'free_video',
      booking_key: base.booking_key ?? 'booking',
      otp_key: base.otp_key ?? 'service_otp',
      confirm_key: base.confirm_key ?? 'customer_confirmed',
      days: base.days ?? 10,
      values: base.values ?? {},
      from_key: base.from_key ?? '',
      to_key: base.to_key ?? '',
      keys: base.keys ?? [],
      target_key: base.target_key ?? 'parsed_json',
      fallback_raw: base.fallback_raw ?? true,
      name_key: base.name_key ?? 'name',
      phone_key: base.phone_key ?? '',
      meta_key: base.meta_key ?? 'form',
      merge_meta: base.merge_meta ?? true,
    };
  }

  if (flowType === 'condition') {
    return { key: base.key ?? 'reply' };
  }

  return {};
}

function makeNodeData(flowType, seed = {}) {
  const safeType = FLOW_TYPES.includes(flowType) ? flowType : 'message';
  const label = seed.label ?? TYPE_META[safeType].label;
  const config = normalizeNodeConfig(safeType, seed.config ?? {});

  return {
    flowType: safeType,
    label,
    config,
  };
}

function createNode({ id, flowType, position, seedData }) {
  return {
    id: String(id),
    type: 'flowNode',
    position: {
      x: Number(position?.x ?? 100),
      y: Number(position?.y ?? 100),
    },
    data: seedData ? seedData : makeNodeData(flowType),
  };
}

function parseMaxNumericId(items) {
  let max = 0;

  items.forEach((item) => {
    const digits = String(item.id ?? '').match(/\d+/g);
    if (!digits) return;

    const value = Number(digits.join(''));
    if (!Number.isNaN(value) && value > max) {
      max = value;
    }
  });

  return max;
}

function conditionLabel(data) {
  const field = data?.field || 'reply';
  const operator = data?.operator || '=';
  const value = (data?.value ?? '').toString().trim();

  return `${field} ${operator} ${value || '?'}`;
}

function toReactFlowNodes(initialFlow) {
  if (!initialFlow?.nodes?.length) {
    return [
      createNode({
        id: '1',
        flowType: 'start',
        position: { x: 200, y: 140 },
      }),
    ];
  }

  return initialFlow.nodes.map((node, index) =>
    createNode({
      id: node.id,
      flowType: node.type,
      position: node.position ?? fallbackPosition(index),
      seedData: makeNodeData(node.type, {
        label: node.label,
        config: node.config,
      }),
    })
  );
}

function toReactFlowEdges(initialFlow) {
  if (!initialFlow?.edges?.length) {
    return [];
  }

  return initialFlow.edges.map((edge) => {
    const isConditionEdge =
      edge.field !== null || edge.operator !== null || edge.value !== null;

    const data = isConditionEdge
      ? {
          isCondition: true,
          field: edge.field || 'reply',
          operator: edge.operator || '=',
          value: edge.value ?? '',
        }
      : {
          isCondition: false,
        };

    return {
      id: String(edge.id),
      source: String(edge.source),
      target: String(edge.target),
      type: 'smoothstep',
      markerEnd: { type: MarkerType.ArrowClosed },
      label: isConditionEdge ? conditionLabel(data) : '',
      data,
    };
  });
}

function FlowNodeCard({ data, selected }) {
  const flowType = data?.flowType ?? 'message';
  const meta = TYPE_META[flowType] ?? TYPE_META.message;
  const canReceive = flowType !== 'start';

  return (
    <div
      style={{
        minWidth: 180,
        borderRadius: 14,
        border: selected ? `2px solid ${meta.accent}` : '1px solid #c7d6df',
        background:
          'linear-gradient(155deg, #ffffff 0%, #f0f7fa 58%, #fff8ef 100%)',
        boxShadow: selected
          ? '0 0 0 4px rgba(20,124,184,0.12), 0 10px 22px rgba(16,24,40,0.2)'
          : '0 6px 14px rgba(16,24,40,0.12)',
        padding: '10px 12px',
        fontFamily: '"Instrument Sans", "Segoe UI", sans-serif',
      }}
    >
      {canReceive && <Handle type="target" position={Position.Left} />}
      <div
        style={{
          display: 'inline-block',
          fontSize: 11,
          letterSpacing: 0.6,
          textTransform: 'uppercase',
          color: '#f7fafc',
          background: meta.accent,
          borderRadius: 999,
          padding: '2px 8px',
          marginBottom: 8,
          fontWeight: 700,
        }}
      >
        {meta.label}
      </div>
      <div
        style={{
          fontSize: 13,
          color: '#0f172a',
          fontWeight: 700,
          lineHeight: 1.3,
        }}
      >
        {data?.label || meta.label}
      </div>
      <div
        style={{
          marginTop: 6,
          fontSize: 12,
          color: '#334155',
          lineHeight: 1.3,
        }}
      >
        {flowType === 'message' && (data?.config?.text || 'No text set')}
        {flowType === 'template' &&
          (data?.config?.template_name
            ? `Template: ${data.config.template_name}`
            : 'Template not selected')}
        {flowType === 'api_request' &&
          `${data?.config?.method || 'POST'} ${data?.config?.url || 'URL missing'}`}
        {flowType === 'input' && `Stores in: ${data?.config?.key || 'reply'}`}
        {flowType === 'form' && `Form key: ${data?.config?.key || 'form'}`}
        {flowType === 'action' && `Action: ${data?.config?.action || 'set_context'}`}
        {flowType === 'condition' && `Checks: ${data?.config?.key || 'reply'}`}
        {flowType === 'start' && 'Flow entry point'}
      </div>
      <Handle type="source" position={Position.Right} />
    </div>
  );
}

function BuilderCanvas({ initialFlow, templateOptions = [], channelOptions = [] }) {
  const { props } = usePage();
  const permissions = props.auth?.permissions || [];
  const canManage =
    permissions.includes('*') || permissions.includes('flows.manage');

  const [flowId, setFlowId] = useState(initialFlow?.id ?? null);
  const [flowName, setFlowName] = useState(initialFlow?.name ?? 'New Flow');
  const [defaultChannelId, setDefaultChannelId] = useState(
    initialFlow?.default_whatsapp_channel_id
      ? String(initialFlow.default_whatsapp_channel_id)
      : ''
  );
  const [saveMessage, setSaveMessage] = useState('');
  const [isSaving, setIsSaving] = useState(false);

  const [nodes, setNodes, onNodesChange] = useNodesState(
    toReactFlowNodes(initialFlow)
  );
  const [edges, setEdges, onEdgesChange] = useEdgesState(
    toReactFlowEdges(initialFlow)
  );

  const [selectedNodeId, setSelectedNodeId] = useState(null);
  const [selectedEdgeId, setSelectedEdgeId] = useState(null);

  const wrapperRef = useRef(null);
  const reactFlowRef = useRef(null);

  const nodeTypes = useMemo(() => ({ flowNode: FlowNodeCard }), []);

  const nodeIdRef = useRef(parseMaxNumericId(toReactFlowNodes(initialFlow)) + 1);
  const edgeIdRef = useRef(parseMaxNumericId(toReactFlowEdges(initialFlow)) + 1);

  const selectedNode = useMemo(
    () => nodes.find((node) => node.id === selectedNodeId) ?? null,
    [nodes, selectedNodeId]
  );

  const selectedEdge = useMemo(
    () => edges.find((edge) => edge.id === selectedEdgeId) ?? null,
    [edges, selectedEdgeId]
  );

  const templateList = useMemo(
    () =>
      Array.isArray(templateOptions)
        ? templateOptions.map((item) => ({
            name: item?.name || '',
            language: item?.language || 'en',
            status: item?.status || 'draft',
          }))
        : [],
    [templateOptions]
  );

  const nextNodeId = () => String(nodeIdRef.current++);
  const nextEdgeId = () => `e-${edgeIdRef.current++}`;

  const onConnect = useCallback(
    (params) => {
      const sourceNode = nodes.find((node) => node.id === params.source);
      const isCondition = sourceNode?.data?.flowType === 'condition';

      const edgeData = isCondition
        ? { isCondition: true, field: 'reply', operator: '=', value: '' }
        : { isCondition: false };

      setEdges((existingEdges) =>
        addEdge(
          {
            ...params,
            id: nextEdgeId(),
            type: 'smoothstep',
            markerEnd: { type: MarkerType.ArrowClosed },
            data: edgeData,
            label: isCondition ? conditionLabel(edgeData) : '',
          },
          existingEdges
        )
      );
    },
    [nodes, setEdges]
  );

  const onDragStart = (event, flowType) => {
    event.dataTransfer.setData('application/waflow-node', flowType);
    event.dataTransfer.effectAllowed = 'move';
  };

  const onDragOver = useCallback((event) => {
    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';
  }, []);

  const onDrop = useCallback(
    (event) => {
      event.preventDefault();
      const flowType = event.dataTransfer.getData('application/waflow-node');
      if (!flowType || !FLOW_TYPES.includes(flowType) || !reactFlowRef.current) {
        return;
      }

      const bounds = wrapperRef.current?.getBoundingClientRect();
      const position = reactFlowRef.current.screenToFlowPosition
        ? reactFlowRef.current.screenToFlowPosition({
            x: event.clientX,
            y: event.clientY,
          })
        : reactFlowRef.current.project({
            x: event.clientX - (bounds?.left ?? 0),
            y: event.clientY - (bounds?.top ?? 0),
          });

      const created = createNode({
        id: nextNodeId(),
        flowType,
        position,
      });

      setNodes((existing) => [...existing, created]);
      setSelectedNodeId(created.id);
      setSelectedEdgeId(null);
      setSaveMessage('');
    },
    [setNodes]
  );

  const updateSelectedNode = (updater) => {
    if (!selectedNodeId) return;

    setNodes((currentNodes) =>
      currentNodes.map((node) =>
        node.id === selectedNodeId ? updater(node) : node
      )
    );
  };

  const updateSelectedEdge = (updater) => {
    if (!selectedEdgeId) return;

    setEdges((currentEdges) =>
      currentEdges.map((edge) =>
        edge.id === selectedEdgeId ? updater(edge) : edge
      )
    );
  };

  const deleteSelection = () => {
    if (selectedEdgeId) {
      setEdges((currentEdges) =>
        currentEdges.filter((edge) => edge.id !== selectedEdgeId)
      );
      setSelectedEdgeId(null);
      setSaveMessage('');
      return;
    }

    if (selectedNodeId) {
      setNodes((currentNodes) =>
        currentNodes.filter((node) => node.id !== selectedNodeId)
      );
      setEdges((currentEdges) =>
        currentEdges.filter(
          (edge) =>
            edge.source !== selectedNodeId && edge.target !== selectedNodeId
        )
      );
      setSelectedNodeId(null);
      setSaveMessage('');
    }
  };

  const saveFlow = async () => {
    if (!canManage) {
      setSaveMessage('You do not have permission to save this flow.');
      return;
    }

    setIsSaving(true);
    setSaveMessage('');

    const payload = {
      flow_id: flowId,
      name: flowName,
      default_whatsapp_channel_id: defaultChannelId === '' ? null : Number(defaultChannelId),
      nodes: nodes.map((node) => ({
        id: node.id,
        flow_type: node.data.flowType,
        config: {
          ...node.data.config,
          label: node.data.label,
          position: {
            x: Math.round(node.position.x),
            y: Math.round(node.position.y),
          },
        },
      })),
      edges: edges.map((edge) => {
        const base = {
          id: edge.id,
          source: edge.source,
          target: edge.target,
        };

        if (edge.data?.isCondition) {
          return {
            ...base,
            field: edge.data.field || 'reply',
            operator: edge.data.operator || '=',
            value: edge.data.value ?? '',
          };
        }

        return base;
      }),
    };

    try {
      const token = document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute('content');

      const response = await fetch('/flows/save', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          ...(token ? { 'X-CSRF-TOKEN': token } : {}),
        },
        body: JSON.stringify(payload),
      });

      if (!response.ok) {
        throw new Error(`Save failed with status ${response.status}`);
      }

      const result = await response.json();
      setFlowId(result.flow_id || flowId);
      setSaveMessage('Flow saved successfully.');
    } catch (error) {
      setSaveMessage(error.message || 'Unable to save flow.');
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div className="builder-shell">
      <aside className="builder-panel builder-panel-left">
        <h2 className="builder-panel-title">Node Palette</h2>
        <p className="builder-panel-subtitle">
          Drag node cards into canvas. Connect right handle to left handle.
        </p>

        <div className="builder-palette">
          {FLOW_TYPES.map((flowType) => (
            <button
              key={flowType}
              type="button"
              className="builder-palette-item"
              draggable
              onDragStart={(event) => onDragStart(event, flowType)}
            >
              <span
                className="builder-palette-dot"
                style={{ background: TYPE_META[flowType].accent }}
              />
              <span>{TYPE_META[flowType].label}</span>
            </button>
          ))}
        </div>

        <div className="builder-actions">
          <input
            type="text"
            value={flowName}
            onChange={(event) => {
              setFlowName(event.target.value);
              setSaveMessage('');
            }}
            className="builder-input"
            placeholder="Flow name"
          />
          <select
            className="builder-input"
            value={defaultChannelId}
            onChange={(event) => {
              setDefaultChannelId(event.target.value);
              setSaveMessage('');
            }}
          >
            <option value="">Any/default channel</option>
            {(channelOptions || []).map((channel) => (
              <option key={channel.id} value={channel.id}>
                {channel.name} ({channel.channel_key}){channel.is_default ? ' [default]' : ''}
              </option>
            ))}
          </select>
          <button
            type="button"
            className="builder-save"
            onClick={saveFlow}
            disabled={isSaving || !canManage}
          >
            {isSaving ? 'Saving...' : canManage ? 'Save Flow' : 'Read Only'}
          </button>
          {saveMessage && <p className="builder-save-message">{saveMessage}</p>}
        </div>
      </aside>

      <main className="builder-canvas-wrap" ref={wrapperRef}>
        <ReactFlow
          nodes={nodes}
          edges={edges}
          onNodesChange={onNodesChange}
          onEdgesChange={onEdgesChange}
          onConnect={onConnect}
          onDrop={onDrop}
          onDragOver={onDragOver}
          onInit={(instance) => {
            reactFlowRef.current = instance;
          }}
          onNodeClick={(_, node) => {
            setSelectedNodeId(node.id);
            setSelectedEdgeId(null);
          }}
          onEdgeClick={(_, edge) => {
            setSelectedEdgeId(edge.id);
            setSelectedNodeId(null);
          }}
          onPaneClick={() => {
            setSelectedNodeId(null);
            setSelectedEdgeId(null);
          }}
          onSelectionChange={({ nodes: selectedNodes, edges: selectedEdges }) => {
            setSelectedNodeId(selectedNodes[0]?.id ?? null);
            setSelectedEdgeId(selectedEdges[0]?.id ?? null);
          }}
          onNodesDelete={(deleted) => {
            if (deleted.some((node) => node.id === selectedNodeId)) {
              setSelectedNodeId(null);
            }
          }}
          onEdgesDelete={(deleted) => {
            if (deleted.some((edge) => edge.id === selectedEdgeId)) {
              setSelectedEdgeId(null);
            }
          }}
          nodeTypes={nodeTypes}
          fitView
          attributionPosition="bottom-left"
        >
          <Background color="#c5d4de" gap={18} size={1} />
          <MiniMap
            pannable
            zoomable
            nodeColor={(node) =>
              TYPE_META[node.data?.flowType ?? 'message']?.accent ?? '#147cb8'
            }
            style={{ background: '#f5f8fa' }}
          />
          <Controls />
        </ReactFlow>
      </main>

      <aside className="builder-panel builder-panel-right">
        <h2 className="builder-panel-title">Inspector</h2>
        {!selectedNode && !selectedEdge && (
          <p className="builder-panel-subtitle">
            Select a node or edge to edit details.
          </p>
        )}

        {selectedNode && (
          <div className="builder-editor-block">
            <label className="builder-label">Node Type</label>
            <div className="builder-readonly">
              {TYPE_META[selectedNode.data.flowType]?.label}
            </div>

            <label className="builder-label">Node Label</label>
            <input
              className="builder-input"
              type="text"
              value={selectedNode.data.label}
              onChange={(event) =>
                updateSelectedNode((node) => ({
                  ...node,
                  data: { ...node.data, label: event.target.value },
                }))
              }
            />

            {selectedNode.data.flowType === 'message' && (
              <>
                <label className="builder-label">Message Text</label>
                <textarea
                  className="builder-textarea"
                  value={selectedNode.data.config.text || ''}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          text: event.target.value,
                        },
                      },
                    }))
                  }
                />
              </>
            )}

            {selectedNode.data.flowType === 'template' && (
              <>
                <label className="builder-label">Template Name</label>
                <input
                  className="builder-input"
                  type="text"
                  list={`template-options-${selectedNode.id}`}
                  value={selectedNode.data.config.template_name || ''}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          template_name: event.target.value,
                        },
                      },
                    }))
                  }
                />
                <datalist id={`template-options-${selectedNode.id}`}>
                  {templateList.map((template) => (
                    <option key={`${template.name}-${template.language}`} value={template.name}>
                      {template.name} ({template.language}) [{template.status}]
                    </option>
                  ))}
                </datalist>

                <label className="builder-label">Language Code</label>
                <input
                  className="builder-input"
                  type="text"
                  value={selectedNode.data.config.language_code || 'en'}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          language_code: event.target.value,
                        },
                      },
                    }))
                  }
                />

                <label className="builder-label">Template Params (| separated)</label>
                <input
                  className="builder-input"
                  type="text"
                  value={
                    Array.isArray(selectedNode.data.config.params)
                      ? selectedNode.data.config.params.join('|')
                      : selectedNode.data.config.params || ''
                  }
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          params: event.target.value
                            .split('|')
                            .map((item) => item.trim())
                            .filter(Boolean),
                        },
                      },
                    }))
                  }
                />

                <label className="builder-label">Template Components JSON (optional)</label>
                <textarea
                  className="builder-textarea"
                  value={
                    typeof selectedNode.data.config.components === 'string'
                      ? selectedNode.data.config.components
                      : JSON.stringify(selectedNode.data.config.components || [], null, 2)
                  }
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          components: event.target.value,
                        },
                      },
                    }))
                  }
                />
              </>
            )}

            {selectedNode.data.flowType === 'api_request' && (
              <>
                <label className="builder-label">Method</label>
                <select
                  className="builder-input"
                  value={selectedNode.data.config.method || 'POST'}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          method: event.target.value,
                        },
                      },
                    }))
                  }
                >
                  {['POST', 'GET', 'PUT', 'PATCH', 'DELETE'].map((method) => (
                    <option key={method} value={method}>
                      {method}
                    </option>
                  ))}
                </select>

                <label className="builder-label">URL</label>
                <input
                  className="builder-input"
                  type="text"
                  value={selectedNode.data.config.url || ''}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          url: event.target.value,
                        },
                      },
                    }))
                  }
                />

                <label className="builder-label">Store Response In</label>
                <input
                  className="builder-input"
                  type="text"
                  value={selectedNode.data.config.store_as || 'api_response'}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          store_as: event.target.value,
                        },
                      },
                    }))
                  }
                />

                <label className="builder-label">JSON Body</label>
                <textarea
                  className="builder-textarea"
                  value={JSON.stringify(selectedNode.data.config.body || {}, null, 2)}
                  onChange={(event) =>
                    updateSelectedNode((node) => {
                      let parsed = node.data.config.body || {};
                      try {
                        parsed = JSON.parse(event.target.value || '{}');
                      } catch {
                        // Ignore parse until valid JSON is entered.
                      }

                      return {
                        ...node,
                        data: {
                          ...node.data,
                          config: {
                            ...node.data.config,
                            body: parsed,
                          },
                        },
                      };
                    })
                  }
                />
              </>
            )}

            {(selectedNode.data.flowType === 'input' ||
              selectedNode.data.flowType === 'form' ||
              selectedNode.data.flowType === 'condition') && (
              <>
                <label className="builder-label">Context Key</label>
                <input
                  className="builder-input"
                  type="text"
                  value={selectedNode.data.config.key || ''}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          key: event.target.value,
                        },
                      },
                    }))
                  }
                />
              </>
            )}

            {selectedNode.data.flowType === 'input' && (
              <>
                <label className="builder-label">Value Source</label>
                <select
                  className="builder-input"
                  value={selectedNode.data.config.value_source || 'text'}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          value_source: event.target.value,
                        },
                      },
                    }))
                  }
                >
                  {['text', 'raw', 'button_payload', 'path', 'type'].map((source) => (
                    <option key={source} value={source}>
                      {source}
                    </option>
                  ))}
                </select>

                <label className="builder-label">Value Path (if source = path)</label>
                <input
                  className="builder-input"
                  type="text"
                  value={selectedNode.data.config.value_path || ''}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          value_path: event.target.value,
                        },
                      },
                    }))
                  }
                />

                <label className="builder-label">Normalize Lowercase</label>
                <select
                  className="builder-input"
                  value={selectedNode.data.config.normalize ? 'true' : 'false'}
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          normalize: event.target.value === 'true',
                        },
                      },
                    }))
                  }
                >
                  <option value="true">true</option>
                  <option value="false">false</option>
                </select>
              </>
            )}

            {selectedNode.data.flowType === 'form' && (
              <>
                <label className="builder-label">Fields (comma separated)</label>
                <input
                  className="builder-input"
                  type="text"
                  value={
                    Array.isArray(selectedNode.data.config.fields)
                      ? selectedNode.data.config.fields.join(',')
                      : selectedNode.data.config.fields || ''
                  }
                  onChange={(event) =>
                    updateSelectedNode((node) => ({
                      ...node,
                      data: {
                        ...node.data,
                        config: {
                          ...node.data.config,
                          fields: event.target.value
                            .split(',')
                            .map((item) => item.trim())
                            .filter(Boolean),
                        },
                      },
                    }))
                  }
                />
              </>
            )}

            {selectedNode.data.flowType === 'action' &&
              (() => {
                const actionType = selectedNode.data.config.action || 'set_context';

                return (
                  <>
                    <label className="builder-label">Action</label>
                    <select
                      className="builder-input"
                      value={actionType}
                      onChange={(event) =>
                        updateSelectedNode((node) => ({
                          ...node,
                          data: {
                            ...node.data,
                            config: normalizeNodeConfig('action', {
                              ...node.data.config,
                              action: event.target.value,
                            }),
                          },
                        }))
                      }
                    >
                      {ACTION_TYPES.map((action) => (
                        <option key={action} value={action}>
                          {action}
                        </option>
                      ))}
                    </select>

                    <label className="builder-label">Store Key</label>
                    <input
                      className="builder-input"
                      type="text"
                      value={selectedNode.data.config.store_key || ''}
                      onChange={(event) =>
                        updateSelectedNode((node) => ({
                          ...node,
                          data: {
                            ...node.data,
                            config: {
                              ...node.data.config,
                              store_key: event.target.value,
                            },
                          },
                        }))
                      }
                    />

                    {actionType === 'set_context' && (
                      <>
                        <label className="builder-label">Values JSON</label>
                        <textarea
                          className="builder-textarea"
                          value={JSON.stringify(selectedNode.data.config.values || {}, null, 2)}
                          onChange={(event) =>
                            updateSelectedNode((node) => {
                              let parsed = node.data.config.values || {};
                              try {
                                parsed = JSON.parse(event.target.value || '{}');
                              } catch {
                                // Ignore parse until valid JSON is entered.
                              }

                              return {
                                ...node,
                                data: {
                                  ...node.data,
                                  config: {
                                    ...node.data.config,
                                    values: parsed,
                                  },
                                },
                              };
                            })
                          }
                        />
                      </>
                    )}

                    {actionType === 'copy_context' && (
                      <>
                        <label className="builder-label">From Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.from_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  from_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />

                        <label className="builder-label">To Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.to_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  to_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}

                    {actionType === 'clear_context' && (
                      <>
                        <label className="builder-label">Keys (comma separated)</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={
                            Array.isArray(selectedNode.data.config.keys)
                              ? selectedNode.data.config.keys.join(',')
                              : selectedNode.data.config.keys || ''
                          }
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  keys: event.target.value
                                    .split(',')
                                    .map((item) => item.trim())
                                    .filter(Boolean),
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}

                    {actionType === 'parse_json' && (
                      <>
                        <label className="builder-label">Source Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.source_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  source_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />

                        <label className="builder-label">Target Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.target_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  target_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}

                    {actionType === 'update_contact' && (
                      <>
                        <label className="builder-label">Name Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.name_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  name_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />

                        <label className="builder-label">Phone Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.phone_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  phone_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />

                        <label className="builder-label">Meta Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.meta_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  meta_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}

                    {actionType === 'create_ticket' && (
                      <>
                        <label className="builder-label">Source Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.source_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  source_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}

                    {actionType === 'lookup_ticket' && (
                      <>
                        <label className="builder-label">Ticket Number Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.ticket_number_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  ticket_number_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}

                    {(actionType === 'book_slot' || actionType === 'reschedule_slot') && (
                      <>
                        <label className="builder-label">Ticket Object Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.ticket_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  ticket_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />

                        <label className="builder-label">Slot Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.slot_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  slot_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />

                        <label className="builder-label">Booking Type</label>
                        <select
                          className="builder-input"
                          value={selectedNode.data.config.booking_type || 'free_video'}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  booking_type: event.target.value,
                                },
                              },
                            }))
                          }
                        >
                          {['free_video', 'paid_on_site'].map((type) => (
                            <option key={type} value={type}>
                              {type}
                            </option>
                          ))}
                        </select>
                      </>
                    )}

                    {actionType === 'available_slots' && (
                      <>
                        <label className="builder-label">Available Slots Days</label>
                        <input
                          className="builder-input"
                          type="number"
                          min="1"
                          value={selectedNode.data.config.days || 10}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  days: Number(event.target.value || 10),
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}

                    {(actionType === 'issue_service_otp' || actionType === 'complete_with_otp') && (
                      <>
                        <label className="builder-label">Booking Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.booking_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  booking_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}

                    {actionType === 'complete_with_otp' && (
                      <>
                        <label className="builder-label">OTP Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.otp_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  otp_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />

                        <label className="builder-label">Customer Confirm Key</label>
                        <input
                          className="builder-input"
                          type="text"
                          value={selectedNode.data.config.confirm_key || ''}
                          onChange={(event) =>
                            updateSelectedNode((node) => ({
                              ...node,
                              data: {
                                ...node.data,
                                config: {
                                  ...node.data.config,
                                  confirm_key: event.target.value,
                                },
                              },
                            }))
                          }
                        />
                      </>
                    )}
                  </>
                );
              })()}
          </div>
        )}

        {selectedEdge && (
          <div className="builder-editor-block">
            <label className="builder-label">Connection</label>
            <div className="builder-readonly">
              {selectedEdge.source} -&gt; {selectedEdge.target}
            </div>

            {selectedEdge.data?.isCondition ? (
              <>
                <label className="builder-label">Field</label>
                <input
                  className="builder-input"
                  type="text"
                  value={selectedEdge.data.field || ''}
                  onChange={(event) =>
                    updateSelectedEdge((edge) => {
                      const data = {
                        ...edge.data,
                        field: event.target.value,
                      };

                      return {
                        ...edge,
                        data,
                        label: conditionLabel(data),
                      };
                    })
                  }
                />

                <label className="builder-label">Operator</label>
                <select
                  className="builder-input"
                  value={selectedEdge.data.operator || '='}
                  onChange={(event) =>
                    updateSelectedEdge((edge) => {
                      const data = {
                        ...edge.data,
                        operator: event.target.value,
                      };

                      return {
                        ...edge,
                        data,
                        label: conditionLabel(data),
                      };
                    })
                  }
                >
                  {OPERATORS.map((operator) => (
                    <option key={operator} value={operator}>
                      {operator}
                    </option>
                  ))}
                </select>

                <label className="builder-label">Value</label>
                <input
                  className="builder-input"
                  type="text"
                  value={selectedEdge.data.value || ''}
                  onChange={(event) =>
                    updateSelectedEdge((edge) => {
                      const data = {
                        ...edge.data,
                        value: event.target.value,
                      };

                      return {
                        ...edge,
                        data,
                        label: conditionLabel(data),
                      };
                    })
                  }
                />
              </>
            ) : (
              <p className="builder-panel-subtitle">
                Normal transition edge. To create conditions, connect from a
                condition node.
              </p>
            )}
          </div>
        )}

        {canManage && (selectedNode || selectedEdge) && (
          <button type="button" className="builder-delete" onClick={deleteSelection}>
            Delete Selected
          </button>
        )}
      </aside>

      <style>{`
        .builder-shell {
          display: grid;
          grid-template-columns: 260px minmax(0, 1fr) 320px;
          height: 75vh;
          background: linear-gradient(160deg, #f8fafc 0%, #eef7f4 44%, #fff8ef 100%);
          font-family: "Instrument Sans", "Segoe UI", sans-serif;
        }

        .builder-panel {
          padding: 18px;
          background: rgba(255, 255, 255, 0.84);
          backdrop-filter: blur(10px);
          border-right: 1px solid #d3e0e8;
          overflow: auto;
        }

        .builder-panel-right {
          border-right: none;
          border-left: 1px solid #d3e0e8;
        }

        .builder-panel-title {
          margin: 0;
          font-size: 18px;
          font-weight: 700;
          color: #0f172a;
        }

        .builder-panel-subtitle {
          margin: 8px 0 14px;
          font-size: 13px;
          color: #334155;
          line-height: 1.4;
        }

        .builder-palette {
          display: grid;
          gap: 8px;
        }

        .builder-palette-item {
          display: flex;
          align-items: center;
          gap: 10px;
          padding: 10px 12px;
          border: 1px solid #bed0db;
          border-radius: 10px;
          background: #ffffff;
          color: #0f172a;
          font-size: 14px;
          font-weight: 600;
          cursor: grab;
          text-align: left;
        }

        .builder-palette-item:active {
          cursor: grabbing;
        }

        .builder-palette-dot {
          width: 10px;
          height: 10px;
          border-radius: 999px;
          flex: 0 0 auto;
        }

        .builder-actions {
          margin-top: 16px;
          display: grid;
          gap: 8px;
        }

        .builder-canvas-wrap {
          height: 100%;
          border-left: 1px solid rgba(211, 224, 232, 0.8);
          border-right: 1px solid rgba(211, 224, 232, 0.8);
        }

        .builder-input,
        .builder-textarea,
        .builder-readonly {
          width: 100%;
          box-sizing: border-box;
          border: 1px solid #c6d6df;
          background: #fff;
          border-radius: 10px;
          padding: 10px 11px;
          font-size: 14px;
          color: #0f172a;
        }

        .builder-textarea {
          min-height: 95px;
          resize: vertical;
        }

        .builder-readonly {
          background: #f1f6f9;
          color: #1e293b;
        }

        .builder-label {
          display: block;
          margin: 10px 0 5px;
          font-size: 12px;
          letter-spacing: 0.3px;
          text-transform: uppercase;
          color: #475569;
          font-weight: 700;
        }

        .builder-editor-block {
          border: 1px solid #cfdde6;
          background: #ffffff;
          border-radius: 12px;
          padding: 12px;
        }

        .builder-save,
        .builder-delete {
          border: 0;
          border-radius: 11px;
          color: #fff;
          font-size: 14px;
          font-weight: 700;
          padding: 11px 14px;
          cursor: pointer;
        }

        .builder-save {
          background: linear-gradient(90deg, #0f766e, #0f766e 52%, #0c4a6e);
        }

        .builder-save:disabled {
          opacity: 0.65;
          cursor: wait;
        }

        .builder-save-message {
          margin: 2px 0 0;
          font-size: 13px;
          color: #065f46;
        }

        .builder-delete {
          margin-top: 12px;
          width: 100%;
          background: linear-gradient(90deg, #b42318, #9a3412);
        }

        @media (max-width: 1080px) {
          .builder-shell {
            grid-template-columns: 1fr;
            grid-template-rows: auto minmax(52vh, 1fr) auto;
            height: auto;
            min-height: 100vh;
          }

          .builder-panel {
            border-right: none;
            border-bottom: 1px solid #d3e0e8;
          }

          .builder-panel-right {
            border-left: none;
          }

          .builder-canvas-wrap {
            min-height: 56vh;
            border: none;
          }
        }
      `}</style>
    </div>
  );
}

export default function FlowBuilderPage(props) {
  return (
    <AppLayout
      title="Flow Builder"
      subtitle="Drag-and-drop automation graph editor"
    >
      <Head title="Flow Builder" />
      <div className="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <ReactFlowProvider>
          <BuilderCanvas {...props} />
        </ReactFlowProvider>
      </div>
    </AppLayout>
  );
}
