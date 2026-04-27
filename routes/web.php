<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FlowController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TenantController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('dashboard'));

Route::view('/privacy-policy', 'pages.privacy');
Route::view('/terms', 'pages.terms');
Route::view('/data-deletion', 'pages.deletion');

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

Route::get('/flows', [FlowController::class, 'index'])->name('flows.index');
Route::post('/flows', [FlowController::class, 'createDraft'])->name('flows.create');
Route::post('/flows/save', [FlowController::class, 'store'])->name('flows.store');
Route::delete('/flows/{flow}', [FlowController::class, 'destroy'])->name('flows.destroy');
Route::get('/flows/{flow}/builder', [FlowController::class, 'builder'])->name('flows.builder');
Route::get('/flow-builder', [FlowController::class, 'builder'])->name('flow.builder.latest');

Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
Route::put('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
Route::post('/contacts/{contact}/tags', [ContactController::class, 'syncTags'])->name('contacts.tags.sync');
Route::post('/contacts/tags', [ContactController::class, 'storeTag'])->name('contacts.tags.store');

Route::get('/templates', [TemplateController::class, 'index'])->name('templates.index');
Route::post('/templates', [TemplateController::class, 'store'])->name('templates.store');
Route::put('/templates/{template}', [TemplateController::class, 'update'])->name('templates.update');
Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])->name('templates.destroy');
Route::post('/templates/{template}/sync', [TemplateController::class, 'sync'])->name('templates.sync');

Route::get('/inbox', [InboxController::class, 'index'])->name('inbox.index');
Route::post('/inbox/conversations', [InboxController::class, 'startConversation'])->name('inbox.conversations.start');
Route::post('/inbox/conversations/{conversation}/messages', [InboxController::class, 'sendMessage'])->name('inbox.messages.send');
Route::patch('/inbox/conversations/{conversation}/status', [InboxController::class, 'updateStatus'])->name('inbox.conversations.status');

Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');
Route::put('/tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])->name('tenants.destroy');
Route::post('/tenants/{tenant}/switch', [TenantController::class, 'switch'])->name('tenants.switch');

Route::get('/test-flow', function () {
    $tenant = request()->attributes->get('tenant');

    $flow = \App\Models\Flow::where('tenant_id', $tenant->id)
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
        'tenant_id' => $tenant->id,
        'contact_phone' => '918898275411',
        'current_node_id' => $start->id,
        'status' => 'running',
        'context' => [],
    ]);

    app(\App\Services\UniversalFlowEngine::class)->run($exec->id, null);

    return 'Flow started';
});
