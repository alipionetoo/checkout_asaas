# domain-manager-api

API multi-tenant por dominio para checkout Asaas.

## Setup

```bash
cp .env.example .env
npm install
npx prisma generate
npx prisma migrate dev --name init
npm run dev
```

## Rotas principais

- POST /admin/login
- POST /admin/tenants
- POST /admin/tenants/:id/modules
- POST /admin/tenants/:id/rotate-secret
- POST /v1/checkout/session
- POST /webhooks/asaas
- GET /health
