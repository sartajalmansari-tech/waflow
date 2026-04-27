<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('name');
            $table->string('status')->default('trial')->after('slug')->index();
            $table->string('plan')->default('starter')->after('status')->index();
            $table->string('owner_name')->nullable()->after('plan');
            $table->string('owner_email')->nullable()->after('owner_name');
            $table->string('billing_email')->nullable()->after('owner_email');
            $table->string('timezone')->default('Asia/Kolkata')->after('billing_email');
            $table->string('locale', 10)->default('en')->after('timezone');
            $table->unsignedInteger('monthly_message_limit')->default(1000)->after('locale');
            $table->string('api_key_prefix', 32)->nullable()->after('api_key')->index();
            $table->string('api_key_hash', 64)->nullable()->after('api_key_prefix')->unique();
            $table->timestamp('api_key_last_used_at')->nullable()->after('api_key_hash');
            $table->string('whatsapp_business_account_id')->nullable()->after('api_key_last_used_at');
            $table->string('whatsapp_phone_id')->nullable()->after('whatsapp_business_account_id')->index();
            $table->text('whatsapp_access_token')->nullable()->after('whatsapp_phone_id');
            $table->string('webhook_verify_token')->nullable()->after('whatsapp_access_token')->index();
            $table->json('settings')->nullable()->after('webhook_verify_token');
            $table->timestamp('trial_ends_at')->nullable()->after('settings');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique('tenants_slug_unique');
            $table->dropUnique('tenants_api_key_hash_unique');
            $table->dropIndex('tenants_status_index');
            $table->dropIndex('tenants_plan_index');
            $table->dropIndex('tenants_api_key_prefix_index');
            $table->dropIndex('tenants_whatsapp_phone_id_index');
            $table->dropIndex('tenants_webhook_verify_token_index');
            $table->dropColumn([
                'slug',
                'status',
                'plan',
                'owner_name',
                'owner_email',
                'billing_email',
                'timezone',
                'locale',
                'monthly_message_limit',
                'api_key_prefix',
                'api_key_hash',
                'api_key_last_used_at',
                'whatsapp_business_account_id',
                'whatsapp_phone_id',
                'whatsapp_access_token',
                'webhook_verify_token',
                'settings',
                'trial_ends_at',
            ]);
        });
    }
};
