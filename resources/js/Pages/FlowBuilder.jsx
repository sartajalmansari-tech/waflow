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

const FLOW_TYPES = ['start', 'message', 'input', 'condition'];
const OPERATORS = ['=', '!=', 'contains', '>', '<', '>=', '<='];

const TYPE_META = {
  start: { label: 'Start', accent: '#0b8f6a' },
  message: { label: 'Message', accent: '#147cb8' },
  input: { label: 'Input', accent: '#d97706' },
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

  if (flowType === 'input') {
    return { key: base.key ?? 'reply' };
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
        {flowType === 'input' && `Stores in: ${data?.config?.key || 'reply'}`}
        {flowType === 'condition' && `Checks: ${data?.config?.key || 'reply'}`}
        {flowType === 'start' && 'Flow entry point'}
      </div>
      <Handle type="source" position={Position.Right} />
    </div>
  );
}

function BuilderCanvas({ initialFlow }) {
  const { props } = usePage();
  const permissions = props.auth?.permissions || [];
  const canManage =
    permissions.includes('*') || permissions.includes('flows.manage');

  const [flowId, setFlowId] = useState(initialFlow?.id ?? null);
  const [flowName, setFlowName] = useState(initialFlow?.name ?? 'New Flow');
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

            {(selectedNode.data.flowType === 'input' ||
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
