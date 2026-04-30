<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model {
    protected $fillable = [
        'domain',
        'name',
        'description',
        'public_key',
        'secret_ref',
        'status',
        'asaas_api_key',
        'asaas_webhook_token',
        'asaas_webhook_url',
        'asaas_webhook_id',
        'asaas_webhook_status',
        'asaas_webhook_last_test_at',
    ];

    protected $casts = [
        'asaas_webhook_last_test_at' => 'datetime',
    ];

    public function secret() { return $this->hasOne(TenantSecret::class); }
}
