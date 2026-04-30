<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('checkout_sessions', function (Blueprint $table) {
            $table->string('idempotency_key')->nullable()->after('external_reference');
            $table->string('request_hash')->nullable()->after('idempotency_key');
            $table->string('asaas_customer_id')->nullable()->after('asaas_checkout_id');

            $table->unique(['tenant_id', 'idempotency_key']);
        });
    }

    public function down(): void {
        Schema::table('checkout_sessions', function (Blueprint $table) {
            $table->dropUnique('checkout_sessions_tenant_id_idempotency_key_unique');
            $table->dropColumn(['idempotency_key', 'request_hash', 'asaas_customer_id']);
        });
    }
};
