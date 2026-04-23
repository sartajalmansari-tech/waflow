<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\WebhookController;

Route::post('/events', [EventController::class, 'receive']);
Route::post('/webhook/whatsapp', [WebhookController::class, 'receive']);
Route::get('/webhook/whatsapp', [WebhookController::class, 'verify']);