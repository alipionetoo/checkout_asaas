<?php

namespace Tests\Feature;

use App\Models\CheckoutSession;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Models\TenantService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminTenantControllerTest extends TestCase {
    use RefreshDatabase;

    private static int $tenantCounter = 0;

    private function actingAsAdmin(): void {
        Sanctum::actingAs(User::factory()->create());
    }

    private function createTenant(array $overrides = []): Tenant {
        self::$tenantCounter++;
        $domain = 'tenant' . self::$tenantCounter . '.example.com';

        return Tenant::create(array_merge([
            'domain' => $domain,
            'name' => 'Tenant ' . self::$tenantCounter,
            'description' => 'Descricao original',
            'public_key' => 'pk_live_' . Str::random(40),
            'secret_ref' => 'tenant:' . $domain . ':v1',
            'status' => 'active',
            'asaas_api_key' => null,
        ], $overrides));
    }

    public function test_patch_updates_name_and_description_and_rejects_domain_change(): void {
        $tenant = $this->createTenant();
        $originalDomain = $tenant->domain;
        $this->actingAsAdmin();

        $this->patchJson('/api/admin/tenants/' . $tenant->id, [
            'name' => 'Tenant Atualizado',
            'description' => 'Descricao nova',
        ])
            ->assertOk()
            ->assertJsonPath('tenant.name', 'Tenant Atualizado')
            ->assertJsonPath('tenant.description', 'Descricao nova');

        $tenant->refresh();
        $this->assertSame('Tenant Atualizado', $tenant->name);
        $this->assertSame('Descricao nova', $tenant->description);
        $this->assertSame($originalDomain, $tenant->domain);

        $this->patchJson('/api/admin/tenants/' . $tenant->id, [
            'name' => 'Tenant Atualizado',
            'description' => 'Descricao nova',
            'domain' => 'outro-dominio.com.br',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error', 'domain_is_immutable')
            ->assertJsonPath('errors.domain.0', 'O dominio nao pode ser alterado apos a criacao.');

        $tenant->refresh();
        $this->assertSame($originalDomain, $tenant->domain);
    }

    public function test_store_returns_validation_error_for_duplicate_domain(): void {
        $this->createTenant(['domain' => 'duplicado.com', 'secret_ref' => 'tenant:duplicado.com:v1']);
        $this->actingAsAdmin();

        $this->postJson('/api/admin/tenants', [
            'domain' => 'https://duplicado.com',
            'name' => 'Outro tenant',
            'description' => 'Duplicado',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['domain'])
            ->assertJsonPath('errors.domain.0', 'O dominio informado ja existe.');
    }

    public function test_update_asaas_key_saves_webhook_metadata_when_sync_succeeds(): void {
        $tenant = $this->createTenant();
        $this->actingAsAdmin();

        Http::preventStrayRequests();
        Http::fake([
            'https://api.asaas.com/v3/myAccount' => Http::response(['id' => 'acc_123'], 200),
            'https://api.asaas.com/v3/webhooks' => Http::response(['id' => 'wh_123'], 200),
        ]);

        $this->postJson('/api/admin/tenants/' . $tenant->id . '/asaas-key', [
            'asaasApiKey' => '$aact_prod_test',
        ])
            ->assertOk()
            ->assertJsonPath('hasOwnAsaasKey', true)
            ->assertJsonPath('mode', 'TENANT')
            ->assertJsonPath('webhook.id', 'wh_123')
            ->assertJsonPath('webhook.status', 'active');

        $tenant->refresh();
        $this->assertSame('$aact_prod_test', $tenant->asaas_api_key);
        $this->assertSame('wh_123', $tenant->asaas_webhook_id);
        $this->assertSame('active', $tenant->asaas_webhook_status);
        $this->assertNotNull($tenant->asaas_webhook_url);
        $this->assertStringContainsString('/api/asaas/webhook/' . $tenant->id . '?token=', (string) $tenant->asaas_webhook_url);
    }

    public function test_webhook_test_updates_last_test_at_on_success(): void {
        $tenant = $this->createTenant([
            'asaas_api_key' => '$aact_prod_test',
            'asaas_webhook_token' => 'tok_tenant',
            'asaas_webhook_url' => 'https://checkout.example.com/api/asaas/webhook/10?token=tok_tenant',
            'asaas_webhook_id' => 'wh_existing',
            'asaas_webhook_status' => 'active',
        ]);
        $this->actingAsAdmin();

        Http::preventStrayRequests();
        Http::fake([
            'https://checkout.example.com/api/asaas/webhook/10?token=tok_tenant' => Http::response(['ok' => true], 200),
        ]);

        $this->postJson('/api/admin/tenants/' . $tenant->id . '/webhook/test')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('webhook.status', 'active');

        $tenant->refresh();
        $this->assertNotNull($tenant->asaas_webhook_last_test_at);
    }

    public function test_empty_asaas_key_clears_tenant_webhook_metadata(): void {
        $tenant = $this->createTenant([
            'asaas_api_key' => '$aact_prod_test',
            'asaas_webhook_token' => 'tok_tenant',
            'asaas_webhook_url' => 'https://checkout.example.com/api/asaas/webhook/10?token=tok_tenant',
            'asaas_webhook_id' => 'wh_existing',
            'asaas_webhook_status' => 'active',
            'asaas_webhook_last_test_at' => now(),
        ]);
        $this->actingAsAdmin();

        $this->postJson('/api/admin/tenants/' . $tenant->id . '/asaas-key', [
            'asaasApiKey' => '',
        ])
            ->assertOk()
            ->assertJsonPath('hasOwnAsaasKey', false)
            ->assertJsonPath('mode', 'MASTER')
            ->assertJsonPath('webhook.url', null)
            ->assertJsonPath('webhook.lastTestAt', null);

        $tenant->refresh();
        $this->assertNull($tenant->asaas_api_key);
        $this->assertNull($tenant->asaas_webhook_token);
        $this->assertNull($tenant->asaas_webhook_url);
        $this->assertNull($tenant->asaas_webhook_id);
        $this->assertNull($tenant->asaas_webhook_status);
        $this->assertNull($tenant->asaas_webhook_last_test_at);
    }

    public function test_destroy_charge_deletes_in_asaas_and_keeps_local_record_as_deleted(): void {
        $tenant = $this->createTenant([
            'asaas_api_key' => '$aact_prod_test',
        ]);
        $this->actingAsAdmin();

        $session = CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'external_reference' => 'pedido-abc',
            'amount' => 595.00,
            'kind' => 'ONE_TIME',
            'status' => 'ACTIVE',
            'checkout_url' => 'https://asaas.example/checkout/pay_123',
            'asaas_customer_id' => 'cus_123',
            'raw_provider' => [
                'request' => [
                    'externalReference' => 'pedido-abc',
                ],
            ],
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://api.asaas.com/v3/payments*' => Http::response([
                'data' => [[
                    'id' => 'pay_123',
                    'status' => 'PENDING',
                    'dateCreated' => '2026-03-08T14:00:00-03:00',
                ]],
            ], 200),
            'https://api.asaas.com/v3/payments/pay_123' => Http::response([
                'deleted' => true,
                'id' => 'pay_123',
            ], 200),
        ]);

        $this->deleteJson('/api/admin/charges/' . $session->id)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deletedId', $session->id)
            ->assertJsonPath('charge.status', 'DELETED')
            ->assertJsonPath('charge.deletion.asaasPaymentId', 'pay_123')
            ->assertJsonPath('charge.checkoutUrl', null);

        $session->refresh();
        $this->assertSame('DELETED', $session->status);
        $this->assertNull($session->checkout_url);
        $this->assertSame('pay_123', data_get($session->raw_provider, 'deletion.asaasPaymentId'));
        $this->assertSame('deleted_from_admin_panel', data_get($session->raw_provider, 'deletion.reason'));
        $this->assertNotNull(CheckoutSession::find($session->id));
    }

    public function test_destroy_charge_marks_locally_deleted_when_missing_in_asaas(): void {
        $tenant = $this->createTenant([
            'asaas_api_key' => '$aact_prod_test',
        ]);
        $this->actingAsAdmin();

        $session = CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'external_reference' => 'pedido-ausente',
            'amount' => 595.00,
            'kind' => 'ONE_TIME',
            'status' => 'ACTIVE',
            'checkout_url' => 'https://asaas.example/checkout/pedido-ausente',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://api.asaas.com/v3/payments*' => Http::response([
                'data' => [],
            ], 200),
        ]);

        $this->deleteJson('/api/admin/charges/' . $session->id)
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deletedId', $session->id)
            ->assertJsonPath('charge.status', 'DELETED')
            ->assertJsonPath('charge.deletion.reason', 'missing_in_asaas')
            ->assertJsonPath('charge.deletion.deletedInAsaasAt', null)
            ->assertJsonPath('charge.checkoutUrl', null);

        $session->refresh();
        $this->assertSame('DELETED', $session->status);
        $this->assertNull($session->checkout_url);
        $this->assertSame('missing_in_asaas', data_get($session->raw_provider, 'deletion.reason'));
        $this->assertSame('not_found', data_get($session->raw_provider, 'deletion.remoteLookup'));
    }

    public function test_destroy_charge_rejects_paid_charge(): void {
        $tenant = $this->createTenant([
            'asaas_api_key' => '$aact_prod_test',
        ]);
        $this->actingAsAdmin();

        $session = CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'external_reference' => 'pedido-pago',
            'amount' => 100.00,
            'kind' => 'ONE_TIME',
            'status' => 'RECEIVED',
        ]);

        $this->deleteJson('/api/admin/charges/' . $session->id)
            ->assertStatus(422)
            ->assertJsonPath('error', 'paid_charge_cannot_be_deleted');

        $session->refresh();
        $this->assertSame('RECEIVED', $session->status);
    }

    public function test_metrics_returns_unique_customers_open_charges_and_top_items_excluding_test_data(): void {
        $tenant = $this->createTenant();
        $this->actingAsAdmin();

        $serviceA = TenantService::create([
            'tenant_id' => $tenant->id,
            'name' => 'Registro de Marca',
            'description' => 'Servico A',
            'amount' => 595.00,
            'charge_kind' => 'ONE_TIME',
            'is_active' => true,
        ]);

        $serviceB = TenantService::create([
            'tenant_id' => $tenant->id,
            'name' => 'Monitoramento da Marca',
            'description' => 'Servico B',
            'amount' => 59.90,
            'charge_kind' => 'RECURRING',
            'recurring_cycle' => 'MONTHLY',
            'is_active' => true,
        ]);

        TenantCustomer::create([
            'tenant_id' => $tenant->id,
            'external_ref' => 'cli-real-1',
            'name' => 'Cliente Real',
            'email' => 'cliente.real@example.com',
            'cpf_cnpj' => '123.456.789-00',
            'asaas_customer_id' => 'cus_real_1',
            'created_at' => now()->subDays(10),
            'updated_at' => now()->subDays(10),
        ]);

        TenantCustomer::create([
            'tenant_id' => $tenant->id,
            'external_ref' => 'cli-real-2',
            'name' => 'Cliente Repetido',
            'email' => 'cliente.real@example.com',
            'cpf_cnpj' => '12345678900',
            'asaas_customer_id' => 'cus_real_2',
            'created_at' => now()->subDays(9),
            'updated_at' => now()->subDays(9),
        ]);

        TenantCustomer::create([
            'tenant_id' => $tenant->id,
            'external_ref' => 'cli-omni',
            'name' => 'Operacao Interna',
            'email' => 'operacao@omniforge.com.br',
            'cpf_cnpj' => '23456789012',
            'asaas_customer_id' => 'cus_omni',
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(8),
        ]);

        TenantCustomer::create([
            'tenant_id' => $tenant->id,
            'external_ref' => 'compat-123',
            'name' => 'Compat Teste',
            'email' => 'compat+123@omniforge.com.br',
            'asaas_customer_id' => 'cus_compat',
            'created_at' => now()->subDays(7),
            'updated_at' => now()->subDays(7),
        ]);

        TenantCustomer::create([
            'tenant_id' => $tenant->id,
            'external_ref' => 'cli-no-email',
            'name' => 'Asaas Only',
            'asaas_customer_id' => 'cus_only',
            'created_at' => now()->subDays(6),
            'updated_at' => now()->subDays(6),
        ]);

        CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceA->id,
            'external_reference' => 'pedido-real-1',
            'amount' => 595.00,
            'kind' => 'ONE_TIME',
            'status' => 'ACTIVE',
            'asaas_customer_id' => 'cus_real_1',
            'raw_provider' => ['request' => ['customerExternalRef' => 'cli-real-1']],
            'created_at' => now()->subDays(5),
            'updated_at' => now()->subDays(5),
        ]);

        CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceA->id,
            'external_reference' => 'pedido-real-2',
            'amount' => 595.00,
            'kind' => 'ONE_TIME',
            'status' => 'RECEIVED',
            'asaas_customer_id' => 'cus_real_1',
            'raw_provider' => ['request' => ['customerExternalRef' => 'cli-real-1']],
            'created_at' => now()->subDays(4),
            'updated_at' => now()->subDays(4),
        ]);

        CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceB->id,
            'external_reference' => 'pedido-real-3',
            'amount' => 59.90,
            'kind' => 'RECURRING',
            'status' => 'OVERDUE',
            'asaas_customer_id' => 'cus_omni',
            'raw_provider' => ['request' => ['customerExternalRef' => 'cli-omni']],
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);

        CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceA->id,
            'external_reference' => 'pedido-teste-4',
            'amount' => 999.00,
            'kind' => 'ONE_TIME',
            'status' => 'ACTIVE',
            'asaas_customer_id' => 'cus_real_2',
            'raw_provider' => ['request' => ['customerExternalRef' => 'cli-teste-4']],
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceB->id,
            'external_reference' => 'pedido-compat-5',
            'amount' => 77.00,
            'kind' => 'RECURRING',
            'status' => 'ACTIVE',
            'asaas_customer_id' => 'cus_compat',
            'raw_provider' => ['request' => ['customerExternalRef' => 'compat-123']],
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDays(2),
        ]);

        CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'service_id' => $serviceA->id,
            'external_reference' => 'pedido-deleted-6',
            'amount' => 120.00,
            'kind' => 'ONE_TIME',
            'status' => 'DELETED',
            'asaas_customer_id' => 'cus_only',
            'raw_provider' => ['request' => ['customerExternalRef' => 'cli-no-email']],
            'created_at' => now()->subDays(1),
            'updated_at' => now()->subDays(1),
        ]);

        $response = $this->getJson('/api/admin/metrics')
            ->assertOk();

        $response
            ->assertJsonPath('metrics.summary.uniqueCustomers30d', 3)
            ->assertJsonPath('metrics.summary.openChargesCount', 2)
            ->assertJsonPath('metrics.summary.openOverdueCount', 1)
            ->assertJsonPath('metrics.summary.openChargesAmount', 654.9)
            ->assertJsonPath('metrics.summary.revenueTotal', 595)
            ->assertJsonPath('metrics.summary.totalCheckouts30d', 3)
            ->assertJsonPath('metrics.summary.paidCheckouts30d', 1)
            ->assertJsonPath('metrics.summary.approvalRate30d', 33.33)
            ->assertJsonPath('metrics.topItems.0.name', 'Registro de Marca')
            ->assertJsonPath('metrics.topItems.0.totalSessions', 2)
            ->assertJsonPath('metrics.topItems.0.openSessions', 1)
            ->assertJsonPath('metrics.topItems.0.paidRevenue', 595)
            ->assertJsonPath('metrics.openStatusBreakdown.ACTIVE', 1)
            ->assertJsonPath('metrics.openStatusBreakdown.OVERDUE', 1);
    }
}
