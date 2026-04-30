<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('tenants', function (Blueprint $table) {
            $table->text('asaas_webhook_token')->nullable()->after('asaas_api_key');
            $table->text('asaas_webhook_url')->nullable()->after('asaas_webhook_token');
            $table->string('asaas_webhook_id')->nullable()->after('asaas_webhook_url');
            $table->string('asaas_webhook_status')->nullable()->after('asaas_webhook_id');
            $table->timestampTz('asaas_webhook_last_test_at')->nullable()->after('asaas_webhook_status');
        });
    }

    public function down(): void {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn([
                'asaas_webhook_token',
                'asaas_webhook_url',
                'asaas_webhook_id',
                'asaas_webhook_status',
                'asaas_webhook_last_test_at',
            ]);
        });
    }
};
