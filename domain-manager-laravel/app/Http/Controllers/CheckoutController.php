<?php

namespace App\Http\Controllers;

use App\Models\CheckoutSession;
use App\Models\RequestNonce;
use App\Models\Tenant;
use App\Models\TenantCustomer;
use App\Models\TenantService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CheckoutController extends Controller {
    private const DISPOSABLE_EMAIL_DOMAINS = [
        'mailinator.com',
        'tempmail.com',
        '10minutemail.com',
        'guerrillamail.com',
        'yopmail.com',
        'sharklasers.com',
        'discard.email',
        'maildrop.cc',
        'trashmail.com',
    ];

    private function normalizeTenantHeader(string $input): string {
        $value = trim(strtolower($input));
        if (!str_starts_with($value, "http://") && !str_starts_with($value, "https://")) {
            $value = "https://" . $value;
        }
        $host = parse_url($value, PHP_URL_HOST) ?: $input;
        return trim(strtolower($host));
    }

    private function digitsOnly(?string $value): string {
        return preg_replace('/\D+/', '', (string)($value ?? ''));
    }

    private function normalizeCustomerInput(array $input): array {
        return [
            'name' => trim((string)($input['name'] ?? '')),
            'email' => strtolower(trim((string)($input['email'] ?? ''))),
            'cpfCnpj' => $this->digitsOnly((string)($input['cpfCnpj'] ?? '')),
            'phone' => $this->digitsOnly((string)($input['phone'] ?? '')),
            'externalRef' => trim((string)($input['externalRef'] ?? '')),
            'address' => trim((string)($input['address'] ?? '')),
            'addressNumber' => trim((string)($input['addressNumber'] ?? '')),
            'postalCode' => $this->digitsOnly((string)($input['postalCode'] ?? '')),
            'province' => trim((string)($input['province'] ?? '')),
            'city' => trim((string)($input['city'] ?? '')),
        ];
    }

    private function buildAsaasPhoneFields(string $phone): array {
        $digits = $this->digitsOnly($phone);
        if (strlen($digits) === 11) return ['mobilePhone' => $digits];
        if (strlen($digits) === 10) return ['phone' => $digits];
        return ['mobilePhone' => $digits];
    }

    private function isDisposableEmail(string $email): bool {
        $parts = explode('@', strtolower(trim($email)));
        if (count($parts) !== 2) return true;
        $domain = $parts[1];
        foreach (self::DISPOSABLE_EMAIL_DOMAINS as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.' . $blocked)) {
                return true;
            }
        }
        return false;
    }

    private function looksLikeFullName(string $name): bool {
        $parts = preg_split('/\s+/', trim($name));
        if (!$parts || count($parts) < 2) return false;
        return mb_strlen($parts[0]) >= 2 && mb_strlen($parts[count($parts) - 1]) >= 2;
    }

    private function isValidCpf(string $cpf): bool {
        if (strlen($cpf) !== 11) return false;
        if (preg_match('/^(\d)\1{10}$/', $cpf)) return false;

        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int)$cpf[$i] * (($t + 1) - $i);
            }
            $digit = ((10 * $sum) % 11) % 10;
            if ((int)$cpf[$t] !== $digit) return false;
        }

        return true;
    }

    private function isValidCnpj(string $cnpj): bool {
        if (strlen($cnpj) !== 14) return false;
        if (preg_match('/^(\d)\1{13}$/', $cnpj)) return false;

        $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int)$cnpj[$i] * $weights1[$i];
        }
        $digit1 = $sum % 11 < 2 ? 0 : 11 - ($sum % 11);
        if ((int)$cnpj[12] !== $digit1) return false;

        $sum = 0;
        for ($i = 0; $i < 13; $i++) {
            $sum += (int)$cnpj[$i] * $weights2[$i];
        }
        $digit2 = $sum % 11 < 2 ? 0 : 11 - ($sum % 11);
        if ((int)$cnpj[13] !== $digit2) return false;

        return true;
    }

    private function isValidCpfCnpj(string $value): bool {
        return strlen($value) === 11 ? $this->isValidCpf($value) : (strlen($value) === 14 && $this->isValidCnpj($value));
    }

    public function createSession(Request $request) {
        $tenantDomain = $request->header('X-Tenant');
        $signature = $request->header('X-Signature');
        $timestamp = $request->header('X-Timestamp');
        $idempotencyKey = trim((string)$request->header('Idempotency-Key', ''));

        if (!$tenantDomain || !$signature || !$timestamp) return response()->json(['error' => 'missing_auth_headers'], 400);
        if (abs(time() - (int)$timestamp) > (int)env('HMAC_TIMESTAMP_TTL', 300)) return response()->json(['error' => 'timestamp_out_of_window'], 401);

        $tenantDomainNorm = $this->normalizeTenantHeader($tenantDomain);
        $tenant = Tenant::where('domain', $tenantDomainNorm)->where('status', 'active')->first();
        if (!$tenant || !$tenant->secret) return response()->json(['error' => 'tenant_not_found'], 403);

        $rawBody = $request->getContent();
        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $tenant->secret->secret);
        if (!hash_equals($expected, $signature)) return response()->json(['error' => 'invalid_signature'], 401);

        try {
            RequestNonce::create(['tenant_id' => $tenant->id, 'nonce' => $timestamp . ':' . $signature]);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'replay_detected'], 409);
        }

        $validator = Validator::make($request->all(), [
            'serviceId' => 'nullable|integer',
            'amount' => 'nullable|numeric|min:0.01',
            'description' => 'nullable|string|max:255',
            'externalReference' => 'nullable|string|max:120',
            'paymentMethods' => 'nullable|array|min:1',
            'paymentMethods.*' => 'string|max:30',
            'metadata' => 'nullable|array',

            'customer' => 'required|array',
            'customer.name' => 'required|string|max:120',
            'customer.email' => 'required|email:rfc|max:120',
            'customer.cpfCnpj' => 'required|string|max:20',
            'customer.phone' => 'required|string|max:20',
            'customer.externalRef' => 'nullable|string|max:120',
            'customer.address' => 'required|string|max:120',
            'customer.addressNumber' => 'required|string|max:20',
            'customer.postalCode' => 'required|string|max:20',
            'customer.province' => 'required|string|max:80',
            'customer.city' => 'required|string|max:80',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'error' => 'invalid_payload',
                'details' => $validator->errors(),
            ], 422);
        }

        $data = $validator->validated();
        $data['customer'] = $this->normalizeCustomerInput($data['customer']);
        $data['externalReference'] = trim((string)($data['externalReference'] ?? ''));

        if ($data['externalReference'] === '') {
            $data['externalReference'] = 'checkout:' . $tenant->id . ':' . now()->format('YmdHis') . ':' . Str::lower(Str::random(6));
        }

        if (($data['customer']['externalRef'] ?? '') === '') {
            $seed = $data['customer']['cpfCnpj'] ?: ($data['customer']['email'] ?: Str::lower(Str::random(8)));
            $data['customer']['externalRef'] = 'customer:' . $tenant->id . ':' . $seed;
        }

        $customerErrors = [];
        if (!$this->looksLikeFullName($data['customer']['name'])) {
            $customerErrors['customer.name'][] = 'Informe nome completo real (nome e sobrenome).';
        }

        if ($this->isDisposableEmail($data['customer']['email'])) {
            $customerErrors['customer.email'][] = 'Email descartavel nao e permitido.';
        }

        if (!$this->isValidCpfCnpj($data['customer']['cpfCnpj'])) {
            $customerErrors['customer.cpfCnpj'][] = 'CPF/CNPJ invalido.';
        }

        $phoneLen = strlen($data['customer']['phone']);
        if ($phoneLen < 10 || $phoneLen > 11) {
            $customerErrors['customer.phone'][] = 'Telefone deve conter DDD + numero (10 ou 11 digitos).';
        }

        if (strlen($data['customer']['postalCode']) !== 8) {
            $customerErrors['customer.postalCode'][] = 'CEP deve conter 8 digitos (sem traco).';
        }

        if (!empty($customerErrors)) {
            return response()->json([
                'error' => 'invalid_customer_fields',
                'details' => $customerErrors,
            ], 422);
        }

        $asaasToken = $tenant->asaas_api_key ?: env('ASAAS_MASTER_TOKEN');
        if (!$asaasToken) return response()->json(['error' => 'tenant_asaas_not_configured'], 400);

        $service = null;
        if (!empty($data['serviceId'])) {
            $service = TenantService::where('id', (int)$data['serviceId'])
                ->where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->first();
            if (!$service) return response()->json(['error' => 'service_not_found'], 404);
        }

        $amount = $service ? (float)$service->amount : (float)($data['amount'] ?? 0);
        $description = $service ? ($service->description ?: $service->name) : ($data['description'] ?? null);
        if ($amount <= 0 || !$description) return response()->json(['error' => 'missing_amount_or_description'], 422);

        $kind = $service ? $service->charge_kind : 'ONE_TIME';
        $paymentMethods = $data['paymentMethods'] ?? ['PIX', 'CREDIT_CARD'];
        $paymentMethods = array_values(array_unique(array_map(fn($m) => strtoupper((string)$m), $paymentMethods)));

        $allowedPaymentMethods = ['PIX', 'CREDIT_CARD'];
        $invalidPaymentMethods = array_values(array_diff($paymentMethods, $allowedPaymentMethods));
        if (!empty($invalidPaymentMethods)) {
            return response()->json([
                'error' => 'invalid_payment_methods',
                'details' => ['paymentMethods' => $invalidPaymentMethods],
                'hint' => 'Boleto e outros metodos nao sao suportados. Use apenas PIX e/ou CREDIT_CARD.',
            ], 422);
        }

        if ($kind === 'RECURRING') {
            $paymentMethods = ['CREDIT_CARD'];
        } elseif (empty($paymentMethods)) $paymentMethods = ['PIX', 'CREDIT_CARD'];

        $requestHash = hash('sha256', $rawBody);
        if ($idempotencyKey !== '') {
            $existing = CheckoutSession::where('tenant_id', $tenant->id)->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if (($existing->request_hash ?? '') !== $requestHash) return response()->json(['error' => 'idempotency_conflict'], 409);
                return response()->json([
                    'sessionId' => $existing->id,
                    'checkoutUrl' => $existing->checkout_url,
                    'status' => $existing->status,
                    'kind' => $existing->kind,
                    'idempotent' => true,
                ], 200);
            }
        }

        $duplicateExternal = CheckoutSession::where('tenant_id', $tenant->id)
            ->where('external_reference', $data['externalReference'])
            ->first();

        if ($duplicateExternal && ($idempotencyKey === '' || $duplicateExternal->idempotency_key !== $idempotencyKey)) {
            return response()->json([
                'error' => 'duplicate_external_reference',
                'existingSessionId' => $duplicateExternal->id,
            ], 409);
        }

        $tenantCustomer = $this->findOrCreateTenantCustomer($tenant, $data['customer'], $asaasToken);
        if (!$tenantCustomer || !$tenantCustomer->asaas_customer_id) {
            return response()->json([
                'error' => 'customer_create_failed',
                'hint' => 'Valide nome completo, email real, cpfCnpj, telefone e endereco.',
            ], 502);
        }

        $providerContext = [
            'request' => [
                'externalReference' => $data['externalReference'],
                'customerExternalRef' => $data['customer']['externalRef'],
                'paymentMethods' => $paymentMethods,
                'metadata' => $data['metadata'] ?? null,
            ],
        ];

        $session = CheckoutSession::create([
            'tenant_id' => $tenant->id,
            'service_id' => $service?->id,
            'external_reference' => $data['externalReference'],
            'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
            'request_hash' => $requestHash,
            'amount' => $amount,
            'kind' => $kind,
            'status' => 'PENDING',
            'asaas_customer_id' => $tenantCustomer->asaas_customer_id,
            'raw_provider' => $providerContext,
        ]);

        $apiBase = env('ASAAS_ENV') === 'sandbox' ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3';

        if ($kind === 'RECURRING') {
            $cycle = $service?->recurring_cycle === 'YEARLY' ? 'YEARLY' : 'MONTHLY';
            $headers = [
                'access_token' => $asaasToken,
                'Content-Type' => 'application/json',
                'accept' => 'application/json',
                'User-Agent' => 'DomainManagerLaravel/1.6'
            ];

            // Prefer checkout recorrente para sempre receber URL de redirecionamento.
            $checkoutPayload = [
                'billingTypes' => $paymentMethods,
                'chargeTypes' => ['RECURRENT'],
                'minutesToExpire' => 60,
                'externalReference' => $data['externalReference'],
                'callback' => [
                    'successUrl' => rtrim(env('APP_URL'), '/') . '/checkout/success',
                    'cancelUrl' => rtrim(env('APP_URL'), '/') . '/checkout/cancel',
                    'expiredUrl' => rtrim(env('APP_URL'), '/') . '/checkout/expired',
                ],
                'items' => [[
                    'name' => $service?->name ?? 'Assinatura',
                    'description' => $description,
                    'externalReference' => $data['externalReference'],
                    'quantity' => 1,
                    'value' => $amount,
                ]],
                'customer' => $tenantCustomer->asaas_customer_id,
                'subscription' => [
                    'cycle' => $cycle,
                    'nextDueDate' => now()->addDay()->format('Y-m-d'),
                ],
            ];

            $checkoutResp = Http::withHeaders($headers)->post($apiBase . '/checkouts', $checkoutPayload);

            if ($checkoutResp->successful()) {
                $raw = $checkoutResp->json();
                $resolvedUrl = $raw['url'] ?? ($raw['link'] ?? ($raw['checkoutUrl'] ?? null));

                // Algumas respostas podem vir sem URL imediatamente; tenta consultar por ID do checkout.
                if (!$resolvedUrl && !empty($raw['id'])) {
                    $lookupResp = Http::withHeaders($headers)->get($apiBase . '/checkouts/' . $raw['id']);
                    if ($lookupResp->successful()) {
                        $lookup = $lookupResp->json();
                        $resolvedUrl = $lookup['url'] ?? ($lookup['link'] ?? ($lookup['checkoutUrl'] ?? null));
                        $raw = array_merge($raw, ['lookup' => $lookup]);
                    }
                }

                $session->update([
                    'status' => $raw['status'] ?? 'ACTIVE',
                    'checkout_url' => $resolvedUrl,
                    'asaas_checkout_id' => $raw['id'] ?? null,
                    'asaas_subscription_id' => $raw['subscription']['id'] ?? null,
                    'raw_provider' => array_merge($providerContext, ['asaas' => $raw, 'mode' => 'RECURRENT_CHECKOUT']),
                ]);

                if (!$resolvedUrl) {
                    return response()->json([
                        'error' => 'recurring_checkout_url_unavailable',
                        'sessionId' => $session->id,
                        'status' => $session->status,
                        'kind' => 'RECURRING',
                        'hint' => 'Checkout recorrente criado sem URL. Validar configuracao da conta Asaas para checkout recorrente.',
                    ], 502);
                }

                return response()->json([
                    'sessionId' => $session->id,
                    'checkoutUrl' => $session->checkout_url,
                    'status' => $session->status,
                    'kind' => 'RECURRING',
                    'paymentMethods' => $paymentMethods,
                    'externalReference' => $data['externalReference'],
                ], 201);
            }

            // Fallback: cria assinatura direta e tenta obter invoiceUrl da primeira cobranca.
            $subResp = Http::withHeaders($headers)->post($apiBase . '/subscriptions', [
                'customer' => $tenantCustomer->asaas_customer_id,
                'billingType' => 'CREDIT_CARD',
                'cycle' => $cycle,
                'value' => $amount,
                'nextDueDate' => now()->addDay()->format('Y-m-d'),
                'description' => $description,
                'externalReference' => $data['externalReference'],
            ]);

            if (!$subResp->successful()) {
                $details = $subResp->json() ?: ['message' => $subResp->body()];
                $session->update([
                    'status' => 'FAILED',
                    'raw_provider' => array_merge($providerContext, [
                        'asaas_checkout_error' => $checkoutResp->json() ?: $checkoutResp->body(),
                        'asaas_error' => $details
                    ]),
                ]);
                return response()->json(['error' => 'asaas_error', 'details' => $details], $subResp->status() ?: 502);
            }

            $rawSub = $subResp->json();
            $resolvedUrl = $rawSub['invoiceUrl'] ?? null;

            if (!$resolvedUrl && !empty($rawSub['id'])) {
                $paymentsResp = Http::withHeaders($headers)->get($apiBase . '/subscriptions/' . $rawSub['id'] . '/payments');
                if ($paymentsResp->successful()) {
                    $paymentsRaw = $paymentsResp->json();
                    $firstPayment = $paymentsRaw['data'][0] ?? null;
                    if (is_array($firstPayment)) {
                        $resolvedUrl = $firstPayment['invoiceUrl'] ?? ($firstPayment['bankSlipUrl'] ?? null);
                    }
                    $rawSub = array_merge($rawSub, ['paymentsLookup' => $paymentsRaw]);
                }
            }

            $session->update([
                'status' => $rawSub['status'] ?? 'ACTIVE',
                'checkout_url' => $resolvedUrl,
                'asaas_subscription_id' => $rawSub['id'] ?? null,
                'raw_provider' => array_merge($providerContext, [
                    'asaas' => $rawSub,
                    'mode' => 'SUBSCRIPTION_FALLBACK',
                ]),
            ]);

            if (!$resolvedUrl) {
                return response()->json([
                    'error' => 'recurring_checkout_url_unavailable',
                    'sessionId' => $session->id,
                    'status' => $session->status,
                    'kind' => 'RECURRING',
                    'hint' => 'Assinatura criada sem URL de checkout. Consulte /subscriptions/{id}/payments para obter invoiceUrl.',
                ], 502);
            }

            return response()->json([
                'sessionId' => $session->id,
                'checkoutUrl' => $session->checkout_url,
                'status' => $session->status,
                'kind' => 'RECURRING',
                'paymentMethods' => $paymentMethods,
                    'externalReference' => $data['externalReference'],
            ], 201);
        }

        $resp = Http::withHeaders([
            'access_token' => $asaasToken,
            'Content-Type' => 'application/json',
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.5'
        ])->post($apiBase . '/checkouts', [
            'billingTypes' => $paymentMethods,
            'chargeTypes' => ['DETACHED'],
            'minutesToExpire' => 60,
            'externalReference' => $data['externalReference'],
            'callback' => [
                'successUrl' => rtrim(env('APP_URL'), '/') . '/checkout/success',
                'cancelUrl' => rtrim(env('APP_URL'), '/') . '/checkout/cancel',
                'expiredUrl' => rtrim(env('APP_URL'), '/') . '/checkout/expired',
            ],
            'items' => [[
                'name' => $service?->name ?? 'Pagamento',
                'description' => $description,
                'externalReference' => $data['externalReference'],
                'quantity' => 1,
                'value' => $amount,
            ]],
            'customer' => $tenantCustomer->asaas_customer_id,
        ]);

        if (!$resp->successful()) {
            $details = $resp->json() ?: ['message' => $resp->body()];
            $session->update([
                'status' => 'FAILED',
                'raw_provider' => array_merge($providerContext, ['asaas_error' => $details]),
            ]);
            return response()->json(['error' => 'asaas_error', 'details' => $details], $resp->status() ?: 502);
        }

        $raw = $resp->json();
        $session->update([
            'status' => $raw['status'] ?? 'ACTIVE',
            'checkout_url' => $raw['url'] ?? ($raw['link'] ?? null),
            'asaas_checkout_id' => $raw['id'] ?? null,
            'raw_provider' => array_merge($providerContext, ['asaas' => $raw]),
        ]);

        return response()->json([
            'sessionId' => $session->id,
            'checkoutUrl' => $session->checkout_url,
            'status' => $session->status,
            'kind' => 'ONE_TIME',
            'paymentMethods' => $paymentMethods,
            'externalReference' => $data['externalReference'],
        ], 201);
    }

    private function findOrCreateTenantCustomer(Tenant $tenant, array $customerInput, string $asaasToken): ?TenantCustomer {
        $externalRef = trim((string)($customerInput['externalRef'] ?? ''));
        $email = strtolower(trim((string)($customerInput['email'] ?? '')));
        $cpfCnpj = $this->digitsOnly((string)($customerInput['cpfCnpj'] ?? ''));

        $query = TenantCustomer::where('tenant_id', $tenant->id);
        if ($externalRef) $query->where('external_ref', $externalRef);
        elseif ($cpfCnpj) $query->where('cpf_cnpj', $cpfCnpj);
        elseif ($email) $query->where('email', $email);
        else return null;

        $existing = $query->first();
        if ($existing && $existing->asaas_customer_id) {
            $this->updateAsaasCustomer($tenant, $existing->asaas_customer_id, $customerInput, $asaasToken);
            $existing->update([
                'name' => $customerInput['name'],
                'email' => $email,
                'cpf_cnpj' => $cpfCnpj,
                'phone' => $this->digitsOnly((string)($customerInput['phone'] ?? '')),
            ]);
            return $existing->fresh();
        }

        $payload = array_merge([
            'name' => $customerInput['name'],
            'email' => $email,
            'cpfCnpj' => $cpfCnpj,
            'address' => $customerInput['address'],
            'addressNumber' => $customerInput['addressNumber'],
            'postalCode' => $this->digitsOnly((string)($customerInput['postalCode'] ?? '')),
            'province' => $customerInput['province'],
            'city' => $customerInput['city'],
            'externalReference' => $externalRef ?: (($cpfCnpj ?: $email) ? ('tenant:' . $tenant->id . ':' . ($cpfCnpj ?: $email)) : null),
        ], $this->buildAsaasPhoneFields((string)($customerInput['phone'] ?? '')));
        $payload = array_filter($payload, fn($v) => !is_null($v) && $v !== '');

        $apiBase = env('ASAAS_ENV') === 'sandbox' ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3';
        $resp = Http::withHeaders([
            'access_token' => $asaasToken,
            'Content-Type' => 'application/json',
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.5'
        ])->post($apiBase . '/customers', $payload);

        if (!$resp->successful()) {
            Log::warning('asaas_customer_create_failed', [
                'tenant_id' => $tenant->id,
                'payload' => $payload,
                'status' => $resp->status(),
                'body' => $resp->json() ?: $resp->body(),
            ]);
            return null;
        }

        $raw = $resp->json();
        return TenantCustomer::updateOrCreate(
            ['tenant_id' => $tenant->id, 'external_ref' => $externalRef],
            [
                'name' => $customerInput['name'],
                'email' => $email,
                'cpf_cnpj' => $cpfCnpj,
                'phone' => $this->digitsOnly((string)($customerInput['phone'] ?? '')),
                'asaas_customer_id' => $raw['id'] ?? null,
                'raw_provider' => $raw,
            ]
        );
    }

    private function updateAsaasCustomer(Tenant $tenant, string $asaasCustomerId, array $customerInput, string $asaasToken): void {
        $payload = array_merge([
            'name' => trim((string)($customerInput['name'] ?? '')),
            'email' => strtolower(trim((string)($customerInput['email'] ?? ''))),
            'cpfCnpj' => $this->digitsOnly((string)($customerInput['cpfCnpj'] ?? '')),
            'address' => trim((string)($customerInput['address'] ?? '')),
            'addressNumber' => trim((string)($customerInput['addressNumber'] ?? '')),
            'postalCode' => $this->digitsOnly((string)($customerInput['postalCode'] ?? '')),
            'province' => trim((string)($customerInput['province'] ?? '')),
            'city' => trim((string)($customerInput['city'] ?? '')),
        ], $this->buildAsaasPhoneFields((string)($customerInput['phone'] ?? '')));
        $payload = array_filter($payload, fn($v) => !is_null($v) && $v !== '');

        $apiBase = env('ASAAS_ENV') === 'sandbox' ? 'https://api-sandbox.asaas.com/v3' : 'https://api.asaas.com/v3';
        Http::withHeaders([
            'access_token' => $asaasToken,
            'Content-Type' => 'application/json',
            'accept' => 'application/json',
            'User-Agent' => 'DomainManagerLaravel/1.5'
        ])->put($apiBase . '/customers/' . $asaasCustomerId, $payload);
    }
}
