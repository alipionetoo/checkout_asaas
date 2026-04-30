<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('tenant_secrets', function (Blueprint $table) { $table->id(); $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete(); $table->text('secret'); $table->timestamps(); }); } public function down(): void { Schema::dropIfExists('tenant_secrets'); }};
