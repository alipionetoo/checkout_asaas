# Mapa de Dependências e SPOFs — checkout_asaas

**Última atualização:** 2026-04-21

## Arquitetura atual

```
Cliente Final
    │
    ├── checkout-panel (Next.js :3050)
    │       └── consome domain-manager-api
    │
    ├── domain-manager-api (Fastify :3000)
    │       ├── PostgreSQL (Prisma)
    │       └── Asaas API (externa)
    │
    └── domain-manager-laravel (Laravel)
            ├── SQLite/PostgreSQL
            └── consome domain-manager-api

VPS: 157.180.115.54 (checkout-asaas-4gb)
Scripts VPS: scripts/vps_*.py
```

## Serviços e dependências

| Serviço | Tipo | Endpoint | Criticidade | Fallback disponível? |
|---------|------|----------|-------------|---------------------|
| checkout-panel | interno | :3050 | alto | não |
| domain-manager-api | interno | :3000 | crítico | não |
| domain-manager-laravel | interno | :80/:443 | alto | não |
| Asaas API | externo | api.asaas.com/v3 | crítico | não |
| PostgreSQL | interno | :5432 | crítico | não |
| VPS Hetzner | infra | 157.180.115.54 | crítico | não |

## SPOFs identificados

| SPOF | Impacto se cair | Mitigação atual | Mitigação planejada |
|------|----------------|----------------|-------------------|
| Asaas API | Checkout para de criar cobranças | Nenhuma | Circuit breaker + retry |
| PostgreSQL | API para completamente | Nenhuma | Réplica read-only |
| VPS Hetzner | Tudo para | Nenhuma | VPS standby + DNS failover |

## Limites de degradação graceful

O sistema funciona (degradado) se estes serviços caírem:

| Serviço fora | Funcionalidade perdida | Funcionalidade mantida |
|-------------|----------------------|----------------------|
| checkout-panel | Checkout visual | API continua processando webhooks |
| domain-manager-laravel | Painel admin | API e checkout continuam |

O sistema para completamente se estes serviços caírem:

| Serviço fora | Motivo |
|-------------|--------|
| PostgreSQL | API não persiste dados |
| Asaas API | Não cria nem recebe pagamentos |
| VPS | Nenhum serviço disponível |

## Versões fixadas de dependências críticas

| Dependência | Versão fixada | Motivo do fix | Última revisão |
|-------------|--------------|--------------|----------------|
| next | 16.1.6 | Versão testada | 2026-04-21 |
| fastify | ^5.7.4 | Compatibilidade Prisma | 2026-04-21 |
| laravel/framework | ^12.0 | Stack principal | 2026-04-21 |

## Checklist de revisão (fazer a cada PR que toca infraestrutura)

- [ ] Novo SPOF introduzido? Documentar acima.
- [ ] Dependência externa nova? Adicionar à tabela.
- [ ] Versão de dependência crítica mudou? Atualizar tabela.
- [ ] Circuit breaker configurado para nova dependência externa?