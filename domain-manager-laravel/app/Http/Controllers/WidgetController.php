<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use Illuminate\Http\Request;

class WidgetController extends Controller {
    public function script() {
        $js = "(()=>{const cfg=window.DomainMgr||{};window.DomainMgrCheckout=async function(payload){const r=await fetch('/api/v1/widget/token',{method:'POST',headers:{'content-type':'application/json'},body:JSON.stringify({tenant:cfg.tenant,publicKey:cfg.publicKey})});const t=await r.json();return {token:t.token,payload};};})();";
        return response($js, 200)->header('Content-Type', 'application/javascript');
    }

    public function token(Request $request) {
        $data = $request->validate(['tenant' => 'required|string', 'publicKey' => 'required|string']);
        $tenant = Tenant::where('domain', $data['tenant'])->where('public_key', $data['publicKey'])->where('status', 'active')->first();
        if (!$tenant) return response()->json(['error' => 'invalid_widget_identity'], 403);
        return response()->json(['token' => base64_encode($tenant->id.'|'.time())]);
    }
}
