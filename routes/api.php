<?php

use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\ServiceDeskController;
use App\Http\Controllers\Api\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/events', [EventController::class, 'receive']);
Route::post('/webhook/whatsapp', [WebhookController::class, 'receive']);
Route::get('/webhook/whatsapp', [WebhookController::class, 'verify']);
Route::post('/service-desk/tickets', [ServiceDeskController::class, 'createTicket']);
Route::get('/service-desk/slots', [ServiceDeskController::class, 'availableSlots']);
Route::post('/service-desk/slots', [ServiceDeskController::class, 'bookSlot']);
Route::post('/service-desk/technician-response', [ServiceDeskController::class, 'technicianResponse']);
Route::post('/service-desk/complete-with-otp', [ServiceDeskController::class, 'completeWithOtp']);
