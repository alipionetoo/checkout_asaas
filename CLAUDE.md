# CLAUDE.md — Guia de Operação

## Escopo deste repo
Repo completo: 3 serviços no mesmo repositório.
- `checkout-panel/` — Frontend Next.js (checkout do cliente final)
- `domain-manager-api/` — API Fastify (tenants, cobranças, Asaas)
- `domain-manager-laravel/` — Painel admin Laravel (gestão de tenants)

## Stack
- Node.js (Next.js 16 + Fastify 5) — checkout-panel e domain-manager-api
- PHP (Laravel 12) — domain-manager-laravel
- Banco: PostgreSQL (Prisma) + SQLite (Laravel dev)
- VPS: Hetzner 157.180.115.54 (checkout-asaas-4gb)

## Worktree Flow
1. `./scripts/new-worktree.sh feature/nome`
2. `cd ../checkout_asaas-feature-nome`
3. Revisar .env — portas foram incrementadas automaticamente
4. `claude`

## Testes — checkout-panel (Node)
- `cd checkout-panel && npm run test:unit`         — antes de commit
- `cd checkout-panel && npm run test:integration`  — antes de PR
- `cd checkout-panel && npm run test:e2e`          — staging antes de deploy
- `cd checkout-panel && npm run test:coverage`     — relatório em coverage/

## Testes — domain-manager-api (Node)
- `cd domain-manager-api && npm run test:unit`         — antes de commit
- `cd domain-manager-api && npm run test:integration`  — antes de PR
- `cd domain-manager-api && npm run test:e2e`          — staging antes de deploy
- `cd domain-manager-api && npm run test:coverage`     — relatório em coverage/

## Testes — domain-manager-laravel (PHP)
- `cd domain-manager-laravel && php artisan test --testsuite=Unit`     — antes de commit
- `cd domain-manager-laravel && php artisan test --testsuite=Feature`  — antes de PR
- `cd domain-manager-laravel && vendor/bin/pint --test`                — lint

## Quality Gate (obrigatório antes de merge)
`chmod +x scripts/*.sh && ./scripts/quality-check.sh`

## Antes de alterar qualquer interface
1. Preencher `docs/audit/IMPACT-ANALYSIS.md`
2. Identificar consumidores do módulo
3. Classificar: safe ou breaking change
4. Se breaking: versionar ou deprecar com prazo

## Remover worktree (remove diretório + branch local)
`./scripts/remove-worktree.sh feature/nome`

## VPS
- Scripts de deploy: `scripts/vps_push_files.py`, `scripts/vps_pull_sync.py`
- Acesso SSH: `scripts/vps_ssh.py`