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
       Schema::create('flow_nodes', function (Blueprint $table) {
    $table->id();
    $table->foreignId('flow_id');
    $table->string('type');
    $table->json('config');
    $table->unsignedBigInteger('next_node_id')->nullable();
    $table->timestamps(); // ✅ ADD THIS
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('flow_nodes');
    }
};
