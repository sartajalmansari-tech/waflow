<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});
Route::view('/privacy-policy', 'pages.privacy');
Route::view('/terms', 'pages.terms');
Route::view('/data-deletion', 'pages.deletion');

Route::get('/test-flow', function () {

    $flow = \App\Models\Flow::latest()->first();
    $start = \App\Models\FlowNode::where('type','start')->first();

    $exec = \App\Models\FlowExecution::create([
        'flow_id' => $flow->id,
        'tenant_id' => 1,
        'contact_phone' => '918898275411',
        'current_node_id' => $start->id,
        'status' => 'running',
        'context' => []
    ]);

    app(\App\Services\UniversalFlowEngine::class)
        ->run($exec->id, "hi");

    return "Flow started ✅";
});