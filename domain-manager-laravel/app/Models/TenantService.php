<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantService extends Model {
    protected $fillable = [
        'tenant_id',
        'name',
        'description',
        'amount',
        'charge_kind',
        'recurring_cycle',
        'is_active',
    ];
}
