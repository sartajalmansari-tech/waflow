import React, { useState } from "react";
import ReactFlow, { addEdge } from "reactflow";

export default function FlowBuilder() {
  const [nodes, setNodes] = useState([]);
  const [edges, setEdges] = useState([]);

  const onConnect = (params) => setEdges((eds) => addEdge(params, eds));

  const saveFlow = async () => {
    await fetch("/api/flow/save", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ name: "Test Flow", nodes, edges }),
    });
    alert("Saved");
  };

  return (
    <div style={{ height: 600 }}>
      <button onClick={saveFlow}>Save</button>
      <ReactFlow nodes={nodes} edges={edges} onConnect={onConnect} />
    </div>
  );
}