<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Tenant;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function receive(Request $request)
    {
        $tenant = Tenant::where('api_key', $request->header('X-API-KEY'))->first();

        $event = Event::create([
            'tenant_id' => $tenant->id,
            'event_name' => $request->event,
            'payload' => $request->data
        ]);

        app(\App\Services\TriggerService::class)->handle($event);
    }
}
