<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('tenant_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('external_ref')->nullable();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('cpf_cnpj')->nullable();
            $table->string('phone')->nullable();
            $table->string('asaas_customer_id')->unique();
            $table->json('raw_provider')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'email']);
            $table->index(['tenant_id', 'cpf_cnpj']);
            $table->unique(['tenant_id', 'external_ref']);
        });
    }

    public function down(): void {
        Schema::dropIfExists('tenant_customers');
    }
};
