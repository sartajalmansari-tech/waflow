<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\ServiceTicket;
use App\Models\Technician;
use App\Services\ServiceDeskService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ServiceDeskController extends Controller
{
    public function createTicket(Request $request, ServiceDeskService $serviceDesk)
    {
        $tenant = $request->attributes->get('tenant');
        if (!$tenant) {
            return response()->json(['message' => 'Valid tenant API key is required.'], 401);
        }

        $data = $request->validate([
            'phone' => 'required|string|max:30',
            'payload' => 'required|array',
        ]);

        $contact = \App\Models\Contact::firstOrCreate(
            ['tenant_id' => $tenant->id, 'phone' => $data['phone']],
            ['name' => data_get($data['payload'], 'name'), 'meta' => []]
        );

        $ticket = $serviceDesk->createTicket($tenant, $contact, $data['payload']);

        return response()->json([
            'status' => 'ok',
            'ticket_number' => $ticket->ticket_number,
            'ticket_id' => $ticket->id,
        ]);
    }

    public function availableSlots(Request $request, ServiceDeskService $serviceDesk)
    {
        $tenant = $request->attributes->get('tenant');
        if (!$tenant) {
            return response()->json(['message' => 'Valid tenant API key is required.'], 401);
        }

        $days = max(1, min(30, (int) $request->query('days', 10)));
        $slots = $serviceDesk->availableSlots($tenant, Carbon::now(), $days);

        return response()->json([
            'status' => 'ok',
            'slots' => $slots,
        ]);
    }

    public function bookSlot(Request $request, ServiceDeskService $serviceDesk)
    {
        $tenant = $request->attributes->get('tenant');
        if (!$tenant) {
            return response()->json(['message' => 'Valid tenant API key is required.'], 401);
        }

        $data = $request->validate([
            'ticket_number' => 'required|string|max:100',
            'slot_at' => 'required|date',
            'booking_type' => 'nullable|in:free_video,paid_on_site',
            'reschedule' => 'nullable|boolean',
        ]);

        $ticket = ServiceTicket::where('tenant_id', $tenant->id)
            ->where('ticket_number', $data['ticket_number'])
            ->first();

        if (!$ticket) {
            return response()->json(['message' => 'Ticket not found.'], 404);
        }

        $booking = $serviceDesk->createOrRescheduleBooking(
            $tenant,
            $ticket,
            Carbon::parse($data['slot_at']),
            $data['booking_type'] ?? 'free_video',
            (bool) ($data['reschedule'] ?? false)
        );

        return response()->json([
            'status' => 'ok',
            'booking_id' => $booking->id,
            'visit_id' => $booking->visit_id,
            'slot_at' => optional($booking->slot_at)->toDateTimeString(),
        ]);
    }

    public function technicianResponse(Request $request, ServiceDeskService $serviceDesk)
    {
        $tenant = $request->attributes->get('tenant');
        if (!$tenant) {
            return response()->json(['message' => 'Valid tenant API key is required.'], 401);
        }

        $data = $request->validate([
            'booking_id' => 'required|integer',
            'technician_id' => 'required|integer',
            'action' => 'required|in:accept,reject',
            'reason' => 'nullable|string|max:1000',
        ]);

        $booking = ServiceBooking::where('tenant_id', $tenant->id)->find($data['booking_id']);
        $technician = Technician::where('tenant_id', $tenant->id)->find($data['technician_id']);
        if (!$booking || !$technician) {
            return response()->json(['message' => 'Booking or technician not found.'], 404);
        }

        $booking = $serviceDesk->technicianRespond(
            $tenant,
            $booking,
            $technician,
            $data['action'],
            $data['reason'] ?? null
        );

        return response()->json([
            'status' => 'ok',
            'booking_status' => $booking->status,
            'visit_id' => $booking->visit_id,
            'assigned_technician_id' => $booking->technician_id,
        ]);
    }

    public function completeWithOtp(Request $request, ServiceDeskService $serviceDesk)
    {
        $tenant = $request->attributes->get('tenant');
        if (!$tenant) {
            return response()->json(['message' => 'Valid tenant API key is required.'], 401);
        }

        $data = $request->validate([
            'booking_id' => 'required|integer',
            'otp' => 'required|string|max:10',
            'customer_confirmed' => 'required|boolean',
        ]);

        $booking = ServiceBooking::where('tenant_id', $tenant->id)->find($data['booking_id']);
        if (!$booking) {
            return response()->json(['message' => 'Booking not found.'], 404);
        }

        try {
            $booking = $serviceDesk->completeByOtp($booking, $data['otp'], (bool) $data['customer_confirmed']);
        } catch (\Throwable $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'status' => 'ok',
            'booking_status' => $booking->status,
            'ticket_status' => $booking->ticket->status,
        ]);
    }
}
