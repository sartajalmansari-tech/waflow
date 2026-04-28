<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('contact_id')->nullable()->index();
            $table->string('ticket_number')->unique();
            $table->string('category')->default('service')->index();
            $table->string('sub_category')->nullable()->index();
            $table->string('status')->default('open')->index();
            $table->string('priority')->default('normal');
            $table->string('product_name')->nullable();
            $table->unsignedInteger('quantity')->nullable();
            $table->date('purchase_date')->nullable();
            $table->date('delivery_date')->nullable();
            $table->string('invoice_url')->nullable();
            $table->string('purchase_source')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable()->index();
            $table->string('state')->nullable()->index();
            $table->string('pincode', 12)->nullable()->index();
            $table->decimal('charges_amount', 12, 2)->nullable();
            $table->string('payment_status')->default('unpaid')->index();
            $table->string('payment_reference')->nullable()->index();
            $table->json('meta')->nullable();
            $table->foreignId('assigned_agent_id')->nullable()->index();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('service_ticket_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('service_ticket_id')->index();
            $table->string('actor_type')->default('system');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('activity');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('technicians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('name');
            $table->string('phone', 30);
            $table->string('email')->nullable();
            $table->string('city')->nullable()->index();
            $table->string('state')->nullable()->index();
            $table->string('pincode', 12)->nullable()->index();
            $table->string('status')->default('active')->index();
            $table->json('skills')->nullable();
            $table->timestamp('last_assigned_at')->nullable();
            $table->timestamps();
        });

        Schema::create('service_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('service_ticket_id')->index();
            $table->foreignId('technician_id')->nullable()->index();
            $table->string('booking_type')->default('free_video')->index();
            $table->string('status')->default('pending_assignment')->index();
            $table->dateTime('slot_at')->index();
            $table->string('city')->nullable()->index();
            $table->string('state')->nullable()->index();
            $table->string('pincode', 12)->nullable()->index();
            $table->unsignedInteger('reschedule_count')->default(0);
            $table->string('visit_id')->nullable()->unique();
            $table->string('service_otp', 10)->nullable();
            $table->timestamp('otp_sent_at')->nullable();
            $table->timestamp('customer_confirmed_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'slot_at', 'booking_type'], 'service_booking_slot_type_index');
        });

        Schema::create('service_booking_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('service_booking_id')->index();
            $table->foreignId('technician_id')->index();
            $table->string('status')->default('offered')->index();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_booking_assignments');
        Schema::dropIfExists('service_bookings');
        Schema::dropIfExists('technicians');
        Schema::dropIfExists('service_ticket_updates');
        Schema::dropIfExists('service_tickets');
    }
};
