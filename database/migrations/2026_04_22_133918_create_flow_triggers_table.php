<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('flow_triggers', function (Blueprint $table) {
    $table->id();
    $table->foreignId('tenant_id');
    $table->string('event_name');
    $table->json('conditions')->nullable();
    $table->foreignId('flow_id');
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('flow_triggers');
    }
};
