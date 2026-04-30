<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('webhook_events', function (Blueprint $table) { $table->id(); $table->string('provider'); $table->string('event_type'); $table->string('provider_event_id')->nullable(); $table->json('payload'); $table->string('status')->default('RECEIVED'); $table->timestamps(); $table->unique(['provider','provider_event_id']); }); } public function down(): void { Schema::dropIfExists('webhook_events'); }};
