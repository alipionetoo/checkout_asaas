<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantSecret extends Model {
    protected $fillable = ['tenant_id','secret'];
}
