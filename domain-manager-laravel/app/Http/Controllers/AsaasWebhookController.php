<?php

namespace App\Http\Controllers;

use App\Models\CheckoutSession;
use App\Models\Tenant;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;

class AsaasWebhookController extends Controller {
    private function processPayload(array $payload) {
        $providerEventId = (string)($payload['id'] ?? sha1(json_encode($payload)));

        try {
            WebhookEvent::create([
                'provider' => 'asaas',
                'event_type' => $payload['event'] ?? ($payload['type'] ?? 'UNKNOWN'),
                'provider_event_id' => $providerEventId,
                'payload' => $payload,
                'status' => 'RECEIVED',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => true, 'deduped' => true]);
        }

        $checkoutId = data_get($payload, 'payment.externalReference') ?: data_get($payload, 'externalReference');
        $asaasPaymentStatus = data_get($payload, 'payment.status') ?: data_get($payload, 'status');
        if ($checkoutId) {
            $statusMap = [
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
            ];
            $internalStatus = $statusMap[(string)$asaasPaymentStatus] ?? ((string)$asaasPaymentStatus ?: 'RECEIVED');

            CheckoutSession::where('id', (int)$checkoutId)->update([
                'status' => $internalStatus,
                'raw_provider' => $payload,
            ]);
        }

        return response()->json(['ok' => true]);
    }

    public function handle(Request $request) {
        if ($request->header('x-webhook-token') !== env('ASAAS_WEBHOOK_TOKEN')) {
            return response()->json(['error' => 'invalid_webhook_token'], 401);
        }

        return $this->processPayload($request->all());
    }

    public function handleTenant(Request $request, int $tenantId) {
        $tenant = Tenant::find($tenantId);
        if (!$tenant || !$tenant->asaas_webhook_token) {
            return response()->json(['error' => 'tenant_webhook_not_found'], 404);
        }

        $token = (string) $request->query('token', '');
        if ($token === '' || !hash_equals((string) $tenant->asaas_webhook_token, $token)) {
            return response()->json(['error' => 'invalid_webhook_token'], 401);
        }

        return $this->processPayload($request->all());
    }

    public function handleTenantCompat(Request $request, int $tenantId) {
        // Compat route for /webhooks/asaas/{tenantId}
        return $this->handleTenant($request, $tenantId);
    }
}
