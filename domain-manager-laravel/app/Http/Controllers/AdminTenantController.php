<?php

namespace App\Http\Controllers;

use App\Models\CheckoutSession;
use App\Models\DomainModule;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Models\TenantSecret;
use App\Models\TenantService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AdminTenantController extends Controller {
    private function normalizeDomain(string $input): string {
        $value = trim(strtolower($input));
        if (!str_starts_with($value, "http://") && !str_starts_with($value, "https://")) {
            $value = "https://" . $value;
        }
        $host = parse_url($value, PHP_URL_HOST) ?: $input;
        return trim(strtolower($host));
    }

    private function mapPaymentStatus(string $status): string {
        $status = strtoupper(trim($status));
        $map = [
            'PENDING' => 'PENDING',
            'RECEIVED' => 'RECEIVED',
            'CONFIRMED' => 'CONFIRMED',
            'OVERDUE' => 'OVERDUE',
            'REFUNDED' => 'REFUNDED',
            'RECEIVED_IN_CASH' => 'RECEIVED',
            'CHARGEBACK_REQUESTED' => 'FAILED',
            'CHARGEBACK_DISPUTE' => 'FAILED',
            'AWAITING_CHARGEBACK_REVERSAL' => 'FAILED',
            'DUNNING_REQUESTED' => 'PENDING',
            'DUNNING_RECEIVED' => 'RECEIVED',
            'DUNNING_CANCELED' => 'FAILED',
            'CANCELED' => 'CANCELED',
        ];
        return $map[$status] ?? ($status !== '' ? $status : 'PENDING');
    }

    private function resolveAsaasToken(Tenant $tenant): ?string {
        $token = $tenant->asaas_api_key ?: env('ASAAS_MASTER_TOKEN');
        $token = trim((string)$token);
        return $token !== '' ? $token : null;
    }

    private function asaasApiBase(): string {
        return env('ASAAS_ENV') === 'sandbox' ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3';
    }

    private function webhookPublicBase(): string {
        $base = trim((string) env('ASAAS_WEBHOOK_PUBLIC_BASE', ''));
        if ($base !== '') return rtrim($base, '/');
        return rtrim((string) env('APP_URL', 'https://checkout.omniforge.com.br'), '/') . '/api';
    }

    private function generateTenantWebhookToken(): string {
        return bin2hex(random_bytes(32));
    }

    private function buildTenantWebhookUrl(Tenant $tenant, string $token): string {
        return $this->webhookPublicBase() . '/asaas/webhook/' . $tenant->id . '?token=' . $token;
    }

    private function validateAsaasApiKeyToken(string $token): void {
        $resp = Http::withHeaders([
            'access_token' => $token,
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.8',
        ])->get($this->asaasApiBase() . '/myAccount');

        if ($resp->status() >= 300 && $resp->status() < 400) {
            throw new \RuntimeException('asaas_invalid_redirect');
        }

        if (!$resp->successful()) {
            throw new \RuntimeException('invalid_asaas_api_key');
        }
    }

    private function upsertAsaasWebhook(string $asaasToken, string $webhookUrl, ?string $asaasWebhookId): string {
        $headers = [
            'access_token' => $asaasToken,
            'accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.8',
        ];

        $payload = [
            'name' => 'OmniForge Tenant Webhook',
            'url' => $webhookUrl,
            'email' => (string) env('ASAAS_WEBHOOK_EMAIL', 'admin@omniforge.com.br'),
            'sendType' => 'SEQUENTIALLY',
            'enabled' => true,
            'interrupted' => false,
            'events' => [
                'PAYMENT_CREATED',
                'PAYMENT_UPDATED',
                'PAYMENT_CONFIRMED',
                'PAYMENT_RECEIVED',
                'PAYMENT_OVERDUE',
                'PAYMENT_DELETED',
                'PAYMENT_REFUNDED',
            ],
        ];

        if ($asaasWebhookId) {
            $putResp = Http::withHeaders($headers)->put($this->asaasApiBase() . '/webhooks/' . $asaasWebhookId, $payload);
            if ($putResp->status() >= 300 && $putResp->status() < 400) {
                throw new \RuntimeException('asaas_invalid_redirect');
            }
            if ($putResp->successful()) {
                $putJson = $putResp->json();
                return (string) ($putJson['id'] ?? $asaasWebhookId);
            }
            // If update fails, fallback to create with same payload.
        }

        $createResp = Http::withHeaders($headers)->post($this->asaasApiBase() . '/webhooks', $payload);
        if ($createResp->status() >= 300 && $createResp->status() < 400) {
            throw new \RuntimeException('asaas_invalid_redirect');
        }
        if (!$createResp->successful()) {
            $details = $createResp->json();
            $message = is_array($details) ? json_encode($details) : (string) $createResp->body();
            throw new \RuntimeException('asaas_webhook_sync_failed:' . $message);
        }

        $createJson = $createResp->json();
        $id = (string) ($createJson['id'] ?? '');
        if ($id === '') {
            throw new \RuntimeException('asaas_webhook_missing_id');
        }

        return $id;
    }

    private function syncTenantWebhook(Tenant $tenant, bool $rotateToken = true): array {
        $asaasKey = trim((string) $tenant->asaas_api_key);
        if ($asaasKey === '') {
            throw new \RuntimeException('tenant_asaas_key_required');
        }

        $token = $rotateToken || !$tenant->asaas_webhook_token
            ? $this->generateTenantWebhookToken()
            : (string) $tenant->asaas_webhook_token;
        $webhookUrl = $this->buildTenantWebhookUrl($tenant, $token);

        $this->validateAsaasApiKeyToken($asaasKey);
        $webhookId = $this->upsertAsaasWebhook($asaasKey, $webhookUrl, $tenant->asaas_webhook_id);

        $tenant->asaas_webhook_token = $token;
        $tenant->asaas_webhook_url = $webhookUrl;
        $tenant->asaas_webhook_id = $webhookId;
        $tenant->asaas_webhook_status = 'active';
        $tenant->save();

        return [
            'webhookUrl' => $webhookUrl,
            'webhookId' => $webhookId,
        ];
    }

    private function tenantMode(Tenant $tenant): string {
        return $tenant->asaas_api_key ? 'TENANT' : 'MASTER';
    }

    private function tenantWebhookPayload(Tenant $tenant): array {
        return [
            'url' => $tenant->asaas_webhook_url,
            'status' => $tenant->asaas_webhook_status,
            'id' => $tenant->asaas_webhook_id,
            'lastTestAt' => $tenant->asaas_webhook_last_test_at?->toISOString(),
            'hasWebhook' => (bool) $tenant->asaas_webhook_url,
        ];
    }

    private function tenantPayload(Tenant $tenant, ?array $monitor = null): array {
        $payload = [
            'id' => $tenant->id,
            'domain' => $tenant->domain,
            'name' => $tenant->name,
            'description' => $tenant->description,
            'status' => $tenant->status,
            'publicKey' => $tenant->public_key,
            'hasOwnAsaasKey' => (bool) $tenant->asaas_api_key,
            'mode' => $this->tenantMode($tenant),
            'asaasWebhook' => $this->tenantWebhookPayload($tenant),
        ];

        if ($monitor !== null) {
            $payload['monitor'] = $monitor;
        }

        return $payload;
    }

    private function fieldErrorResponse(string $field, string $message, string $error = 'validation_failed') {
        return response()->json([
            'error' => $error,
            'message' => $message,
            'errors' => [
                $field => [$message],
            ],
        ], 422);
    }

    private function normalizeHexColor(?string $value): ?string {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') return null;
        $hex = ltrim($raw, '#');
        if (!preg_match('/^[A-Fa-f0-9]{6}$/', $hex)) return null;
        return '#' . strtoupper($hex);
    }

    private function parseBase64Logo(?string $value): ?array {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') return null;

        $mime = 'image/png';
        $base64 = $raw;

        if (str_starts_with($raw, 'data:')) {
            if (!preg_match('/^data:(image\/(png|jpeg|jpg|webp));base64,(.+)$/s', $raw, $m)) {
                return ['error' => 'invalid_logo_data_uri'];
            }
            $mime = $m[1];
            $base64 = $m[3];
        }

        $decoded = base64_decode($base64, true);
        if ($decoded === false) {
            return ['error' => 'invalid_logo_base64'];
        }

        if (strlen($decoded) > 5 * 1024 * 1024) {
            return ['error' => 'logo_too_large_max_5mb'];
        }

        $extMap = [
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/webp' => 'webp',
        ];

        $ext = $extMap[$mime] ?? 'png';

        return [
            'bytes' => $decoded,
            'mime' => $mime,
            'filename' => 'checkout-logo.' . $ext,
        ];
    }

    private function chargesBaseQuery() {
        return DB::table('checkout_sessions as cs')
            ->join('tenants as t', 't.id', '=', 'cs.tenant_id')
            ->leftJoin('tenant_services as ts', 'ts.id', '=', 'cs.service_id')
            ->leftJoin('tenant_customers as tcid', function ($join) {
                $join->on('tcid.tenant_id', '=', 'cs.tenant_id')
                    ->on('tcid.asaas_customer_id', '=', 'cs.asaas_customer_id');
            })
            ->leftJoin('tenant_customers as tcext', function ($join) {
                $join->on('tcext.tenant_id', '=', 'cs.tenant_id')
                    ->whereRaw("tcext.external_ref = (cs.raw_provider->'request'->>'customerExternalRef')");
            })
            ->select(
                'cs.id',
                'cs.tenant_id',
                'cs.service_id',
                'cs.external_reference',
                'cs.amount',
                'cs.status',
                'cs.kind',
                'cs.checkout_url',
                'cs.asaas_checkout_id',
                'cs.asaas_subscription_id',
                'cs.asaas_customer_id',
                'cs.raw_provider',
                'cs.created_at',
                'cs.updated_at',
                't.domain as tenant_domain',
                'ts.name as service_name'
            )
            ->selectRaw("COALESCE(tcid.name, tcext.name) as customer_name")
            ->selectRaw("COALESCE(tcid.email, tcext.email) as customer_email")
            ->selectRaw("COALESCE(tcid.cpf_cnpj, tcext.cpf_cnpj) as customer_cpf_cnpj")
            ->selectRaw("COALESCE(tcid.phone, tcext.phone) as customer_phone")
            ->selectRaw("(cs.raw_provider->'request'->>'customerExternalRef') as customer_external_ref")
            ->selectRaw("(cs.raw_provider->'request'->'paymentMethods')::text as payment_methods")
            ->selectRaw("(cs.raw_provider->'request'->'metadata')::text as request_metadata");
    }

    private function formatChargeRow($row): array {
        $rawProvider = $this->normalizeRawProvider($row->raw_provider ?? null);

        return [
            'id' => (int)$row->id,
            'tenantId' => (int)$row->tenant_id,
            'tenantDomain' => $row->tenant_domain,
            'serviceId' => $row->service_id ? (int)$row->service_id : null,
            'serviceName' => $row->service_name,
            'externalReference' => $row->external_reference,
            'amount' => round((float)$row->amount, 2),
            'status' => $row->status,
            'kind' => $row->kind,
            'checkoutUrl' => $row->checkout_url,
            'asaasCheckoutId' => $row->asaas_checkout_id,
            'asaasSubscriptionId' => $row->asaas_subscription_id,
            'asaasCustomerId' => $row->asaas_customer_id,
            'createdAt' => $this->formatApiDateTime($row->created_at),
            'updatedAt' => $this->formatApiDateTime($row->updated_at),
            'deletion' => [
                'deletedAt' => $this->formatApiDateTime(data_get($rawProvider, 'deletion.deletedAt')),
                'deletedInAsaasAt' => $this->formatApiDateTime(data_get($rawProvider, 'deletion.deletedInAsaasAt')),
                'asaasPaymentId' => data_get($rawProvider, 'deletion.asaasPaymentId'),
                'reason' => data_get($rawProvider, 'deletion.reason'),
            ],
            'customer' => [
                'name' => $row->customer_name,
                'email' => $row->customer_email,
                'cpfCnpj' => $row->customer_cpf_cnpj,
                'phone' => $row->customer_phone,
                'externalRef' => $row->customer_external_ref,
            ],
            'meta' => [
                'paymentMethods' => $row->payment_methods ? json_decode($row->payment_methods, true) : null,
                'metadata' => $row->request_metadata ? json_decode($row->request_metadata, true) : null,
            ],
            'isPaid' => in_array(strtoupper((string)$row->status), ['RECEIVED', 'CONFIRMED'], true),
        ];
    }

    private function formatApiDateTime($value): ?string {
        if (!$value) return null;
        return Carbon::parse($value, config('app.timezone'))->toIso8601String();
    }

    private function normalizeRawProvider($value): array {
        if (is_array($value)) return $value;
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }
        return [];
    }

    private function asaasJsonHeaders(string $token): array {
        return [
            'access_token' => $token,
            'accept' => 'application/json',
            'Content-Type' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.8',
        ];
    }

    private function asaasRequestErrorResponse($resp) {
        return response()->json([
            'error' => 'asaas_error',
            'message' => 'Falha ao comunicar com o Asaas.',
            'details' => $resp->json() ?: ['message' => $resp->body()],
        ], $resp->status() >= 500 ? $resp->status() : 422);
    }

    private function resolveAsaasPaymentForSession(CheckoutSession $session, string $token): ?array {
        $rawProvider = is_array($session->raw_provider) ? $session->raw_provider : [];

        $cachedPayment = data_get($rawProvider, 'lastPaymentSync.payment');
        if (is_array($cachedPayment) && trim((string) ($cachedPayment['id'] ?? '')) !== '') {
            return $cachedPayment;
        }

        $fallbackPayment = data_get($rawProvider, 'asaas.paymentsLookup.data.0');
        if (is_array($fallbackPayment) && trim((string) ($fallbackPayment['id'] ?? '')) !== '') {
            return $fallbackPayment;
        }

        $externalReference = trim((string) $session->external_reference);
        if ($externalReference === '') {
            return null;
        }

        $resp = Http::withHeaders($this->asaasJsonHeaders($token))->get($this->asaasApiBase() . '/payments', [
            'externalReference' => $externalReference,
            'limit' => 100,
            'offset' => 0,
        ]);

        if ($resp->status() >= 300 && $resp->status() < 400) {
            throw new \RuntimeException('asaas_invalid_redirect');
        }

        if (!$resp->successful()) {
            throw new \RuntimeException('asaas_lookup_failed:' . json_encode($resp->json() ?: ['message' => $resp->body()]));
        }

        $payload = $resp->json();
        $items = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        if (count($items) === 0) {
            return null;
        }

        usort($items, function ($a, $b) {
            return strcmp((string) ($b['dateCreated'] ?? ''), (string) ($a['dateCreated'] ?? ''));
        });

        return is_array($items[0] ?? null) ? $items[0] : null;
    }

    private function markChargeDeleted(CheckoutSession $session, array $deletion): array {
        $rawProvider = is_array($session->raw_provider) ? $session->raw_provider : [];
        $rawProvider['deletion'] = array_merge([
            'deletedAt' => now()->toISOString(),
            'deletedInAsaasAt' => null,
            'asaasPaymentId' => null,
            'reason' => 'deleted_from_admin_panel',
        ], $deletion);

        $session->status = 'DELETED';
        $session->checkout_url = null;
        $session->raw_provider = $rawProvider;
        $session->save();

        return $this->chargeById($session->id);
    }

    private function chargeById(int $id): ?array {
        $row = (clone $this->chargesBaseQuery())->where('cs.id', $id)->first();
        return $row ? $this->formatChargeRow($row) : null;
    }

    private function uniqueCustomerKeySql(string $alias): string {
        return "CASE
            WHEN NULLIF(regexp_replace(COALESCE({$alias}.cpf_cnpj, ''), '[^0-9]', '', 'g'), '') IS NOT NULL
                THEN regexp_replace(COALESCE({$alias}.cpf_cnpj, ''), '[^0-9]', '', 'g')
            WHEN NULLIF(LOWER(COALESCE({$alias}.email, '')), '') IS NOT NULL
                THEN LOWER(COALESCE({$alias}.email, ''))
            ELSE NULLIF(COALESCE({$alias}.asaas_customer_id, ''), '')
        END";
    }

    private function applyExecutiveCustomerFilters($query, string $alias = 'tenant_customers') {
        return $query
            ->whereRaw("LOWER(COALESCE({$alias}.email, '')) NOT LIKE '%probe%'")
            ->whereRaw("LOWER(COALESCE({$alias}.email, '')) NOT LIKE '%compat%'")
            ->whereRaw("LOWER(COALESCE({$alias}.external_ref, '')) NOT LIKE '%teste%'");
    }

    private function applyExecutiveCheckoutFilters($query, string $alias = 'checkout_sessions') {
        $customerExternalRefSql = "LOWER(COALESCE({$alias}.raw_provider->'request'->>'customerExternalRef', ''))";

        return $query
            ->where("{$alias}.status", '!=', 'DELETED')
            ->whereRaw("LOWER(COALESCE({$alias}.external_reference, '')) NOT LIKE '%teste%'")
            ->whereRaw("{$customerExternalRefSql} NOT LIKE '%teste%'")
            ->whereNotExists(function ($sub) use ($alias, $customerExternalRefSql) {
                $sub->select(DB::raw(1))
                    ->from('tenant_customers as tc')
                    ->whereColumn('tc.tenant_id', "{$alias}.tenant_id")
                    ->where(function ($match) use ($alias, $customerExternalRefSql) {
                        $match->whereColumn('tc.asaas_customer_id', "{$alias}.asaas_customer_id")
                            ->orWhereRaw("LOWER(COALESCE(tc.external_ref, '')) = {$customerExternalRefSql}");
                    })
                    ->where(function ($email) {
                        $email->whereRaw("LOWER(COALESCE(tc.email, '')) LIKE '%probe%'")
                            ->orWhereRaw("LOWER(COALESCE(tc.email, '')) LIKE '%compat%'");
                    });
            });
    }

    public function index() {
        $paidStatuses = ['RECEIVED', 'CONFIRMED'];

        $totals = DB::table('checkout_sessions')
            ->selectRaw('tenant_id, COUNT(*) as total_sales, COALESCE(SUM(amount), 0) as revenue_total')
            ->whereIn('status', $paidStatuses)
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        $last30 = DB::table('checkout_sessions')
            ->selectRaw('tenant_id, COUNT(*) as total_sales_30d, COALESCE(SUM(amount), 0) as revenue_30d')
            ->whereIn('status', $paidStatuses)
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        $lastActivity = DB::table('checkout_sessions')
            ->selectRaw('tenant_id, MAX(updated_at) as last_activity_at')
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        $failed24h = DB::table('checkout_sessions')
            ->selectRaw('tenant_id, COUNT(*) as failed_24h')
            ->whereIn('status', ['FAILED', 'CANCELED', 'OVERDUE'])
            ->where('updated_at', '>=', now()->subDay())
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        $ok24h = DB::table('checkout_sessions')
            ->selectRaw('tenant_id, COUNT(*) as success_24h')
            ->whereIn('status', $paidStatuses)
            ->where('updated_at', '>=', now()->subDay())
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        $tenants = Tenant::orderByDesc('id')->get()->map(function ($t) use ($totals, $last30, $lastActivity, $failed24h, $ok24h) {
            $agg = $totals->get($t->id);
            $agg30 = $last30->get($t->id);
            $activity = $lastActivity->get($t->id);
            $f24 = (int)($failed24h->get($t->id)->failed_24h ?? 0);
            $s24 = (int)($ok24h->get($t->id)->success_24h ?? 0);

            $totalSales = (int)($agg->total_sales ?? 0);
            $revenueTotal = (float)($agg->revenue_total ?? 0);
            $ticket = $totalSales > 0 ? $revenueTotal / $totalSales : 0;

            $lastAt = $activity?->last_activity_at;
            $health = 'INATIVO';
            if ($lastAt) {
                $isRecent = now()->diffInHours($lastAt) <= 72;
                if ($isRecent) {
                    $health = $f24 >= 3 && $f24 > $s24 ? 'DEGRADADO' : 'ATIVO';
                }
            }

            return [
                'id' => $t->id,
                'domain' => $t->domain,
                'name' => $t->name,
                'description' => $t->description,
                'status' => $t->status,
                'publicKey' => $t->public_key,
                'hasOwnAsaasKey' => (bool) $t->asaas_api_key,
                'asaasWebhook' => [
                    'url' => $t->asaas_webhook_url,
                    'status' => $t->asaas_webhook_status,
                    'lastTestAt' => $t->asaas_webhook_last_test_at?->toISOString(),
                    'hasWebhook' => (bool) $t->asaas_webhook_url,
                ],
                'monitor' => [
                    'health' => $health,
                    'lastActivityAt' => $lastAt,
                    'failed24h' => $f24,
                    'success24h' => $s24,
                ],
                'indicators' => [
                    'revenueTotal' => round($revenueTotal, 2),
                    'revenue30d' => round((float)($agg30->revenue_30d ?? 0), 2),
                    'salesTotal' => $totalSales,
                    'sales30d' => (int)($agg30->total_sales_30d ?? 0),
                    'avgTicket' => round($ticket, 2),
                ],
                'services' => TenantService::where('tenant_id', $t->id)->orderByDesc('id')->get(),
            ];
        });

        return response()->json(['tenants' => $tenants]);
    }

    public function metrics() {
        $paidStatuses = ['RECEIVED', 'CONFIRMED'];
        $openStatuses = ['PENDING', 'ACTIVE', 'OVERDUE'];
        $metricsBase = DB::table('checkout_sessions as cs');
        $this->applyExecutiveCheckoutFilters($metricsBase, 'cs');

        $revenueTotal = (float) (clone $metricsBase)
            ->whereIn('cs.status', $paidStatuses)
            ->sum('cs.amount');
        $revenue30d = (float) (clone $metricsBase)
            ->whereIn('cs.status', $paidStatuses)
            ->where('cs.created_at', '>=', now()->subDays(30))
            ->sum('cs.amount');
        $revenuePrev30d = (float) (clone $metricsBase)
            ->whereIn('cs.status', $paidStatuses)
            ->whereBetween('cs.created_at', [now()->subDays(60), now()->subDays(30)])
            ->sum('cs.amount');

        $totalCheckouts30d = (int) (clone $metricsBase)
            ->where('cs.created_at', '>=', now()->subDays(30))
            ->count('cs.id');
        $paidCheckouts30d = (int) (clone $metricsBase)
            ->whereIn('cs.status', $paidStatuses)
            ->where('cs.created_at', '>=', now()->subDays(30))
            ->count('cs.id');

        $customerKeySql = $this->uniqueCustomerKeySql('tc');
        $newCustomers30d = (int) (clone $this->applyExecutiveCustomerFilters(DB::table('tenant_customers as tc'), 'tc'))
            ->where('tc.created_at', '>=', now()->subDays(30))
            ->selectRaw("COUNT(DISTINCT {$customerKeySql}) as total")
            ->value('total');
        $activeTenants = (int) Tenant::where('status', 'active')->count();
        $openChargesCount = (int) (clone $metricsBase)->whereIn('cs.status', $openStatuses)->count('cs.id');
        $openChargesAmount = (float) (clone $metricsBase)->whereIn('cs.status', $openStatuses)->sum('cs.amount');
        $openOverdueCount = (int) (clone $metricsBase)->where('cs.status', 'OVERDUE')->count('cs.id');

        $growthPct = 0.0;
        if ($revenuePrev30d > 0) {
            $growthPct = (($revenue30d - $revenuePrev30d) / $revenuePrev30d) * 100;
        } elseif ($revenue30d > 0) {
            $growthPct = 100.0;
        }

        $approvalRate30d = $totalCheckouts30d > 0 ? ($paidCheckouts30d / $totalCheckouts30d) * 100 : 0.0;

        $start = now()->subDays(89)->startOfDay();
        $end = now()->startOfDay();

        $seriesRows = (clone $metricsBase)
            ->selectRaw('DATE(cs.created_at) as day')
            ->selectRaw('COUNT(*) as sessions_total')
            ->selectRaw("SUM(CASE WHEN cs.status IN ('RECEIVED','CONFIRMED') THEN 1 ELSE 0 END) as paid_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN cs.status IN ('RECEIVED','CONFIRMED') THEN cs.amount ELSE 0 END), 0) as paid_amount")
            ->where('cs.created_at', '>=', $start)
            ->groupByRaw('DATE(created_at)')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $series = [];
        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
            $day = $cursor->toDateString();
            $row = $seriesRows->get($day);
            $series[] = [
                'date' => $day,
                'total' => (int) ($row->sessions_total ?? 0),
                'paid' => (int) ($row->paid_count ?? 0),
                'revenue' => round((float) ($row->paid_amount ?? 0), 2),
            ];
        }

        $topTenants = (clone $metricsBase)
            ->join('tenants', 'tenants.id', '=', 'cs.tenant_id')
            ->selectRaw('tenants.id as tenant_id, tenants.domain as domain')
            ->selectRaw("COALESCE(SUM(CASE WHEN cs.status IN ('RECEIVED','CONFIRMED') THEN cs.amount ELSE 0 END), 0) as revenue_total")
            ->selectRaw('COUNT(*) as checkouts_total')
            ->groupBy('tenants.id', 'tenants.domain')
            ->orderByDesc('revenue_total')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                return [
                    'tenantId' => (int) $row->tenant_id,
                    'domain' => $row->domain,
                    'revenueTotal' => round((float) $row->revenue_total, 2),
                    'checkoutsTotal' => (int) $row->checkouts_total,
                ];
            })
            ->values();

        $topItems = (clone $metricsBase)
            ->leftJoin('tenant_services as ts', 'ts.id', '=', 'cs.service_id')
            ->selectRaw("COALESCE(ts.name, cs.kind) as item_name")
            ->selectRaw("MIN(COALESCE(ts.charge_kind, cs.kind)) as item_kind")
            ->selectRaw('COUNT(*) as total_sessions')
            ->selectRaw("SUM(CASE WHEN cs.status IN ('PENDING','ACTIVE','OVERDUE') THEN 1 ELSE 0 END) as open_sessions")
            ->selectRaw("SUM(CASE WHEN cs.status IN ('RECEIVED','CONFIRMED') THEN 1 ELSE 0 END) as paid_sessions")
            ->selectRaw("COALESCE(SUM(CASE WHEN cs.status IN ('RECEIVED','CONFIRMED') THEN cs.amount ELSE 0 END), 0) as paid_revenue")
            ->groupByRaw("COALESCE(ts.name, cs.kind)")
            ->orderByDesc('total_sessions')
            ->orderByDesc('paid_revenue')
            ->limit(8)
            ->get()
            ->map(function ($row) {
                return [
                    'name' => $row->item_name ?: 'Sem nome',
                    'kind' => $row->item_kind ? strtoupper((string) $row->item_kind) : null,
                    'totalSessions' => (int) $row->total_sessions,
                    'openSessions' => (int) $row->open_sessions,
                    'paidSessions' => (int) $row->paid_sessions,
                    'paidRevenue' => round((float) $row->paid_revenue, 2),
                ];
            })
            ->values();

        $openStatusBreakdown = (clone $metricsBase)
            ->whereIn('cs.status', $openStatuses)
            ->selectRaw('cs.status, COUNT(*) as total')
            ->groupBy('cs.status')
            ->pluck('total', 'status')
            ->map(fn($total) => (int) $total)
            ->all();

        return response()->json([
            'metrics' => [
                'summary' => [
                    'revenueTotal' => round($revenueTotal, 2),
                    'revenue30d' => round($revenue30d, 2),
                    'revenuePrev30d' => round($revenuePrev30d, 2),
                    'revenueGrowthPct' => round($growthPct, 2),
                    'uniqueCustomers30d' => $newCustomers30d,
                    'activeTenants' => $activeTenants,
                    'paidCheckouts30d' => $paidCheckouts30d,
                    'totalCheckouts30d' => $totalCheckouts30d,
                    'approvalRate30d' => round($approvalRate30d, 2),
                    'openChargesCount' => $openChargesCount,
                    'openChargesAmount' => round($openChargesAmount, 2),
                    'openOverdueCount' => $openOverdueCount,
                ],
                'series' => $series,
                'topTenants' => $topTenants,
                'topItems' => $topItems,
                'openStatusBreakdown' => $openStatusBreakdown,
                'updatedAt' => now()->toISOString(),
            ],
        ]);
    }

    public function charges(Request $request) {
        $page = max((int)$request->query('page', 1), 1);
        $perPage = (int)$request->query('perPage', 25);
        $perPage = max(1, min($perPage, 100));

        $tenantId = (int)$request->query('tenantId', 0);
        $status = strtoupper(trim((string)$request->query('status', '')));
        $search = trim((string)$request->query('search', ''));

        $query = $this->chargesBaseQuery();

        if ($tenantId > 0) $query->where('cs.tenant_id', $tenantId);
        if ($status !== '') $query->where('cs.status', $status);

        if ($search !== '') {
            $searchLike = '%' . $search . '%';
            $query->where(function ($q) use ($searchLike) {
                $q->where('cs.external_reference', 'ILIKE', $searchLike)
                    ->orWhere('t.domain', 'ILIKE', $searchLike)
                    ->orWhere('ts.name', 'ILIKE', $searchLike)
                    ->orWhereRaw("COALESCE(tcid.name, tcext.name, '') ILIKE ?", [$searchLike])
                    ->orWhereRaw("COALESCE(tcid.email, tcext.email, '') ILIKE ?", [$searchLike])
                    ->orWhereRaw("COALESCE(tcid.cpf_cnpj, tcext.cpf_cnpj, '') ILIKE ?", [$searchLike]);
            });
        }

        $total = (clone $query)->count('cs.id');
        $amountTotal = (float)(clone $query)->sum('cs.amount');

        $charges = (clone $query)
            ->orderByDesc('cs.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(fn($row) => $this->formatChargeRow($row))
            ->values();

        $tenantsFilter = Tenant::select('id', 'domain')->orderBy('domain')->get();
        $statusesFilter = CheckoutSession::query()->select('status')->distinct()->orderBy('status')->pluck('status');

        return response()->json([
            'charges' => $charges,
            'pagination' => [
                'page' => $page,
                'perPage' => $perPage,
                'total' => (int)$total,
                'totalPages' => max(1, (int)ceil($total / $perPage)),
            ],
            'summary' => [
                'count' => (int)$total,
                'amountTotal' => round($amountTotal, 2),
            ],
            'filters' => [
                'tenants' => $tenantsFilter,
                'statuses' => $statusesFilter,
                'applied' => [
                    'tenantId' => $tenantId > 0 ? $tenantId : null,
                    'status' => $status !== '' ? $status : null,
                    'search' => $search !== '' ? $search : null,
                ],
            ],
        ]);
    }

    public function syncCharge(int $id) {
        $session = CheckoutSession::findOrFail($id);
        $tenant = Tenant::findOrFail($session->tenant_id);

        $token = $this->resolveAsaasToken($tenant);
        if (!$token) return response()->json(['error' => 'tenant_asaas_not_configured'], 400);

        $externalReference = trim((string)$session->external_reference);
        if ($externalReference === '') {
            return response()->json(['error' => 'missing_external_reference'], 422);
        }

        $resp = Http::withHeaders([
            'access_token' => $token,
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.6',
        ])->get($this->asaasApiBase() . '/payments', [
            'externalReference' => $externalReference,
            'limit' => 100,
            'offset' => 0,
        ]);

        if ($resp->status() >= 300 && $resp->status() < 400) {
            return response()->json([
                'error' => 'asaas_invalid_redirect',
                'details' => [
                    'status' => $resp->status(),
                    'location' => $resp->header('location'),
                    'body' => $resp->body(),
                ],
            ], 502);
        }

        if (!$resp->successful()) {
            return response()->json([
                'error' => 'asaas_error',
                'details' => $resp->json() ?: ['message' => $resp->body()],
            ], $resp->status() >= 500 ? $resp->status() : 502);
        }

        $payload = $resp->json();
        $items = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        if (count($items) === 0) {
            $charge = $this->chargeById($session->id);
            return response()->json(['ok' => true, 'synced' => false, 'message' => 'no_payment_found', 'charge' => $charge]);
        }

        usort($items, function ($a, $b) {
            return strcmp((string)($b['dateCreated'] ?? ''), (string)($a['dateCreated'] ?? ''));
        });

        $payment = $items[0];
        $newStatus = $this->mapPaymentStatus((string)($payment['status'] ?? ''));

        $raw = is_array($session->raw_provider) ? $session->raw_provider : [];
        $raw['lastPaymentSync'] = [
            'at' => now()->toISOString(),
            'payment' => $payment,
        ];

        $session->status = $newStatus;
        $session->raw_provider = $raw;
        $session->save();

        return response()->json([
            'ok' => true,
            'synced' => true,
            'charge' => $this->chargeById($session->id),
        ]);
    }

    public function resendCharge(int $id) {
        $session = CheckoutSession::findOrFail($id);
        $tenant = Tenant::findOrFail($session->tenant_id);

        if (strtoupper((string)$session->kind) !== 'ONE_TIME') {
            return response()->json(['error' => 'resend_supported_only_for_one_time'], 422);
        }

        $token = $this->resolveAsaasToken($tenant);
        if (!$token) return response()->json(['error' => 'tenant_asaas_not_configured'], 400);

        if (!$session->asaas_customer_id) {
            return response()->json(['error' => 'missing_asaas_customer_id'], 422);
        }

        $service = $session->service_id ? TenantService::where('tenant_id', $tenant->id)->find($session->service_id) : null;
        $requestPayload = is_array($session->raw_provider['request'] ?? null) ? $session->raw_provider['request'] : [];

        $paymentMethods = $requestPayload['paymentMethods'] ?? ['PIX', 'CREDIT_CARD'];
        if (!is_array($paymentMethods) || count($paymentMethods) === 0) {
            $paymentMethods = ['PIX', 'CREDIT_CARD'];
        }

        $paymentMethods = array_values(array_unique(array_map(fn($m) => strtoupper((string)$m), $paymentMethods)));

        $newExternalReference = (trim((string)$session->external_reference) !== '' ? trim((string)$session->external_reference) : ('session:' . $session->id))
            . ':retry:' . now()->format('YmdHis');

        $description = $service?->description ?: ($service?->name ?: 'Pagamento');
        $serviceName = $service?->name ?: 'Pagamento';

        $resp = Http::withHeaders([
            'access_token' => $token,
            'Content-Type' => 'application/json',
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.6',
        ])->post($this->asaasApiBase() . '/checkouts', [
            'billingTypes' => $paymentMethods,
            'chargeTypes' => ['DETACHED'],
            'minutesToExpire' => 60,
            'externalReference' => $newExternalReference,
            'callback' => [
                'successUrl' => rtrim(env('APP_URL'), '/') . '/checkout/success',
                'cancelUrl' => rtrim(env('APP_URL'), '/') . '/checkout/cancel',
                'expiredUrl' => rtrim(env('APP_URL'), '/') . '/checkout/expired',
            ],
            'items' => [[
                'name' => $serviceName,
                'description' => $description,
                'externalReference' => $newExternalReference,
                'quantity' => 1,
                'value' => (float)$session->amount,
            ]],
            'customer' => $session->asaas_customer_id,
        ]);

        if ($resp->status() >= 300 && $resp->status() < 400) {
            return response()->json([
                'error' => 'asaas_invalid_redirect',
                'details' => [
                    'status' => $resp->status(),
                    'location' => $resp->header('location'),
                    'body' => $resp->body(),
                ],
            ], 502);
        }

        if (!$resp->successful()) {
            return response()->json([
                'error' => 'asaas_error',
                'details' => $resp->json() ?: ['message' => $resp->body()],
            ], $resp->status() >= 500 ? $resp->status() : 502);
        }

        $raw = $resp->json();

        $newSession = CheckoutSession::create([
            'tenant_id' => $session->tenant_id,
            'service_id' => $session->service_id,
            'external_reference' => $newExternalReference,
            'idempotency_key' => null,
            'request_hash' => null,
            'amount' => (float)$session->amount,
            'kind' => $session->kind,
            'status' => $raw['status'] ?? 'ACTIVE',
            'checkout_url' => $raw['url'] ?? ($raw['link'] ?? null),
            'asaas_checkout_id' => $raw['id'] ?? null,
            'asaas_subscription_id' => null,
            'asaas_customer_id' => $session->asaas_customer_id,
            'raw_provider' => [
                'request' => [
                    'externalReference' => $newExternalReference,
                    'customerExternalRef' => $requestPayload['customerExternalRef'] ?? null,
                    'paymentMethods' => $paymentMethods,
                    'metadata' => $requestPayload['metadata'] ?? null,
                    'resendFromSessionId' => $session->id,
                ],
                'asaas' => $raw,
            ],
        ]);

        return response()->json([
            'ok' => true,
            'originalId' => $session->id,
            'newCharge' => $this->chargeById($newSession->id),
        ], 201);
    }

    public function destroyCharge(int $id) {
        $session = CheckoutSession::findOrFail($id);
        $currentStatus = strtoupper(trim((string) $session->status));

        if ($currentStatus === 'DELETED') {
            return response()->json([
                'ok' => true,
                'alreadyDeleted' => true,
                'deletedId' => $id,
                'charge' => $this->chargeById($session->id),
            ]);
        }

        if (in_array($currentStatus, ['RECEIVED', 'CONFIRMED'], true)) {
            return response()->json([
                'error' => 'paid_charge_cannot_be_deleted',
                'message' => 'Cobrancas pagas nao podem ser excluidas.',
            ], 422);
        }

        $tenant = Tenant::findOrFail($session->tenant_id);
        $token = $this->resolveAsaasToken($tenant);
        if (!$token) {
            return response()->json([
                'error' => 'tenant_asaas_not_configured',
                'message' => 'O tenant nao possui configuracao valida do Asaas.',
            ], 400);
        }

        try {
            $payment = $this->resolveAsaasPaymentForSession($session, $token);
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'asaas_invalid_redirect') {
                return response()->json([
                    'error' => 'asaas_invalid_redirect',
                    'message' => 'O Asaas respondeu com redirecionamento invalido.',
                ], 502);
            }

            return response()->json([
                'error' => 'asaas_lookup_failed',
                'message' => 'Nao foi possivel localizar a cobranca no Asaas.',
                'details' => $e->getMessage(),
            ], 502);
        }

        if (!$payment) {
            $charge = $this->markChargeDeleted($session, [
                'reason' => 'missing_in_asaas',
                'remoteLookup' => 'not_found',
            ]);

            return response()->json([
                'ok' => true,
                'deletedId' => $id,
                'message' => 'Cobranca marcada como excluida localmente porque ela ja nao existia no Asaas.',
                'charge' => $charge,
            ]);
        }

        $paymentId = trim((string) ($payment['id'] ?? ''));
        if ($paymentId === '') {
            return response()->json([
                'error' => 'asaas_payment_missing_id',
                'message' => 'O Asaas retornou uma cobranca sem identificador.',
                'details' => $payment,
            ], 502);
        }

        $deleteResp = Http::withHeaders($this->asaasJsonHeaders($token))
            ->delete($this->asaasApiBase() . '/payments/' . $paymentId);

        if ($deleteResp->status() >= 300 && $deleteResp->status() < 400) {
            return response()->json([
                'error' => 'asaas_invalid_redirect',
                'message' => 'O Asaas respondeu com redirecionamento invalido.',
                'details' => [
                    'status' => $deleteResp->status(),
                    'location' => $deleteResp->header('location'),
                    'body' => $deleteResp->body(),
                ],
            ], 502);
        }

        if (!$deleteResp->successful()) {
            return $this->asaasRequestErrorResponse($deleteResp);
        }

        $deletePayload = $deleteResp->json() ?: ['message' => $deleteResp->body()];
        $charge = $this->markChargeDeleted($session, [
            'deletedInAsaasAt' => now()->toISOString(),
            'asaasPaymentId' => $paymentId,
            'reason' => 'deleted_from_admin_panel',
            'remotePayment' => $payment,
            'remoteResponse' => $deletePayload,
        ]);

        return response()->json([
            'ok' => true,
            'deletedId' => $id,
            'charge' => $charge,
        ]);
    }



    public function tenantDashboard(int $id) {
        $tenant = Tenant::findOrFail($id);
        $paidStatuses = ['RECEIVED', 'CONFIRMED'];
        $openStatuses = ['PENDING', 'ACTIVE', 'OVERDUE'];

        $revenueTotal = (float) CheckoutSession::where('tenant_id', $tenant->id)
            ->whereIn('status', $paidStatuses)
            ->sum('amount');

        $revenue30d = (float) CheckoutSession::where('tenant_id', $tenant->id)
            ->whereIn('status', $paidStatuses)
            ->where('created_at', '>=', now()->subDays(30))
            ->sum('amount');

        $revenuePrev30d = (float) CheckoutSession::where('tenant_id', $tenant->id)
            ->whereIn('status', $paidStatuses)
            ->whereBetween('created_at', [now()->subDays(60), now()->subDays(30)])
            ->sum('amount');

        $totalCheckouts30d = (int) CheckoutSession::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        $paidCheckouts30d = (int) CheckoutSession::where('tenant_id', $tenant->id)
            ->whereIn('status', $paidStatuses)
            ->where('created_at', '>=', now()->subDays(30))
            ->count();

        $tenantCustomersQuery = TenantCustomer::where('tenant_id', $tenant->id);
        $this->applyExecutiveCustomerFilters($tenantCustomersQuery);
        $newCustomers30d = (int) $tenantCustomersQuery
            ->where('created_at', '>=', now()->subDays(30))
            ->selectRaw("COUNT(DISTINCT {$this->uniqueCustomerKeySql('tenant_customers')}) as total")
            ->value('total');

        $growthPct = 0.0;
        if ($revenuePrev30d > 0) {
            $growthPct = (($revenue30d - $revenuePrev30d) / $revenuePrev30d) * 100;
        } elseif ($revenue30d > 0) {
            $growthPct = 100.0;
        }

        $approvalRate30d = $totalCheckouts30d > 0 ? ($paidCheckouts30d / $totalCheckouts30d) * 100 : 0.0;

        $start = now()->subDays(89)->startOfDay();
        $end = now()->startOfDay();

        $seriesRows = DB::table('checkout_sessions')
            ->selectRaw('DATE(created_at) as day')
            ->selectRaw('COUNT(*) as sessions_total')
            ->selectRaw("SUM(CASE WHEN status IN ('RECEIVED','CONFIRMED') THEN 1 ELSE 0 END) as paid_count")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('RECEIVED','CONFIRMED') THEN amount ELSE 0 END), 0) as paid_amount")
            ->where('tenant_id', $tenant->id)
            ->where('created_at', '>=', $start)
            ->groupByRaw('DATE(created_at)')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $series = [];
        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
            $day = $cursor->toDateString();
            $row = $seriesRows->get($day);
            $series[] = [
                'date' => $day,
                'total' => (int) ($row->sessions_total ?? 0),
                'paid' => (int) ($row->paid_count ?? 0),
                'revenue' => round((float) ($row->paid_amount ?? 0), 2),
            ];
        }

        $recent = (clone $this->chargesBaseQuery())
            ->where('cs.tenant_id', $tenant->id)
            ->orderByDesc('cs.id')
            ->limit(20)
            ->get()
            ->map(fn($row) => $this->formatChargeRow($row))
            ->values();

        $statusBreakdownRows = DB::table('checkout_sessions')
            ->selectRaw('status, COUNT(*) as total')
            ->where('tenant_id', $tenant->id)
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $statusBreakdown = [];
        foreach ($statusBreakdownRows as $row) {
            $statusBreakdown[(string) $row->status] = (int) $row->total;
        }

        $serviceRows = DB::table('checkout_sessions as cs')
            ->leftJoin('tenant_services as ts', 'ts.id', '=', 'cs.service_id')
            ->where('cs.tenant_id', $tenant->id)
            ->selectRaw('cs.service_id')
            ->selectRaw('ts.name as service_name')
            ->selectRaw('MIN(cs.kind) as checkout_kind')
            ->selectRaw('COUNT(*) as total_sessions')
            ->selectRaw("SUM(CASE WHEN cs.status IN ('RECEIVED','CONFIRMED') THEN 1 ELSE 0 END) as paid_sessions")
            ->selectRaw("COALESCE(SUM(CASE WHEN cs.status IN ('RECEIVED','CONFIRMED') THEN cs.amount ELSE 0 END), 0) as paid_revenue")
            ->groupBy('cs.service_id', 'ts.name')
            ->orderByDesc('paid_revenue')
            ->orderByDesc('total_sessions')
            ->get();

        $services = $serviceRows->map(function ($row) {
            $name = $row->service_name;
            if (!$name) {
                $name = strtoupper((string) $row->checkout_kind) === 'RECURRING' ? 'Recorrente avulso' : 'Avulso';
            }

            return [
                'serviceId' => $row->service_id ? (int) $row->service_id : null,
                'name' => $name,
                'kind' => strtoupper((string) $row->checkout_kind),
                'totalSessions' => (int) $row->total_sessions,
                'paidSessions' => (int) $row->paid_sessions,
                'paidRevenue' => round((float) $row->paid_revenue, 2),
            ];
        })->values();

        $lastActivityAt = CheckoutSession::where('tenant_id', $tenant->id)->max('updated_at');

        $failed24h = (int) CheckoutSession::where('tenant_id', $tenant->id)
            ->whereIn('status', ['FAILED', 'CANCELED', 'OVERDUE'])
            ->where('updated_at', '>=', now()->subDay())
            ->count();

        $success24h = (int) CheckoutSession::where('tenant_id', $tenant->id)
            ->whereIn('status', $paidStatuses)
            ->where('updated_at', '>=', now()->subDay())
            ->count();

        $health = 'INATIVO';
        if ($lastActivityAt) {
            $isRecent = now()->diffInHours($lastActivityAt) <= 72;
            if ($isRecent) {
                $health = $failed24h >= 3 && $failed24h > $success24h ? 'DEGRADADO' : 'ATIVO';
            }
        }

        $openChargesCount = (int) CheckoutSession::where('tenant_id', $tenant->id)
            ->whereIn('status', $openStatuses)
            ->count();
        $openChargesAmount = (float) CheckoutSession::where('tenant_id', $tenant->id)
            ->whereIn('status', $openStatuses)
            ->sum('amount');
        $openOverdueCount = (int) CheckoutSession::where('tenant_id', $tenant->id)
            ->where('status', 'OVERDUE')
            ->count();

        return response()->json([
            'tenant' => $this->tenantPayload($tenant, [
                'health' => $health,
                'lastActivityAt' => $lastActivityAt,
                'failed24h' => $failed24h,
                'success24h' => $success24h,
            ]),
            'dashboard' => [
                'summary' => [
                    'revenueTotal' => round($revenueTotal, 2),
                    'revenue30d' => round($revenue30d, 2),
                    'revenuePrev30d' => round($revenuePrev30d, 2),
                    'revenueGrowthPct' => round($growthPct, 2),
                    'uniqueCustomers30d' => $newCustomers30d,
                    'activeTenants' => 1,
                    'paidCheckouts30d' => $paidCheckouts30d,
                    'totalCheckouts30d' => $totalCheckouts30d,
                    'approvalRate30d' => round($approvalRate30d, 2),
                    'openChargesCount' => $openChargesCount,
                    'openChargesAmount' => round($openChargesAmount, 2),
                    'openOverdueCount' => $openOverdueCount,
                ],
                'series' => $series,
                'recent' => $recent,
                'statusBreakdown' => $statusBreakdown,
                'services' => $services,
                'updatedAt' => now()->toISOString(),
            ],
        ]);
    }

    public function store(Request $request) {
        $normalizedDomain = $this->normalizeDomain((string) $request->input('domain'));
        $request->merge(['domain' => $normalizedDomain]);

        $data = $request->validate([
            'domain' => 'required|string|max:120|unique:tenants,domain',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'asaasApiKey' => 'nullable|string',
        ], [
            'domain.unique' => 'O dominio informado ja existe.',
        ]);

        $name = trim((string) $data['name']);
        if ($name === '') {
            return $this->fieldErrorResponse('name', 'Informe um nome para o tenant.');
        }

        $publicKey = 'pk_live_' . Str::random(40);
        $secret = 'sk_live_' . Str::random(48);

        $tenant = Tenant::create([
            'domain' => $data['domain'],
            'name' => $name,
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'public_key' => $publicKey,
            'secret_ref' => 'tenant:' . $data['domain'] . ':v1',
            'status' => 'active',
            'asaas_api_key' => trim((string) ($data['asaasApiKey'] ?? '')) ?: null,
        ]);

        TenantSecret::create(['tenant_id' => $tenant->id, 'secret' => $secret]);

        $webhookSync = ['ok' => false];
        if ($tenant->asaas_api_key) {
            try {
                $this->syncTenantWebhook($tenant, true);
                $tenant->refresh();
                $webhookSync = ['ok' => true, 'webhook' => $this->tenantWebhookPayload($tenant)];
            } catch (\Throwable $e) {
                $tenant->asaas_webhook_status = 'error';
                $tenant->save();
                $webhookSync = [
                    'ok' => false,
                    'error' => 'asaas_webhook_sync_failed',
                    'details' => $e->getMessage(),
                    'webhook' => $this->tenantWebhookPayload($tenant),
                ];
            }
        }

        return response()->json([
            'tenantId' => $tenant->id,
            'publicKey' => $publicKey,
            'tenantSecret' => $secret,
            'installSnippet' => '<script>window.DomainMgr={tenant:"'.$tenant->domain.'",publicKey:"'.$publicKey.'"};</script><script src="'.rtrim(env('APP_URL'),'/').'/api/widget.js" async></script>',
            'webhookSync' => $webhookSync,
        ], 201);
    }

    public function updateTenant(Request $request, int $id) {
        $tenant = Tenant::findOrFail($id);

        if ($request->has('domain')) {
            $incomingDomain = $this->normalizeDomain((string) $request->input('domain'));
            if ($incomingDomain !== $tenant->domain) {
                return $this->fieldErrorResponse('domain', 'O dominio nao pode ser alterado apos a criacao.', 'domain_is_immutable');
            }
        }

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        $name = trim((string) $data['name']);
        if ($name === '') {
            return $this->fieldErrorResponse('name', 'Informe um nome para o tenant.');
        }

        $tenant->update([
            'name' => $name,
            'description' => array_key_exists('description', $data)
                ? (trim((string) ($data['description'] ?? '')) ?: null)
                : $tenant->description,
        ]);

        return response()->json([
            'ok' => true,
            'tenant' => $this->tenantPayload($tenant),
        ]);
    }

    public function destroyTenant(int $id) {
        $tenant = Tenant::findOrFail($id);
        $tenant->delete();
        return response()->json(['ok' => true]);
    }

    public function rotateSecret(int $id) {
        $tenant = Tenant::findOrFail($id);
        $secret = 'sk_live_' . Str::random(48);
        TenantSecret::updateOrCreate(['tenant_id' => $tenant->id], ['secret' => $secret]);
        return response()->json(['tenantId' => $tenant->id, 'newSecret' => $secret]);
    }

    public function updateAsaasKey(Request $request, int $id) {
        $tenant = Tenant::findOrFail($id);
        $data = $request->validate([
            'asaasApiKey' => 'nullable|string',
        ]);

        $key = trim((string) ($data['asaasApiKey'] ?? ''));
        if ($key === '') {
            $tenant->asaas_api_key = null;
            $tenant->asaas_webhook_token = null;
            $tenant->asaas_webhook_url = null;
            $tenant->asaas_webhook_id = null;
            $tenant->asaas_webhook_status = null;
            $tenant->asaas_webhook_last_test_at = null;
            $tenant->save();

            return response()->json([
                'ok' => true,
                'tenantId' => $tenant->id,
                'hasOwnAsaasKey' => false,
                'mode' => $this->tenantMode($tenant),
                'webhook' => $this->tenantWebhookPayload($tenant),
            ]);
        }

        $tenant->asaas_api_key = $key;
        $tenant->save();

        try {
            $this->syncTenantWebhook($tenant, true);
            $tenant->refresh();
            $webhook = [
                'url' => $tenant->asaas_webhook_url,
                'status' => $tenant->asaas_webhook_status,
                'id' => $tenant->asaas_webhook_id,
            ];
        } catch (\Throwable $e) {
            $tenant->asaas_webhook_status = 'error';
            $tenant->save();
            return response()->json([
                'error' => 'asaas_webhook_sync_failed',
                'details' => $e->getMessage(),
                'webhook' => $this->tenantWebhookPayload($tenant),
            ], 502);
        }

        return response()->json([
            'ok' => true,
            'tenantId' => $tenant->id,
            'hasOwnAsaasKey' => (bool) $tenant->asaas_api_key,
            'mode' => $this->tenantMode($tenant),
            'webhook' => [
                'url' => $webhook['url'],
                'status' => $webhook['status'],
                'id' => $webhook['id'],
                'lastTestAt' => $tenant->asaas_webhook_last_test_at?->toISOString(),
                'hasWebhook' => (bool) $webhook['url'],
            ],
        ]);
    }

    public function syncAsaasWebhook(int $id) {
        $tenant = Tenant::findOrFail($id);
        if (!$tenant->asaas_api_key) {
            return response()->json(['error' => 'tenant_asaas_not_configured'], 400);
        }

        try {
            $sync = $this->syncTenantWebhook($tenant, true);
            $tenant->refresh();
            return response()->json([
                'ok' => true,
                'tenantId' => $tenant->id,
                'webhookUrl' => $sync['webhookUrl'],
                'webhookId' => $sync['webhookId'],
                'status' => 'active',
                'webhook' => $this->tenantWebhookPayload($tenant),
            ]);
        } catch (\Throwable $e) {
            $tenant->asaas_webhook_status = 'error';
            $tenant->save();
            return response()->json([
                'error' => 'asaas_webhook_sync_failed',
                'details' => $e->getMessage(),
                'webhook' => $this->tenantWebhookPayload($tenant),
            ], 502);
        }
    }

    public function testAsaasWebhook(int $id) {
        $tenant = Tenant::findOrFail($id);
        $webhookUrl = trim((string) $tenant->asaas_webhook_url);
        if ($webhookUrl === '') {
            return response()->json(['error' => 'webhook_not_configured'], 400);
        }

        $resp = Http::withHeaders([
            'Content-Type' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.8',
        ])->post($webhookUrl, [
            'event' => 'WEBHOOK_TEST',
            'payment' => [
                'externalReference' => 'webhook-test:' . $tenant->id . ':' . now()->timestamp,
                'status' => 'PENDING',
            ],
            'meta' => [
                'source' => 'admin_test_button',
                'tenantId' => $tenant->id,
                'at' => now()->toISOString(),
            ],
        ]);

        $ok = $resp->successful();
        if ($ok) {
            $tenant->asaas_webhook_last_test_at = now();
            $tenant->asaas_webhook_status = 'active';
            $tenant->save();
        } else {
            $tenant->asaas_webhook_status = 'error';
            $tenant->save();
        }

        return response()->json([
            'ok' => $ok,
            'status' => $resp->status(),
            'body' => $resp->json() ?: $resp->body(),
            'lastTestAt' => $tenant->asaas_webhook_last_test_at?->toISOString(),
            'webhook' => $this->tenantWebhookPayload($tenant),
            'details' => $ok ? null : ($resp->json() ?: $resp->body()),
        ], $ok ? 200 : 502);
    }

    public function integrationKit(Request $request, int $id) {
        $tenant = Tenant::findOrFail($id);
        $data = $request->validate([
            'serviceId' => 'required|integer',
        ]);

        $service = TenantService::where('tenant_id', $tenant->id)
            ->where('id', (int) $data['serviceId'])
            ->first();

        if (!$service) {
            return response()->json(['error' => 'service_not_found_for_tenant'], 404);
        }

        $secretModel = $tenant->secret;
        $tenantSecret = $secretModel?->secret;

        if (!$tenantSecret) {
            $tenantSecret = 'sk_live_' . Str::random(48);
            TenantSecret::updateOrCreate([
                'tenant_id' => $tenant->id,
            ], [
                'secret' => $tenantSecret,
            ]);
        }

        $baseUrl = rtrim((string) env('APP_URL', 'https://checkout.omniforge.com.br'), '/');
        $apiBase = $baseUrl . '/api';

        $snippet = '<script>window.DomainMgr={tenant:"' . $tenant->domain . '",publicKey:"' . $tenant->public_key . '"};</script>'
            . "
"
            . '<script src="' . $apiBase . '/widget.js" async></script>';

        $envBlock = implode("
", [
            'OMNIFORGE_TENANT=' . $tenant->domain,
            'OMNIFORGE_API_BASE=' . $apiBase,
            'OMNIFORGE_TENANT_SECRET=' . $tenantSecret,
            'OMNIFORGE_SERVICE_ID=' . $service->id,
        ]);

        $samplePaymentMethods = $service->charge_kind === 'RECURRING' ? '["CREDIT_CARD"]' : '["PIX", "CREDIT_CARD"]';
        $servicePaymentHint = $service->charge_kind === 'RECURRING'
            ? 'Servico recorrente: somente CREDIT_CARD e permitido (PIX e BOLETO bloqueados).'
            : 'Servico avulso: somente PIX e CREDIT_CARD permitidos (BOLETO bloqueado).';
        $servicePaymentPrompt = $service->charge_kind === 'RECURRING'
            ? '4) Para servico recorrente, usar somente paymentMethods: ["CREDIT_CARD"] (sem PIX e sem BOLETO).'
            : '4) Para servico avulso, usar paymentMethods: ["PIX","CREDIT_CARD"] (sem BOLETO).';

        $instructions = implode("
", [
            'Variaveis que voce precisa definir no backend (Edge Function secrets):',
            '',
            'OMNIFORGE_TENANT=' . $tenant->domain,
            'OMNIFORGE_API_BASE=' . $apiBase,
            'OMNIFORGE_TENANT_SECRET=' . $tenantSecret,
            'OMNIFORGE_SERVICE_ID=' . $service->id,
            '',
            'Snippet para frontend:',
            $snippet,
            '',
            'Headers obrigatorios no backend -> OmniForge:',
            '- X-Tenant: ' . $tenant->domain,
            '- X-Timestamp: <unix_seconds>',
            '- X-Signature: HMAC_SHA256(tenantSecret, timestamp + "." + rawBody)',
            '- Idempotency-Key: <uuid novo por tentativa>',
            '',
            'Regra global deste hub:',
            '- BOLETO nao e suportado (bloqueado).',
            '',
            'Regra de pagamento deste servico:',
            '- ' . $servicePaymentHint,
            '',
            'Payload oficial valido (/checkout/session):',
            '{',
            '  "serviceId": ' . $service->id . ',',
            '  "externalReference": "pedido-<id-unico>",',
            '  "paymentMethods": ' . $samplePaymentMethods . ',',
            '  "customer": {',
            '    "externalRef": "cli-<id-unico>",',
            '    "name": "Nome Sobrenome",',
            '    "email": "cliente@dominio.com",',
            '    "cpfCnpj": "39053344705",',
            '    "phone": "11999999999",',
            '    "address": "Rua Vergueiro",',
            '    "addressNumber": "1000",',
            '    "postalCode": "04101900",',
            '    "province": "Vila Mariana",',
            '    "city": "Sao Paulo"',
            '  }',
            '}',
        ]);

        $codexPrompt = implode("
", [
            'Integre o checkout central OmniForge neste site.',
            '1) Configure secrets backend:',
            'OMNIFORGE_TENANT=' . $tenant->domain,
            'OMNIFORGE_API_BASE=' . $apiBase,
            'OMNIFORGE_TENANT_SECRET=' . $tenantSecret,
            'OMNIFORGE_SERVICE_ID=' . $service->id,
            '',
            '2) Adicione no frontend:',
            $snippet,
            '',
            '3) Envie POST /checkout/session com headers:',
            '- X-Tenant: ' . $tenant->domain,
            '- X-Timestamp: <unix_seconds>',
            '- X-Signature: HMAC_SHA256(tenantSecret, timestamp + "." + rawBody)',
            '- Idempotency-Key: <uuid novo por tentativa>',
            '',
            '4) BOLETO nao e suportado (bloqueado).',
            $servicePaymentPrompt,
            '5) Use payload com serviceId, externalReference e customer completo.',
            '6) Nao enviar customerId sem customer objeto.',
        ]);

        return response()->json([
            'tenant' => [
                'id' => $tenant->id,
                'domain' => $tenant->domain,
                'name' => $tenant->name,
                'publicKey' => $tenant->public_key,
                'webhookUrl' => $tenant->asaas_webhook_url,
                'webhookStatus' => $tenant->asaas_webhook_status,
                'webhookLastTestAt' => $tenant->asaas_webhook_last_test_at?->toISOString(),
            ],
            'service' => [
                'id' => $service->id,
                'name' => $service->name,
                'chargeKind' => $service->charge_kind,
                'recurringCycle' => $service->recurring_cycle,
            ],
            'tenantSecret' => $tenantSecret,
            'apiBase' => $apiBase,
            'snippet' => $snippet,
            'envBlock' => $envBlock,
            'instructions' => $instructions,
            'codexPrompt' => $codexPrompt,
        ]);
    }

    public function getCheckoutAppearance(int $id) {
        $tenant = Tenant::findOrFail($id);
        $token = $this->resolveAsaasToken($tenant);
        if (!$token) {
            return response()->json(['error' => 'tenant_asaas_not_configured'], 400);
        }

        $resp = Http::withHeaders([
            'access_token' => $token,
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.7',
        ])->get($this->asaasApiBase() . '/myAccount/paymentCheckoutConfig/');

        if ($resp->status() >= 300 && $resp->status() < 400) {
            return response()->json([
                'error' => 'asaas_invalid_redirect',
                'details' => [
                    'status' => $resp->status(),
                    'location' => $resp->header('location'),
                    'body' => $resp->body(),
                ],
            ], 502);
        }

        if (!$resp->successful()) {
            return response()->json([
                'error' => 'asaas_error',
                'details' => $resp->json() ?: ['message' => $resp->body()],
            ], $resp->status() >= 500 ? $resp->status() : 502);
        }

        return response()->json([
            'scope' => $tenant->asaas_api_key ? 'TENANT' : 'MASTER',
            'appearance' => $resp->json(),
        ]);
    }

    public function updateCheckoutAppearance(Request $request, int $id) {
        $tenant = Tenant::findOrFail($id);
        $token = $this->resolveAsaasToken($tenant);
        if (!$token) {
            return response()->json(['error' => 'tenant_asaas_not_configured'], 400);
        }

        $data = $request->validate([
            'logoBackgroundColor' => 'nullable|string|max:20',
            'infoBackgroundColor' => 'nullable|string|max:20',
            'fontColor' => 'nullable|string|max:20',
            'enabled' => 'nullable|boolean',
            'logoBase64' => 'nullable|string',
        ]);

        $fields = [];
        if (array_key_exists('logoBackgroundColor', $data)) {
            $color = $this->normalizeHexColor($data['logoBackgroundColor']);
            if (!$color && trim((string) ($data['logoBackgroundColor'] ?? '')) !== '') {
                return response()->json(['error' => 'invalid_logoBackgroundColor'], 422);
            }
            if ($color) $fields['logoBackgroundColor'] = $color;
        }
        if (array_key_exists('infoBackgroundColor', $data)) {
            $color = $this->normalizeHexColor($data['infoBackgroundColor']);
            if (!$color && trim((string) ($data['infoBackgroundColor'] ?? '')) !== '') {
                return response()->json(['error' => 'invalid_infoBackgroundColor'], 422);
            }
            if ($color) $fields['infoBackgroundColor'] = $color;
        }
        if (array_key_exists('fontColor', $data)) {
            $color = $this->normalizeHexColor($data['fontColor']);
            if (!$color && trim((string) ($data['fontColor'] ?? '')) !== '') {
                return response()->json(['error' => 'invalid_fontColor'], 422);
            }
            if ($color) $fields['fontColor'] = $color;
        }
        if (array_key_exists('enabled', $data)) {
            $fields['enabled'] = $data['enabled'] ? 'true' : 'false';
        }

        $logo = $this->parseBase64Logo($data['logoBase64'] ?? null);
        if (is_array($logo) && isset($logo['error'])) {
            return response()->json(['error' => $logo['error']], 422);
        }

        // Asaas exige logoFile em toda atualizacao; se nao vier no payload,
        // tentamos reaproveitar o logo atual configurado.
        if (!$logo || !isset($logo['bytes'])) {
            $currentResp = Http::withHeaders([
                'access_token' => $token,
                'accept' => 'application/json',
                'User-Agent' => 'DomainManagerLaravel/1.7',
            ])->get($this->asaasApiBase() . '/myAccount/paymentCheckoutConfig/');

            if ($currentResp->successful()) {
                $logoUrl = (string) ($currentResp->json('logoUrl') ?? '');
                if ($logoUrl !== '') {
                    $logoFetch = Http::withHeaders([
                        'User-Agent' => 'DomainManagerLaravel/1.7',
                    ])->get($logoUrl);

                    if ($logoFetch->successful()) {
                        $mime = strtolower((string) ($logoFetch->header('content-type') ?? 'image/png'));
                        $ext = str_contains($mime, 'jpeg') || str_contains($mime, 'jpg') ? 'jpg' : (str_contains($mime, 'webp') ? 'webp' : 'png');

                        $logo = [
                            'bytes' => $logoFetch->body(),
                            'filename' => 'checkout-logo.' . $ext,
                        ];
                    }
                }
            }
        }

        if (!$logo || !isset($logo['bytes'])) {
            return response()->json([
                'error' => 'logo_required_first_setup',
                'message' => 'Envie uma imagem de logo para salvar a personalizacao no Asaas.',
            ], 422);
        }

        $http = Http::withHeaders([
            'access_token' => $token,
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.7',
        ])->asMultipart();

        $http = $http->attach('logoFile', $logo['bytes'], $logo['filename']);

        $resp = $http->post($this->asaasApiBase() . '/myAccount/paymentCheckoutConfig/', $fields);

        if ($resp->status() >= 300 && $resp->status() < 400) {
            return response()->json([
                'error' => 'asaas_invalid_redirect',
                'details' => [
                    'status' => $resp->status(),
                    'location' => $resp->header('location'),
                    'body' => $resp->body(),
                ],
            ], 502);
        }

        if (!$resp->successful()) {
            return response()->json([
                'error' => 'asaas_error',
                'details' => $resp->json() ?: ['message' => $resp->body()],
            ], $resp->status() >= 500 ? $resp->status() : 502);
        }

        return response()->json([
            'ok' => true,
            'scope' => $tenant->asaas_api_key ? 'TENANT' : 'MASTER',
            'appearance' => $resp->json(),
        ]);
    }

    public function createAppearanceTestCheckout(Request $request, int $id) {
        $tenant = Tenant::findOrFail($id);
        $token = $this->resolveAsaasToken($tenant);
        if (!$token) {
            return response()->json(['error' => 'tenant_asaas_not_configured'], 400);
        }

        $data = $request->validate([
            'serviceId' => 'required|integer',
        ]);

        $service = TenantService::where('tenant_id', $tenant->id)
            ->where('id', (int) $data['serviceId'])
            ->first();

        if (!$service) {
            return response()->json(['error' => 'service_not_found_for_tenant'], 404);
        }

        $baseUrl = rtrim((string) env('APP_URL', 'https://checkout.omniforge.com.br'), '/');

        $payload = [
            'billingTypes' => ['PIX', 'CREDIT_CARD'],
            'chargeTypes' => ['DETACHED'],
            'minutesToExpire' => 60,
            'externalReference' => 'appearance-test:' . $tenant->id . ':' . $service->id . ':' . now()->timestamp,
            'callback' => [
                'successUrl' => $baseUrl . '/checkout/success',
                'cancelUrl' => $baseUrl . '/checkout/cancel',
                'expiredUrl' => $baseUrl . '/checkout/expired',
            ],
            'items' => [[
                'name' => $service->name,
                'description' => $service->description ?: ('Teste visual - ' . $service->name),
                'quantity' => 1,
                'value' => (float) $service->amount,
            ]],
        ];

        $resp = Http::withHeaders([
            'access_token' => $token,
            'Content-Type' => 'application/json',
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.7',
        ])->post($this->asaasApiBase() . '/checkouts', $payload);

        if ($resp->status() >= 300 && $resp->status() < 400) {
            return response()->json([
                'error' => 'asaas_invalid_redirect',
                'details' => [
                    'status' => $resp->status(),
                    'location' => $resp->header('location'),
                    'body' => $resp->body(),
                ],
            ], 502);
        }

        if (!$resp->successful()) {
            return response()->json([
                'error' => 'asaas_error',
                'details' => $resp->json() ?: ['message' => $resp->body()],
            ], $resp->status() >= 500 ? $resp->status() : 502);
        }

        $raw = $resp->json();
        $checkoutUrl = $raw['url'] ?? ($raw['link'] ?? null);

        if (!$checkoutUrl && !empty($raw['id'])) {
            $checkoutHost = env('ASAAS_ENV') === 'sandbox' ? 'https://sandbox.asaas.com' : 'https://www.asaas.com';
            $checkoutUrl = $checkoutHost . '/checkoutSession/show?id=' . urlencode((string) $raw['id']);
        }

        return response()->json([
            'ok' => true,
            'scope' => $tenant->asaas_api_key ? 'TENANT' : 'MASTER',
            'checkoutId' => $raw['id'] ?? null,
            'checkoutUrl' => $checkoutUrl,
            'status' => $raw['status'] ?? null,
            'raw' => $raw,
        ]);
    }

    public function addModule(Request $request, int $id) {
        $tenant = Tenant::findOrFail($id);
        $data = $request->validate(['type' => 'required|string', 'config' => 'required|array']);

        return response()->json(DomainModule::create([
            'tenant_id' => $tenant->id,
            'type' => $data['type'],
            'config_json' => $data['config'],
        ]), 201);
    }

    public function addService(Request $request, int $id) {
        $tenant = Tenant::findOrFail($id);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:600',
            'amount' => 'required|numeric|min:0.01',
            'chargeKind' => 'required|in:ONE_TIME,RECURRING',
            'recurringCycle' => 'nullable|in:MONTHLY,YEARLY',
        ]);

        if ($data['chargeKind'] === 'RECURRING' && empty($data['recurringCycle'])) {
            return response()->json(['error' => 'missing_recurring_cycle'], 422);
        }

        $service = TenantService::create([
            'tenant_id' => $tenant->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'amount' => $data['amount'],
            'charge_kind' => $data['chargeKind'],
            'recurring_cycle' => $data['chargeKind'] === 'RECURRING' ? $data['recurringCycle'] : null,
            'is_active' => true,
        ]);

        return response()->json($service, 201);
    }

    public function destroyService(int $id, int $serviceId) {
        $tenant = Tenant::findOrFail($id);
        $service = TenantService::where('id', $serviceId)->where('tenant_id', $tenant->id)->firstOrFail();
        $service->delete();
        return response()->json(['ok' => true]);
    }
}
