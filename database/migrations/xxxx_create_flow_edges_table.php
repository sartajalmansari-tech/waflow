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
        Schema::create('flow_edges', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('flow_id');
    $table->unsignedBigInteger('from_node_id');
    $table->unsignedBigInteger('to_node_id');

    // condition logic
    $table->string('field')->nullable();     // reply / amount
    $table->string('operator')->nullable();  // =, >, <, contains
    $table->string('value')->nullable();     // yes, 1000

    $table->timestamps();
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('flow_edges');
    }
};
