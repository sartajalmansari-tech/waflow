<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::view('/privacy-policy', 'pages.privacy');
Route::view('/terms', 'pages.terms');
Route::view('/data-deletion', 'pages.deletion');

Route::get('/test-flow', function () {
    $flow = \App\Models\Flow::where('tenant_id', 1)
        ->where('is_active', true)
        ->latest('id')
        ->first();

    if (!$flow) {
        return 'No active flow found';
    }

    $start = \App\Models\FlowNode::where('flow_id', $flow->id)
        ->where('type', 'start')
        ->first();

    if (!$start) {
        return 'No start node found';
    }

    $exec = \App\Models\FlowExecution::create([
        'flow_id' => $flow->id,
        'tenant_id' => 1,
        'contact_phone' => '918898275411',
        'current_node_id' => $start->id,
        'status' => 'running',
        'context' => [],
    ]);

    app(\App\Services\UniversalFlowEngine::class)
        ->run($exec->id, null);

    return 'Flow started';
});
