<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->string('meta_template_id')->nullable()->after('status')->index();
            $table->timestamp('last_synced_from_meta_at')->nullable()->after('synced_at');
            $table->text('external_status_reason')->nullable()->after('last_error');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_templates', function (Blueprint $table) {
            $table->dropIndex('whatsapp_templates_meta_template_id_index');
            $table->dropColumn([
                'meta_template_id',
                'last_synced_from_meta_at',
                'external_status_reason',
            ]);
        });
    }
};

