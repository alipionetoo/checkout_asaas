<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('checkout_sessions', function (Blueprint $table) {
            $table->foreignId('service_id')->nullable()->after('tenant_id')->constrained('tenant_services')->nullOnDelete();
            $table->string('kind')->default('ONE_TIME')->after('amount');
            $table->string('asaas_subscription_id')->nullable()->after('asaas_checkout_id');
        });
    }

    public function down(): void {
        Schema::table('checkout_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_id');
            $table->dropColumn(['kind', 'asaas_subscription_id']);
        });
    }
};
