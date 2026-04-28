<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->string('name');
            $table->string('channel_key', 80);
            $table->string('whatsapp_business_account_id')->nullable();
            $table->string('whatsapp_phone_id')->nullable()->index();
            $table->text('whatsapp_access_token')->nullable();
            $table->string('webhook_verify_token')->nullable();
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'channel_key']);
            $table->unique(['tenant_id', 'whatsapp_phone_id']);
        });

        Schema::table('flows', function (Blueprint $table) {
            $table->foreignId('default_whatsapp_channel_id')->nullable()->after('is_active')->index();
        });

        Schema::table('flow_triggers', function (Blueprint $table) {
            $table->foreignId('whatsapp_channel_id')->nullable()->after('flow_id')->index();
        });

        Schema::table('flow_executions', function (Blueprint $table) {
            $table->foreignId('whatsapp_channel_id')->nullable()->after('flow_id')->index();
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('whatsapp_channel_id')->nullable()->after('channel')->index();
            $table->dropUnique('conversations_tenant_id_phone_channel_unique');
            $table->unique(
                ['tenant_id', 'phone', 'channel', 'whatsapp_channel_id'],
                'conversations_tenant_phone_channel_channelid_unique'
            );
        });

        Schema::table('conversation_messages', function (Blueprint $table) {
            $table->foreignId('whatsapp_channel_id')->nullable()->after('message_type')->index();
        });
    }

    public function down(): void
    {
        Schema::table('conversation_messages', function (Blueprint $table) {
            $table->dropIndex('conversation_messages_whatsapp_channel_id_index');
            $table->dropColumn('whatsapp_channel_id');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropUnique('conversations_tenant_phone_channel_channelid_unique');
            $table->dropIndex('conversations_whatsapp_channel_id_index');
            $table->dropColumn('whatsapp_channel_id');
            $table->unique(['tenant_id', 'phone', 'channel']);
        });

        Schema::table('flow_executions', function (Blueprint $table) {
            $table->dropIndex('flow_executions_whatsapp_channel_id_index');
            $table->dropColumn('whatsapp_channel_id');
        });

        Schema::table('flow_triggers', function (Blueprint $table) {
            $table->dropIndex('flow_triggers_whatsapp_channel_id_index');
            $table->dropColumn('whatsapp_channel_id');
        });

        Schema::table('flows', function (Blueprint $table) {
            $table->dropIndex('flows_default_whatsapp_channel_id_index');
            $table->dropColumn('default_whatsapp_channel_id');
        });

        Schema::dropIfExists('whatsapp_channels');
    }
};

