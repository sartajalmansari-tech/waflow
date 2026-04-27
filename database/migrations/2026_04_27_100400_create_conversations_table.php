<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('contact_id')->nullable()->index();
            $table->string('phone')->index();
            $table->string('status')->default('open');
            $table->string('channel')->default('whatsapp');
            $table->string('assigned_to')->nullable();
            $table->text('last_message_preview')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('unread_count')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'phone', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
