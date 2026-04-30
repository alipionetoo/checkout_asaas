<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantCustomer extends Model {
    protected $fillable = [
        'tenant_id',
        'external_ref',
        'name',
        'email',
        'cpf_cnpj',
        'phone',
        'asaas_customer_id',
        'raw_provider',
    ];

    protected $casts = [
        'raw_provider' => 'array',
    ];
}
