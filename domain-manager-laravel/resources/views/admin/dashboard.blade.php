<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>OmniForge Checkout Hub | Admin</title>
  <style>
    :root { --bg:#020817; --card:#0f172a; --card2:#101b33; --border:#1e293b; --text:#e2e8f0; --muted:#94a3b8; --brand:#22c55e; --brand2:#16a34a; --btn:#334155; }
    * { box-sizing:border-box; } body { margin:0; font-family:Arial,sans-serif; background:radial-gradient(1200px 500px at 10% -10%, #0b2a4a, transparent),var(--bg); color:var(--text); }
    .wrap { max-width:1280px; margin:0 auto; padding:22px; } .top { display:flex; justify-content:space-between; align-items:center; margin-bottom:16px; }
    .row { display:grid; grid-template-columns:1fr 1fr; gap:16px; } .card { background:linear-gradient(180deg,var(--card2),var(--card)); border:1px solid var(--border); border-radius:14px; padding:16px; margin-bottom:16px; }
    input, textarea, select { width:100%; padding:10px; margin:7px 0 12px; border-radius:9px; border:1px solid #334155; background:#0b1326; color:var(--text); }
    button { padding:9px 12px; background:linear-gradient(90deg,var(--brand),var(--brand2)); border:0; border-radius:9px; font-weight:700; cursor:pointer; color:#04120a; }
    .btn-secondary { background:var(--btn); color:#e2e8f0; }
    table { width:100%; border-collapse:collapse; } th, td { border-bottom:1px solid var(--border); padding:10px; text-align:left; vertical-align:top; }
    .success { background:rgba(34,197,94,.12); border:1px solid rgba(34,197,94,.35); padding:10px; border-radius:9px; margin-bottom:10px; }
    .error { background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.35); padding:10px; border-radius:9px; margin-bottom:10px; }
    .code { font-family:Consolas,monospace; font-size:12px; word-break:break-all; } .muted { color:var(--muted); font-size:12px; }
  </style>
</head>
<body>
  <div class="wrap">
    <div class="top"><div><h2 style="margin:0">OmniForge Checkout Hub</h2><div class="muted">Painel multi-tenant</div></div><form method="post" action="/admin/logout">@csrf <button class="btn-secondary" type="submit">Sair</button></form></div>

    @if(session('success')) <div class="success">{{ session('success') }}</div> @endif
    @if($errors->any()) <div class="error">{{ $errors->first() }}</div> @endif
    @if(session('created_tenant_secret'))
      <div class="card"><div><strong>Tenant Secret (salve agora):</strong></div><div class="code">{{ session('created_tenant_secret') }}</div>@if(session('created_tenant_snippet'))<div style="margin-top:8px"><strong>Snippet:</strong></div><div class="code">{{ session('created_tenant_snippet') }}</div>@endif</div>
    @endif

    <div class="row">
      <div class="card">
        <h3>Novo Tenant</h3>
        <form method="post" action="/admin/tenants">@csrf
          <label>Domain</label><input name="domain" placeholder="cliente.com.br" required>
          <label>Nome</label><input name="name" placeholder="Cliente X" required>
          <label>Asaas API Key (opcional; vazio usa Master global)</label><input name="asaas_api_key">
          <button type="submit">Criar tenant</button>
        </form>
      </div>

      <div class="card">
        <h3>Cadastrar Servi?o</h3>
        <form method="post" action="/admin/tenants/0/services" id="serviceForm">@csrf
          <label>Tenant</label>
          <select id="tenantIdService" required>@foreach($tenants as $t)<option value="{{ $t->id }}">{{ $t->domain }}</option>@endforeach</select>
          <label>Nome do servi?o</label><input name="name" placeholder="Plano Premium" required>
          <label>Descri??o</label><input name="description" placeholder="Acesso mensal" required>
          <label>Valor</label><input name="amount" placeholder="99.90" required>
          <label>Tipo de cobran?a</label>
          <select name="charge_kind" id="chargeKind"><option value="ONE_TIME">Cobran?a ?nica</option><option value="RECURRING">Assinatura recorrente</option></select>
          <label>Ciclo recorrente</label>
          <select name="recurring_cycle" id="recurringCycle"><option value="MONTHLY">Mensal</option><option value="YEARLY">Anual</option></select>
          <button type="submit">Salvar servi?o</button>
        </form>
      </div>
    </div>

    <div class="row">
      <div class="card">
        <h3>M?dulo por Tenant</h3>
        <form method="post" action="/admin/tenants/0/modules" id="moduleForm">@csrf
          <label>Tenant</label><select id="tenantIdModule" required>@foreach($tenants as $t)<option value="{{ $t->id }}">{{ $t->domain }}</option>@endforeach</select>
          <label>Tipo</label><input name="type" placeholder="pixel|webhook|script" required>
          <label>Config JSON</label><textarea name="config_json" rows="5" required>{"key":"value"}</textarea>
          <button type="submit">Adicionar m?dulo</button>
        </form>
      </div>

      <div class="card">
        <h3>Tenants</h3>
        <table><thead><tr><th>ID</th><th>Domain</th><th>Status</th><th>A??es</th></tr></thead><tbody>
          @foreach($tenants as $t)
          <tr>
            <td>{{ $t->id }}</td>
            <td>{{ $t->domain }}<div class="muted">{{ $t->name }}</div><div class="code">{{ $t->public_key }}</div></td>
            <td>{{ $t->status }}</td>
            <td>
              <form method="post" action="/admin/tenants/{{ $t->id }}/rotate-secret" style="margin-bottom:8px;">@csrf <button class="btn-secondary" type="submit">Rotacionar segredo</button></form>
              <form method="post" action="/admin/tenants/{{ $t->id }}/asaas-key">@csrf <input name="asaas_api_key" placeholder="Atualizar Asaas key" required><button type="submit">Salvar key</button></form>
            </td>
          </tr>
          @endforeach
        </tbody></table>
      </div>
    </div>

    <div class="card">
      <h3>Servi?os cadastrados</h3>
      <table><thead><tr><th>ID</th><th>Tenant</th><th>Servi?o</th><th>Cobran?a</th><th>Valor</th></tr></thead><tbody>
        @foreach($services as $s)
          <tr><td>{{ $s->id }}</td><td>{{ $s->tenant_id }}</td><td>{{ $s->name }}<div class="muted">{{ $s->description }}</div></td><td>{{ $s->charge_kind }} {{ $s->recurring_cycle ? '(' . $s->recurring_cycle . ')' : '' }}</td><td>R$ {{ number_format($s->amount, 2, ',', '.') }}</td></tr>
        @endforeach
      </tbody></table>
    </div>
  </div>

  <script>
    const moduleForm = document.getElementById('moduleForm');
    const tenantIdModule = document.getElementById('tenantIdModule');
    function syncModule() { moduleForm.action = '/admin/tenants/' + tenantIdModule.value + '/modules'; }
    tenantIdModule.addEventListener('change', syncModule); syncModule();

    const serviceForm = document.getElementById('serviceForm');
    const tenantIdService = document.getElementById('tenantIdService');
    const chargeKind = document.getElementById('chargeKind');
    const recurringCycle = document.getElementById('recurringCycle');
    function syncService() { serviceForm.action = '/admin/tenants/' + tenantIdService.value + '/services'; }
    function syncCycle() { recurringCycle.disabled = chargeKind.value !== 'RECURRING'; }
    tenantIdService.addEventListener('change', syncService);
    chargeKind.addEventListener('change', syncCycle);
    syncService(); syncCycle();
  </script>
</body>
</html>
