<?php

namespace App\Http\Controllers;

use App\Models\DomainModule;
use App\Models\Tenant;
use App\Models\TenantSecret;
use App\Models\TenantService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebAdminController extends Controller
{
    private function ensureAuth(Request $request)
    {
        if (!session('admin_ok')) return redirect('/admin/login');
        return null;
    }

    public function loginForm() { if (session('admin_ok')) return redirect('/admin'); return view('admin.login'); }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email','password' => 'required|string']);
        if ($data['email'] !== env('ADMIN_USER') || $data['password'] !== env('ADMIN_PASSWORD')) {
            return back()->withErrors(['auth' => 'Credenciais inv?lidas'])->withInput();
        }
        $request->session()->regenerate();
        session(['admin_ok' => true]);
        return redirect('/admin');
    }

    public function logout(Request $request) { $request->session()->invalidate(); $request->session()->regenerateToken(); return redirect('/admin/login'); }

    public function dashboard(Request $request)
    {
        if ($resp = $this->ensureAuth($request)) return $resp;
        return view('admin.dashboard', [
            'tenants' => Tenant::with('secret')->orderByDesc('id')->get(),
            'modules' => DomainModule::orderByDesc('id')->limit(100)->get(),
            'services' => TenantService::orderByDesc('id')->limit(200)->get(),
        ]);
    }

    public function createTenant(Request $request)
    {
        if ($resp = $this->ensureAuth($request)) return $resp;
        $data = $request->validate([
            'domain' => 'required|string|max:120|unique:tenants,domain',
            'name' => 'required|string|max:120',
            'asaas_api_key' => 'nullable|string|max:255',
        ]);

        $domain = strtolower(trim($data['domain']));
        $tenant = Tenant::create([
            'domain' => $domain,
            'name' => $data['name'],
            'public_key' => 'pk_live_' . Str::random(40),
            'secret_ref' => 'tenant:' . $domain . ':v1',
            'status' => 'active',
            'asaas_api_key' => trim((string)($data['asaas_api_key'] ?? env('ASAAS_MASTER_TOKEN', ''))),
        ]);

        $secret = 'sk_live_' . Str::random(48);
        TenantSecret::create(['tenant_id' => $tenant->id,'secret' => $secret]);

        $snippet = '<script>window.DomainMgr={tenant:"' . $tenant->domain . '",publicKey:"' . $tenant->public_key . '"};</script><script src="' . rtrim(env('APP_URL'), '/') . '/api/widget.js" async></script>';
        return back()->with('success', 'Tenant criado com sucesso.')->with('created_tenant_secret', $secret)->with('created_tenant_snippet', $snippet);
    }

    public function rotateSecret(Request $request, int $id)
    {
        if ($resp = $this->ensureAuth($request)) return $resp;
        $tenant = Tenant::findOrFail($id);
        $secret = 'sk_live_' . Str::random(48);
        TenantSecret::updateOrCreate(['tenant_id' => $tenant->id], ['secret' => $secret]);
        return back()->with('success', 'Segredo rotacionado para ' . $tenant->domain)->with('created_tenant_secret', $secret);
    }

    public function updateAsaasKey(Request $request, int $id)
    {
        if ($resp = $this->ensureAuth($request)) return $resp;
        $data = $request->validate(['asaas_api_key' => 'nullable|string|max:255']);
        $tenant = Tenant::findOrFail($id);
        $tenant->update(['asaas_api_key' => trim($data['asaas_api_key'])]);
        return back()->with('success', 'Chave Asaas atualizada para ' . $tenant->domain);
    }

    public function addModule(Request $request, int $id)
    {
        if ($resp = $this->ensureAuth($request)) return $resp;
        $data = $request->validate(['type' => 'required|string|max:80','config_json' => 'required|string']);
        $tenant = Tenant::findOrFail($id);
        $decoded = json_decode($data['config_json'], true);
        if (!is_array($decoded)) return back()->withErrors(['config_json' => 'JSON inv?lido no config do m?dulo']);
        DomainModule::create(['tenant_id' => $tenant->id,'type' => $data['type'],'config_json' => $decoded]);
        return back()->with('success', 'M?dulo adicionado em ' . $tenant->domain);
    }

    public function addService(Request $request, int $id)
    {
        if ($resp = $this->ensureAuth($request)) return $resp;
        $tenant = Tenant::findOrFail($id);

        $data = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:600',
            'amount' => 'required|numeric|min:0.01',
            'charge_kind' => 'required|in:ONE_TIME,RECURRING',
            'recurring_cycle' => 'nullable|in:MONTHLY,YEARLY',
        ]);

        if ($data['charge_kind'] === 'RECURRING' && empty($data['recurring_cycle'])) {
            return back()->withErrors(['recurring_cycle' => 'Informe o ciclo da recorr?ncia.']);
        }

        TenantService::create([
            'tenant_id' => $tenant->id,
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'amount' => $data['amount'],
            'charge_kind' => $data['charge_kind'],
            'recurring_cycle' => $data['charge_kind'] === 'RECURRING' ? $data['recurring_cycle'] : null,
            'is_active' => true,
        ]);

        return back()->with('success', 'Servi?o cadastrado em ' . $tenant->domain);
    }
}
