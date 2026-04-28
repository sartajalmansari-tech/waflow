<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ServiceBooking;
use App\Models\ServiceBookingAssignment;
use App\Models\ServiceTicket;
use App\Models\ServiceTicketUpdate;
use App\Models\Technician;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ServiceDeskService
{
    public function createTicket(Tenant $tenant, Contact $contact, array $payload): ServiceTicket
    {
        $ticket = ServiceTicket::create([
            'tenant_id' => $tenant->id,
            'contact_id' => $contact->id,
            'ticket_number' => $this->nextTicketNumber($tenant),
            'category' => $payload['category'] ?? 'service',
            'sub_category' => $payload['sub_category'] ?? null,
            'status' => 'open',
            'priority' => $payload['priority'] ?? 'normal',
            'product_name' => $payload['product'] ?? null,
            'quantity' => $this->nullableInt($payload['qty'] ?? null),
            'purchase_date' => $payload['purchase_date'] ?? null,
            'delivery_date' => $payload['delivery_date'] ?? null,
            'invoice_url' => $payload['invoice_url'] ?? null,
            'purchase_source' => $payload['purchase_from'] ?? null,
            'address' => $payload['address'] ?? null,
            'city' => $payload['city'] ?? null,
            'state' => $payload['state'] ?? null,
            'pincode' => $payload['pincode'] ?? null,
            'meta' => $payload,
        ]);

        $this->updateTicketLog($tenant, $ticket, 'ticket_created', $payload);

        return $ticket;
    }

    public function lookupTicket(Tenant $tenant, string $ticketNumber): ?ServiceTicket
    {
        return ServiceTicket::where('tenant_id', $tenant->id)
            ->where('ticket_number', trim($ticketNumber))
            ->first();
    }

    public function createOrRescheduleBooking(
        Tenant $tenant,
        ServiceTicket $ticket,
        Carbon $slotAt,
        string $bookingType,
        bool $isReschedule = false
    ): ServiceBooking {
        return DB::transaction(function () use ($tenant, $ticket, $slotAt, $bookingType, $isReschedule) {
            $booking = $ticket->bookings()
                ->whereIn('status', ['pending_assignment', 'assigned', 'accepted', 'rescheduled', 'scheduled'])
                ->latest('id')
                ->first();

            $this->assertSlotAvailability(
                $tenant,
                $slotAt,
                $bookingType,
                $isReschedule ? $booking?->id : null
            );

            if ($booking && $isReschedule) {
                $previousTechnicianId = (int) $booking->technician_id;
                $hadAcceptedTechnician = in_array($booking->status, ['accepted', 'assigned'], true) && $previousTechnicianId > 0;

                $booking->update([
                    'slot_at' => $slotAt,
                    'status' => 'rescheduled',
                    'reschedule_count' => (int) $booking->reschedule_count + 1,
                    'technician_id' => ($bookingType === 'paid_on_site' && $hadAcceptedTechnician) ? $previousTechnicianId : null,
                    'visit_id' => $hadAcceptedTechnician ? $booking->visit_id : null,
                ]);
            } else {
                $booking = ServiceBooking::create([
                    'tenant_id' => $tenant->id,
                    'service_ticket_id' => $ticket->id,
                    'booking_type' => $bookingType,
                    'status' => 'pending_assignment',
                    'slot_at' => $slotAt,
                    'city' => $ticket->city,
                    'state' => $ticket->state,
                    'pincode' => $ticket->pincode,
                    'meta' => [],
                ]);
            }

            $this->updateTicketLog($tenant, $ticket, $isReschedule ? 'slot_rescheduled' : 'slot_booked', [
                'slot_at' => $slotAt->toDateTimeString(),
                'booking_type' => $bookingType,
            ]);

            if ($bookingType === 'paid_on_site') {
                if ($isReschedule && (int) $booking->technician_id > 0) {
                    $booking->update([
                        'status' => 'accepted',
                        'visit_id' => $booking->visit_id ?: $this->nextVisitId($tenant),
                    ]);

                    $this->updateTicketLog($tenant, $ticket, 'technician_reschedule_notified', [
                        'booking_id' => $booking->id,
                        'technician_id' => $booking->technician_id,
                    ]);
                } else {
                    $this->assignNextTechnician($tenant, $booking);
                }
            } else {
                $booking->update([
                    'status' => 'scheduled',
                    'technician_id' => null,
                ]);
            }

            return $booking->refresh();
        });
    }

    public function technicianRespond(
        Tenant $tenant,
        ServiceBooking $booking,
        Technician $technician,
        string $action,
        ?string $reason = null
    ): ServiceBooking {
        return DB::transaction(function () use ($tenant, $booking, $technician, $action, $reason) {
            $assignment = ServiceBookingAssignment::where('tenant_id', $tenant->id)
                ->where('service_booking_id', $booking->id)
                ->where('technician_id', $technician->id)
                ->latest('id')
                ->firstOrFail();

            if ($action === 'accept') {
                $assignment->update([
                    'status' => 'accepted',
                    'responded_at' => now(),
                ]);

                $booking->update([
                    'status' => 'accepted',
                    'technician_id' => $technician->id,
                    'visit_id' => $booking->visit_id ?: $this->nextVisitId($tenant),
                ]);

                $this->updateTicketLog($tenant, $booking->ticket, 'technician_accepted', [
                    'technician_id' => $technician->id,
                    'booking_id' => $booking->id,
                ]);

                return $booking->refresh();
            }

            $assignment->update([
                'status' => 'rejected',
                'rejection_reason' => $reason ?: 'Rejected by technician',
                'responded_at' => now(),
            ]);

            $booking->update([
                'status' => 'pending_assignment',
                'technician_id' => null,
            ]);

            $this->updateTicketLog($tenant, $booking->ticket, 'technician_rejected', [
                'technician_id' => $technician->id,
                'booking_id' => $booking->id,
                'reason' => $reason,
            ]);

            $alreadyOfferedIds = ServiceBookingAssignment::where('tenant_id', $tenant->id)
                ->where('service_booking_id', $booking->id)
                ->pluck('technician_id')
                ->all();

            $excludeIds = array_values(array_unique(array_merge($alreadyOfferedIds, [$technician->id])));

            $this->assignNextTechnician($tenant, $booking, $excludeIds);

            return $booking->refresh();
        });
    }

    public function issueServiceOtp(ServiceBooking $booking): ServiceBooking
    {
        $otp = (string) random_int(100000, 999999);

        $booking->update([
            'service_otp' => $otp,
            'otp_sent_at' => now(),
        ]);

        $this->updateTicketLog($booking->tenant, $booking->ticket, 'service_otp_issued', [
            'booking_id' => $booking->id,
        ]);

        return $booking->refresh();
    }

    public function completeByOtp(ServiceBooking $booking, string $otp, bool $customerConfirmed): ServiceBooking
    {
        if ((string) $booking->service_otp !== trim($otp)) {
            throw new \RuntimeException('Invalid OTP.');
        }

        return DB::transaction(function () use ($booking, $customerConfirmed) {
            $booking->update([
                'status' => 'completed',
                'customer_confirmed_at' => $customerConfirmed ? now() : null,
            ]);

            $ticket = $booking->ticket;

            if ($customerConfirmed) {
                $ticket->update([
                    'status' => 'closed',
                    'closed_at' => now(),
                ]);
                $activity = 'installation_completed_confirmed';
            } else {
                $ticket->update([
                    'status' => 'escalated',
                ]);
                $activity = 'installation_completion_disputed';
            }

            $this->updateTicketLog($booking->tenant, $ticket, $activity, [
                'booking_id' => $booking->id,
                'customer_confirmed' => $customerConfirmed,
            ]);

            return $booking->refresh();
        });
    }

    public function availableSlots(Tenant $tenant, Carbon $from, int $days = 10): array
    {
        $end = $from->copy()->addDays($days)->endOfDay();
        $taken = ServiceBooking::where('tenant_id', $tenant->id)
            ->whereBetween('slot_at', [$from, $end])
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->pluck('slot_at')
            ->map(fn ($value) => Carbon::parse($value)->format('Y-m-d H:i'))
            ->all();

        $slots = [];
        $cursor = $from->copy()->startOfDay();
        while ($cursor <= $end) {
            foreach ([10, 12, 14, 16, 18] as $hour) {
                $candidate = $cursor->copy()->setTime($hour, 0);
                if ($candidate->isPast()) {
                    continue;
                }

                $slotKey = $candidate->format('Y-m-d H:i');
                if (!in_array($slotKey, $taken, true)) {
                    $slots[] = $candidate->toIso8601String();
                }
            }

            $cursor->addDay();
        }

        return $slots;
    }

    private function assertSlotAvailability(
        Tenant $tenant,
        Carbon $slotAt,
        string $bookingType,
        ?int $excludeBookingId = null
    ): void
    {
        $conflict = ServiceBooking::where('tenant_id', $tenant->id)
            ->where('booking_type', $bookingType)
            ->where('slot_at', $slotAt)
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->when($excludeBookingId, fn ($query) => $query->where('id', '!=', $excludeBookingId))
            ->exists();

        if ($conflict) {
            throw new \RuntimeException('Selected slot is not available.');
        }
    }

    private function assignNextTechnician(Tenant $tenant, ServiceBooking $booking, array $excludeTechnicianIds = []): ?Technician
    {
        $technician = Technician::where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->when($booking->city, fn ($q) => $q->where('city', $booking->city))
            ->when($booking->state, fn ($q) => $q->where('state', $booking->state))
            ->when($excludeTechnicianIds, fn ($q) => $q->whereNotIn('id', $excludeTechnicianIds))
            ->orderByRaw('last_assigned_at is null desc')
            ->orderBy('last_assigned_at')
            ->orderBy('id')
            ->first();

        if (!$technician) {
            $booking->update(['status' => 'escalated']);
            $this->updateTicketLog($tenant, $booking->ticket, 'technician_not_found', [
                'booking_id' => $booking->id,
            ]);

            return null;
        }

        $booking->update([
            'technician_id' => $technician->id,
            'status' => 'assigned',
        ]);

        ServiceBookingAssignment::create([
            'tenant_id' => $tenant->id,
            'service_booking_id' => $booking->id,
            'technician_id' => $technician->id,
            'status' => 'offered',
        ]);

        $technician->update([
            'last_assigned_at' => now(),
        ]);

        $this->updateTicketLog($tenant, $booking->ticket, 'technician_assigned', [
            'booking_id' => $booking->id,
            'technician_id' => $technician->id,
        ]);

        return $technician;
    }

    private function updateTicketLog(Tenant $tenant, ServiceTicket $ticket, string $activity, array $payload = []): void
    {
        ServiceTicketUpdate::create([
            'tenant_id' => $tenant->id,
            'service_ticket_id' => $ticket->id,
            'actor_type' => 'system',
            'activity' => $activity,
            'payload' => $payload,
        ]);
    }

    private function nextTicketNumber(Tenant $tenant): string
    {
        $prefix = strtoupper(Str::slug($tenant->slug ?: $tenant->name, ''));
        $prefix = substr($prefix, 0, 6) ?: 'WFLOW';
        $date = now()->format('ymd');
        $count = ServiceTicket::where('tenant_id', $tenant->id)
            ->whereDate('created_at', now()->toDateString())
            ->count() + 1;

        return sprintf('%s-%s-%04d', $prefix, $date, $count);
    }

    private function nextVisitId(Tenant $tenant): string
    {
        $prefix = strtoupper(substr($tenant->slug ?: 'visit', 0, 4));
        $prefix = $prefix !== '' ? $prefix : 'VISI';

        return sprintf('%s-%s-%04d', $prefix, now()->format('ymd'), random_int(1, 9999));
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
