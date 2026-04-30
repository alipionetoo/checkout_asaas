<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('tenants', function (Blueprint $table) { $table->id(); $table->string('domain')->unique(); $table->string('name'); $table->string('public_key')->unique(); $table->string('secret_ref'); $table->string('status')->default('active'); $table->text('asaas_api_key')->nullable(); $table->timestamps(); }); } public function down(): void { Schema::dropIfExists('tenants'); }};
