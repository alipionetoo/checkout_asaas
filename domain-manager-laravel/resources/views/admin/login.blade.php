<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>OmniForge Checkout Hub | Login</title>
  <style>
    :root {
      --bg: #020817;
      --bg-soft: #0b1220;
      --card: #0f172a;
      --border: #1e293b;
      --text: #e2e8f0;
      --muted: #94a3b8;
      --brand: #22c55e;
      --brand-2: #16a34a;
      --danger: #ef4444;
    }
    * { box-sizing: border-box; }
    body { margin:0; font-family: Arial, sans-serif; background: radial-gradient(1200px 500px at 10% -10%, #0b2a4a, transparent), var(--bg); color:var(--text); min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
    .card { width:100%; max-width:460px; background:linear-gradient(180deg, #101b33, var(--card)); border:1px solid var(--border); border-radius:16px; padding:24px; box-shadow:0 30px 60px rgba(0,0,0,.35); }
    .logo { font-size:12px; text-transform:uppercase; letter-spacing:.12em; color:var(--muted); }
    h1 { margin:8px 0 4px; font-size:24px; }
    p { margin:0 0 18px; color:var(--muted); }
    label { display:block; font-size:13px; color:#cbd5e1; }
    input { width:100%; margin:8px 0 14px; padding:11px 12px; border-radius:10px; border:1px solid #334155; background:#0b1326; color:var(--text); }
    input:focus { outline: none; border-color: var(--brand); box-shadow: 0 0 0 2px rgba(34,197,94,.18); }
    button { width:100%; padding:11px; border:0; border-radius:10px; background:linear-gradient(90deg,var(--brand),var(--brand-2)); color:#04120a; font-weight:700; cursor:pointer; }
    .err { color:#fecaca; background:rgba(239,68,68,.12); border:1px solid rgba(239,68,68,.35); padding:10px; border-radius:10px; margin-bottom:12px; }
  </style>
</head>
<body>
  <form class="card" method="post" action="/admin/login">
    @csrf
    <div class="logo">OmniForge</div>
    <h1>Checkout Hub Admin</h1>
    <p>Acesse o painel para gerenciar tenants, m?dulos e integra??es Asaas.</p>
    @if($errors->any())<div class="err">{{ $errors->first() }}</div>@endif
    <label>E-mail</label>
    <input type="email" name="email" value="{{ old('email') }}" required>
    <label>Senha</label>
    <input type="password" name="password" required>
    <button type="submit">Entrar</button>
  </form>
</body>
</html>
