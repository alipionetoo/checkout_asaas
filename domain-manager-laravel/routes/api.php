<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminAuthController;
use App\Http\Controllers\AdminTenantController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\AsaasWebhookController;
use App\Http\Controllers\WidgetController;

Route::get('/health', fn() => ['ok' => true, 'service' => 'domain-manager-laravel']);

Route::post('/admin/login', [AdminAuthController::class, 'login']);
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/admin/tenants', [AdminTenantController::class, 'index']);
    Route::get('/admin/metrics', [AdminTenantController::class, 'metrics']);
    Route::get('/admin/charges', [AdminTenantController::class, 'charges']);
    Route::post('/admin/charges/{id}/sync', [AdminTenantController::class, 'syncCharge']);
    Route::post('/admin/charges/{id}/resend', [AdminTenantController::class, 'resendCharge']);
    Route::delete('/admin/charges/{id}', [AdminTenantController::class, 'destroyCharge']);

    Route::post('/admin/tenants', [AdminTenantController::class, 'store']);
    Route::get('/admin/tenants/{id}/dashboard', [AdminTenantController::class, 'tenantDashboard']);
    Route::patch('/admin/tenants/{id}', [AdminTenantController::class, 'updateTenant']);
    Route::delete('/admin/tenants/{id}', [AdminTenantController::class, 'destroyTenant']);
    Route::post('/admin/tenants/{id}/asaas-key', [AdminTenantController::class, 'updateAsaasKey']);
    Route::post('/admin/tenants/{id}/webhook/sync', [AdminTenantController::class, 'syncAsaasWebhook']);
    Route::post('/admin/tenants/{id}/webhook/test', [AdminTenantController::class, 'testAsaasWebhook']);
    Route::get('/admin/tenants/{id}/integration', [AdminTenantController::class, 'integrationKit']);
    Route::get('/admin/tenants/{id}/appearance', [AdminTenantController::class, 'getCheckoutAppearance']);
    Route::post('/admin/tenants/{id}/appearance', [AdminTenantController::class, 'updateCheckoutAppearance']);
    Route::post('/admin/tenants/{id}/appearance/test-link', [AdminTenantController::class, 'createAppearanceTestCheckout']);
    Route::post('/admin/tenants/{id}/modules', [AdminTenantController::class, 'addModule']);
    Route::post('/admin/tenants/{id}/services', [AdminTenantController::class, 'addService']);
    Route::delete('/admin/tenants/{id}/services/{serviceId}', [AdminTenantController::class, 'destroyService']);
    Route::post('/admin/tenants/{id}/rotate-secret', [AdminTenantController::class, 'rotateSecret']);
});

Route::post('/v1/checkout/session', [CheckoutController::class, 'createSession']);
Route::post('/checkout/session', [CheckoutController::class, 'createSession']);
Route::post('/webhooks/asaas', [AsaasWebhookController::class, 'handle']);
Route::post('/asaas/webhook', [AsaasWebhookController::class, 'handle']);
Route::post('/asaas/webhook/{tenantId}', [AsaasWebhookController::class, 'handleTenant']);
Route::post('/webhooks/asaas/{tenantId}', [AsaasWebhookController::class, 'handleTenantCompat']);
Route::get('/widget.js', [WidgetController::class, 'script']);
Route::post('/v1/widget/token', [WidgetController::class, 'token']);
