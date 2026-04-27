<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_messages', function (Blueprint $table) {
            $table->string('provider_message_id')->nullable()->after('message_type')->index();
            $table->string('delivery_status')->nullable()->after('provider_message_id')->index();
            $table->text('delivery_error')->nullable()->after('delivery_status');
        });
    }

    public function down(): void
    {
        Schema::table('conversation_messages', function (Blueprint $table) {
            $table->dropIndex('conversation_messages_provider_message_id_index');
            $table->dropIndex('conversation_messages_delivery_status_index');
            $table->dropColumn([
                'provider_message_id',
                'delivery_status',
                'delivery_error',
            ]);
        });
    }
};
