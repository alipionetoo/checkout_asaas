<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CheckoutSession extends Model {
    protected $fillable = [
        'tenant_id',
        'service_id',
        'external_reference',
        'idempotency_key',
        'request_hash',
        'amount',
        'kind',
        'status',
        'checkout_url',
        'asaas_checkout_id',
        'asaas_subscription_id',
        'asaas_customer_id',
        'raw_provider',
    ];

    protected $casts = ['raw_provider' => 'array'];
}
