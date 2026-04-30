<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DomainModule extends Model {
    protected $table = 'modules';
    protected $fillable = ['tenant_id','type','config_json'];
    protected $casts = ['config_json' => 'array'];
}
