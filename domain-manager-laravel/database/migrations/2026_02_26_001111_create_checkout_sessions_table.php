<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('checkout_sessions', function (Blueprint $table) { $table->id(); $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete(); $table->string('external_reference')->nullable()->index(); $table->decimal('amount',12,2); $table->string('status')->default('PENDING'); $table->text('checkout_url')->nullable(); $table->string('asaas_checkout_id')->nullable(); $table->json('raw_provider')->nullable(); $table->timestamps(); }); } public function down(): void { Schema::dropIfExists('checkout_sessions'); }};
