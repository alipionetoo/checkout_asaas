<?php

use App\Http\Controllers\AsaasWebhookController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\WebAdminController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin/login');

// Compatibility runtime endpoints (host root, no /api prefix)
Route::post('/checkout/session', [CheckoutController::class, 'createSession']);
Route::post('/v1/checkout/session', [CheckoutController::class, 'createSession']);
Route::post('/webhooks/asaas', [AsaasWebhookController::class, 'handle']);
Route::post('/asaas/webhook', [AsaasWebhookController::class, 'handle']);
Route::post('/asaas/webhook/{tenantId}', [AsaasWebhookController::class, 'handleTenant']);
Route::post('/webhooks/asaas/{tenantId}', [AsaasWebhookController::class, 'handleTenantCompat']);

// Admin panel
Route::get('/admin/login', [WebAdminController::class, 'loginForm'])->name('admin.login');
Route::post('/admin/login', [WebAdminController::class, 'login']);
Route::get('/admin', [WebAdminController::class, 'dashboard']);
Route::post('/admin/logout', [WebAdminController::class, 'logout']);
Route::post('/admin/tenants', [WebAdminController::class, 'createTenant']);
Route::post('/admin/tenants/{id}/rotate-secret', [WebAdminController::class, 'rotateSecret']);
Route::post('/admin/tenants/{id}/asaas-key', [WebAdminController::class, 'updateAsaasKey']);
Route::post('/admin/tenants/{id}/modules', [WebAdminController::class, 'addModule']);
Route::post('/admin/tenants/{id}/services', [WebAdminController::class, 'addService']);
