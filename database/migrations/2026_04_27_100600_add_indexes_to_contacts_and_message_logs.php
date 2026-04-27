<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->unique(['tenant_id', 'phone']);
        });

        Schema::table('message_logs', function (Blueprint $table) {
            $table->index(['tenant_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropUnique('contacts_tenant_id_phone_unique');
        });

        Schema::table('message_logs', function (Blueprint $table) {
            $table->dropIndex('message_logs_tenant_id_phone_index');
        });
    }
};
