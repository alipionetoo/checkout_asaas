<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('request_nonces', function (Blueprint $table) { $table->id(); $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete(); $table->string('nonce'); $table->timestamps(); $table->unique(['tenant_id','nonce']); }); } public function down(): void { Schema::dropIfExists('request_nonces'); }};
