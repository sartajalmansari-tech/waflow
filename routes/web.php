<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FlowController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\TemplateController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\TestDataController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));

Route::view('/privacy-policy', 'pages.privacy');
Route::view('/terms', 'pages.terms');
Route::view('/data-deletion', 'pages.deletion');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
});

Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('role:dashboard.view')
        ->name('dashboard');

    Route::get('/flows', [FlowController::class, 'index'])
        ->middleware('role:flows.view')
        ->name('flows.index');
    Route::get('/events', [EventController::class, 'index'])
        ->middleware('role:flows.view')
        ->name('events.index');
    Route::post('/events/triggers', [EventController::class, 'store'])
        ->middleware('role:flows.manage')
        ->name('events.triggers.store');
    Route::put('/events/triggers/{trigger}', [EventController::class, 'update'])
        ->middleware('role:flows.manage')
        ->name('events.triggers.update');
    Route::delete('/events/triggers/{trigger}', [EventController::class, 'destroy'])
        ->middleware('role:flows.manage')
        ->name('events.triggers.destroy');
    Route::put('/events/behavior', [EventController::class, 'updateBehavior'])
        ->middleware('role:flows.manage')
        ->name('events.behavior.update');
    Route::post('/flows', [FlowController::class, 'createDraft'])
        ->middleware('role:flows.manage')
        ->name('flows.create');
    Route::post('/flows/save', [FlowController::class, 'store'])
        ->middleware('role:flows.manage')
        ->name('flows.store');
    Route::delete('/flows/{flow}', [FlowController::class, 'destroy'])
        ->middleware('role:flows.manage')
        ->name('flows.destroy');
    Route::get('/flows/{flow}/builder', [FlowController::class, 'builder'])
        ->middleware('role:flows.view')
        ->name('flows.builder');
    Route::get('/flow-builder', [FlowController::class, 'builder'])
        ->middleware('role:flows.view')
        ->name('flow.builder.latest');

    Route::get('/contacts', [ContactController::class, 'index'])
        ->middleware('role:contacts.view')
        ->name('contacts.index');
    Route::post('/contacts', [ContactController::class, 'store'])
        ->middleware('role:contacts.manage')
        ->name('contacts.store');
    Route::put('/contacts/{contact}', [ContactController::class, 'update'])
        ->middleware('role:contacts.manage')
        ->name('contacts.update');
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])
        ->middleware('role:contacts.manage')
        ->name('contacts.destroy');
    Route::post('/contacts/{contact}/tags', [ContactController::class, 'syncTags'])
        ->middleware('role:contacts.manage')
        ->name('contacts.tags.sync');
    Route::post('/contacts/tags', [ContactController::class, 'storeTag'])
        ->middleware('role:contacts.manage')
        ->name('contacts.tags.store');

    Route::get('/templates', [TemplateController::class, 'index'])
        ->middleware('role:templates.view')
        ->name('templates.index');
    Route::post('/templates', [TemplateController::class, 'store'])
        ->middleware('role:templates.manage')
        ->name('templates.store');
    Route::put('/templates/{template}', [TemplateController::class, 'update'])
        ->middleware('role:templates.manage')
        ->name('templates.update');
    Route::delete('/templates/{template}', [TemplateController::class, 'destroy'])
        ->middleware('role:templates.manage')
        ->name('templates.destroy');
    Route::post('/templates/{template}/sync', [TemplateController::class, 'sync'])
        ->middleware('role:templates.manage')
        ->name('templates.sync');
    Route::post('/templates/sync-from-meta', [TemplateController::class, 'syncFromMeta'])
        ->middleware('role:templates.manage')
        ->name('templates.sync-from-meta');

    Route::get('/inbox', [InboxController::class, 'index'])
        ->middleware('role:inbox.view')
        ->name('inbox.index');
    Route::post('/inbox/conversations', [InboxController::class, 'startConversation'])
        ->middleware('role:inbox.manage')
        ->name('inbox.conversations.start');
    Route::post('/inbox/conversations/{conversation}/messages', [InboxController::class, 'sendMessage'])
        ->middleware('role:inbox.manage')
        ->name('inbox.messages.send');
    Route::patch('/inbox/conversations/{conversation}/status', [InboxController::class, 'updateStatus'])
        ->middleware('role:inbox.manage')
        ->name('inbox.conversations.status');

    Route::get('/team', [TeamController::class, 'index'])
        ->middleware('role:team.view|team.manage')
        ->name('team.index');
    Route::post('/team', [TeamController::class, 'store'])
        ->middleware('role:team.manage')
        ->name('team.store');
    Route::put('/team/{user}', [TeamController::class, 'update'])
        ->middleware('role:team.manage')
        ->name('team.update');
    Route::delete('/team/{user}', [TeamController::class, 'destroy'])
        ->middleware('role:team.manage')
        ->name('team.destroy');

    Route::get('/settings', [SettingsController::class, 'index'])
        ->middleware('role:settings.view|settings.manage')
        ->name('settings.index');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])
        ->middleware('role:settings.manage')
        ->name('settings.profile.update');
    Route::put('/settings/messaging', [SettingsController::class, 'updateMessaging'])
        ->middleware('role:settings.manage')
        ->name('settings.messaging.update');
    Route::post('/settings/messaging/verify', [SettingsController::class, 'verifyMessaging'])
        ->middleware('role:settings.manage')
        ->name('settings.messaging.verify');
    Route::post('/settings/channels', [SettingsController::class, 'storeChannel'])
        ->middleware('role:settings.manage')
        ->name('settings.channels.store');
    Route::put('/settings/channels/{channel}', [SettingsController::class, 'updateChannel'])
        ->middleware('role:settings.manage')
        ->name('settings.channels.update');
    Route::delete('/settings/channels/{channel}', [SettingsController::class, 'destroyChannel'])
        ->middleware('role:settings.manage')
        ->name('settings.channels.destroy');
    Route::post('/settings/channels/{channel}/default', [SettingsController::class, 'setDefaultChannel'])
        ->middleware('role:settings.manage')
        ->name('settings.channels.default');
    Route::post('/settings/api-key/regenerate', [SettingsController::class, 'regenerateApiKey'])
        ->middleware('role:settings.manage')
        ->name('settings.api-key.regenerate');

    Route::post('/test-data/install', [TestDataController::class, 'install'])
        ->middleware('role:demo.manage')
        ->name('test-data.install');

    Route::get('/tenants', [TenantController::class, 'index'])
        ->middleware('role:tenants.manage')
        ->name('tenants.index');
    Route::post('/tenants', [TenantController::class, 'store'])
        ->middleware('role:tenants.manage')
        ->name('tenants.store');
    Route::put('/tenants/{tenant}', [TenantController::class, 'update'])
        ->middleware('role:tenants.manage')
        ->name('tenants.update');
    Route::delete('/tenants/{tenant}', [TenantController::class, 'destroy'])
        ->middleware('role:tenants.manage')
        ->name('tenants.destroy');
    Route::post('/tenants/{tenant}/switch', [TenantController::class, 'switch'])
        ->middleware('role:tenants.manage|settings.manage')
        ->name('tenants.switch');
});
