<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RequestNonce extends Model {
    protected $fillable = ['tenant_id','nonce'];
}
