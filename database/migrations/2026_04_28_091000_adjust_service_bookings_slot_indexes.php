<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('service_bookings')) {
            return;
        }

        try {
            DB::statement('ALTER TABLE service_bookings DROP INDEX service_booking_unique_slot_type');
        } catch (\Throwable $exception) {
            // Index may not exist on fresh databases.
        }

        try {
            DB::statement('ALTER TABLE service_bookings ADD INDEX service_booking_slot_type_index (tenant_id, slot_at, booking_type)');
        } catch (\Throwable $exception) {
            // Index may already exist.
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('service_bookings')) {
            return;
        }

        try {
            DB::statement('ALTER TABLE service_bookings DROP INDEX service_booking_slot_type_index');
        } catch (\Throwable $exception) {
            // Index may not exist.
        }

        try {
            DB::statement('ALTER TABLE service_bookings ADD UNIQUE service_booking_unique_slot_type (tenant_id, slot_at, booking_type)');
        } catch (\Throwable $exception) {
            // Legacy index may already be present.
        }
    }
};
