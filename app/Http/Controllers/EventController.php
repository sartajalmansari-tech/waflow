<?php

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Tenant;
use App\Services\TriggerService;
use Illuminate\Http\Request;

class EventController extends Controller
{
    public function receive(Request $request)
    {
        $tenant = Tenant::where('api_key', $request->header('X-API-KEY'))->first();

    $event = Event::create([
        'tenant_id' => $tenant->id,
        'event_name' => $request->event,
        'payload' => $request->data ?? [] // safe
    ]);

        app(TriggerService::class)->handle($event);
    }
}